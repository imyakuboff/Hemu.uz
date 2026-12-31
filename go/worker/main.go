// HEMU ishchisi: Laravel Redis navbatiga ("hemu:out") qo'ygan tashqi yuborishlarni parallel bajaradi —
// brauzer push (WebPush, RFC 8291 + VAPID) va Telegram xabarlari. So'rov kutib qolmaydi, PHP ishchilari bo'shaydi.
// Faqat Go standart kutubxonasi: tashqi paket yo'q, bitta kichik binary (~6 MB), xotira ~10 MB.
//
//	REDIS_ADDR=127.0.0.1:6379 WORKERS=8 ./hemu-worker
package main

import (
	"bytes"
	"context"
	"crypto/aes"
	"crypto/cipher"
	"crypto/ecdh"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/hkdf"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/binary"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"net/http"
	"net/url"
	"os"
	"os/signal"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"
)

const (
	queueKey = "hemu:out"
	goneKey  = "hemu:push:gone"
)

type Sub struct {
	Endpoint string `json:"endpoint"`
	P256dh   string `json:"p256dh"`
	Auth     string `json:"auth"`
}

type Job struct {
	Kind string `json:"kind"`
	// webpush
	Subs    []Sub  `json:"subs"`
	Payload string `json:"payload"`
	Subject string `json:"subject"`
	Public  string `json:"public"`
	Private string `json:"private"`
	TTL     int    `json:"ttl"`
	// telegram
	Token  string          `json:"token"`
	Method string          `json:"method"`
	Body   json.RawMessage `json:"body"`
}

var httpc = &http.Client{Timeout: 20 * time.Second}

func main() {
	addr := env("REDIS_ADDR", "127.0.0.1:6379")
	workers, _ := strconv.Atoi(env("WORKERS", "8"))
	if workers < 1 {
		workers = 8
	}
	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	side := &Redis{Addr: addr} // "o'lik" obunalarni yozish uchun alohida ulanish
	sem := make(chan struct{}, workers)
	var wg sync.WaitGroup
	log.Printf("hemu-worker: %s, %d parallel", addr, workers)
	r := &Redis{Addr: addr}
	for ctx.Err() == nil {
		v, err := r.BRPop(queueKey, 5)
		if err != nil {
			log.Printf("redis: %v", err)
			r.Close()
			sleep(ctx, 3*time.Second)
			continue
		}
		if v == nil {
			continue
		}
		var j Job
		if err := json.Unmarshal(v, &j); err != nil {
			log.Printf("noto'g'ri vazifa: %v", err)
			continue
		}
		sem <- struct{}{}
		wg.Add(1)
		go func() {
			defer func() { <-sem; wg.Done() }()
			run(&j, side)
		}()
	}
	wg.Wait()
}

func run(j *Job, side *Redis) {
	switch j.Kind {
	case "webpush":
		vapid, err := newVapid(j.Public, j.Private, j.Subject)
		if err != nil {
			log.Printf("vapid: %v", err)
			return
		}
		for _, s := range j.Subs {
			code, err := sendPush(s, []byte(j.Payload), vapid, j.TTL)
			if err != nil {
				log.Printf("push: %v", err)
				continue
			}
			if code == 404 || code == 410 { // obuna bekor qilingan — Laravel bazadan o'chiradi
				if _, err := side.Do("SADD", goneKey, s.Endpoint); err != nil {
					log.Printf("redis sadd: %v", err)
				}
			}
		}
	case "telegram":
		if j.Token == "" || j.Method == "" {
			return
		}
		res, err := httpc.Post("https://api.telegram.org/bot"+j.Token+"/"+j.Method, "application/json", bytes.NewReader(j.Body))
		if err != nil {
			log.Printf("telegram: %v", strings.ReplaceAll(err.Error(), j.Token, "***"))
			return
		}
		io.Copy(io.Discard, res.Body)
		res.Body.Close()
	default:
		log.Printf("noma'lum vazifa: %q", j.Kind)
	}
}

// ---------- WebPush (RFC 8291, aes128gcm) ----------

type Vapid struct {
	key     *ecdsa.PrivateKey
	public  string
	subject string
	mu      sync.Mutex
	cache   map[string]vapidTok
}

type vapidTok struct {
	jwt string
	exp time.Time
}

var b64 = base64.RawURLEncoding

func decodeB64(s string) ([]byte, error) {
	s = strings.TrimRight(strings.TrimSpace(s), "=")
	s = strings.NewReplacer("+", "-", "/", "_").Replace(s)
	return b64.DecodeString(s)
}

var vapidCache sync.Map

func newVapid(pub, priv, subject string) (*Vapid, error) {
	if v, ok := vapidCache.Load(pub + "|" + subject); ok {
		return v.(*Vapid), nil
	}
	d, err := decodeB64(priv)
	if err != nil {
		return nil, err
	}
	k, err := ecdsa.ParseRawPrivateKey(elliptic.P256(), d)
	if err != nil {
		return nil, err
	}
	v := &Vapid{key: k, public: strings.TrimRight(pub, "="), subject: subject, cache: map[string]vapidTok{}}
	vapidCache.Store(pub+"|"+subject, v)
	return v, nil
}

// VAPID JWT (ES256), har bir push xizmati (aud) uchun 12 soat saqlanadi
func (v *Vapid) token(aud string) (string, error) {
	v.mu.Lock()
	defer v.mu.Unlock()
	if t, ok := v.cache[aud]; ok && time.Until(t.exp) > time.Hour {
		return t.jwt, nil
	}
	exp := time.Now().Add(12 * time.Hour)
	head := b64.EncodeToString([]byte(`{"typ":"JWT","alg":"ES256"}`))
	claims, _ := json.Marshal(map[string]any{"aud": aud, "exp": exp.Unix(), "sub": v.subject})
	unsigned := head + "." + b64.EncodeToString(claims)
	h := sha256.Sum256([]byte(unsigned))
	r, s, err := ecdsa.Sign(rand.Reader, v.key, h[:])
	if err != nil {
		return "", err
	}
	sig := make([]byte, 64)
	r.FillBytes(sig[:32])
	s.FillBytes(sig[32:])
	jwt := unsigned + "." + b64.EncodeToString(sig)
	v.cache[aud] = vapidTok{jwt, exp}
	return jwt, nil
}

func encrypt(s Sub, plain []byte) ([]byte, error) {
	uaPub, err := decodeB64(s.P256dh)
	if err != nil {
		return nil, err
	}
	authSecret, err := decodeB64(s.Auth)
	if err != nil {
		return nil, err
	}
	curve := ecdh.P256()
	remote, err := curve.NewPublicKey(uaPub)
	if err != nil {
		return nil, err
	}
	local, err := curve.GenerateKey(rand.Reader)
	if err != nil {
		return nil, err
	}
	shared, err := local.ECDH(remote)
	if err != nil {
		return nil, err
	}
	asPub := local.PublicKey().Bytes()
	keyInfo := "WebPush: info\x00" + string(uaPub) + string(asPub)
	ikm, err := hkdf.Key(sha256.New, shared, authSecret, keyInfo, 32)
	if err != nil {
		return nil, err
	}
	salt := make([]byte, 16)
	if _, err := rand.Read(salt); err != nil {
		return nil, err
	}
	cek, err := hkdf.Key(sha256.New, ikm, salt, "Content-Encoding: aes128gcm\x00", 16)
	if err != nil {
		return nil, err
	}
	nonce, err := hkdf.Key(sha256.New, ikm, salt, "Content-Encoding: nonce\x00", 12)
	if err != nil {
		return nil, err
	}
	block, err := aes.NewCipher(cek)
	if err != nil {
		return nil, err
	}
	gcm, err := cipher.NewGCM(block)
	if err != nil {
		return nil, err
	}
	rec := append(append([]byte{}, plain...), 0x02) // oxirgi yozuv belgisi
	ct := gcm.Seal(nil, nonce, rec, nil)
	var out bytes.Buffer
	out.Write(salt)
	binary.Write(&out, binary.BigEndian, uint32(4096))
	out.WriteByte(byte(len(asPub)))
	out.Write(asPub)
	out.Write(ct)
	return out.Bytes(), nil
}

func sendPush(s Sub, payload []byte, v *Vapid, ttl int) (int, error) {
	u, err := url.Parse(s.Endpoint)
	if err != nil || u.Scheme != "https" {
		return 0, errors.New("endpoint noto'g'ri")
	}
	body, err := encrypt(s, payload)
	if err != nil {
		return 0, fmt.Errorf("shifrlash: %w", err)
	}
	jwt, err := v.token(u.Scheme + "://" + u.Host)
	if err != nil {
		return 0, err
	}
	if ttl <= 0 {
		ttl = 86400
	}
	req, _ := http.NewRequest("POST", s.Endpoint, bytes.NewReader(body))
	req.Header.Set("Content-Encoding", "aes128gcm")
	req.Header.Set("Content-Type", "application/octet-stream")
	req.Header.Set("TTL", strconv.Itoa(ttl))
	req.Header.Set("Urgency", "normal")
	req.Header.Set("Authorization", "vapid t="+jwt+", k="+v.public)
	res, err := httpc.Do(req)
	if err != nil {
		return 0, err
	}
	io.Copy(io.Discard, io.LimitReader(res.Body, 4096))
	res.Body.Close()
	return res.StatusCode, nil
}

// ---------- Minimal Redis mijozi (RESP2): faqat kerakli buyruqlar ----------

type Redis struct {
	Addr string
	mu   sync.Mutex
	conn *conn
}

func (r *Redis) Close() {
	r.mu.Lock()
	defer r.mu.Unlock()
	if r.conn != nil {
		r.conn.Close()
		r.conn = nil
	}
}

func (r *Redis) Do(args ...string) (any, error) {
	r.mu.Lock()
	defer r.mu.Unlock()
	if r.conn == nil {
		c, err := dial(r.Addr)
		if err != nil {
			return nil, err
		}
		r.conn = c
	}
	v, err := r.conn.do(args...)
	if err != nil {
		r.conn.Close()
		r.conn = nil
	}
	return v, err
}

// BRPOP: navbatdan bitta element (timeout soniyada); bo'sh bo'lsa nil
func (r *Redis) BRPop(key string, timeout int) ([]byte, error) {
	v, err := r.Do("BRPOP", key, strconv.Itoa(timeout))
	if err != nil || v == nil {
		return nil, err
	}
	arr, ok := v.([]any)
	if !ok || len(arr) != 2 {
		return nil, errors.New("kutilmagan javob")
	}
	b, _ := arr[1].([]byte)
	return b, nil
}

func env(k, def string) string {
	if v := os.Getenv(k); v != "" {
		return v
	}
	return def
}

func sleep(ctx context.Context, d time.Duration) {
	select {
	case <-ctx.Done():
	case <-time.After(d):
	}
}

