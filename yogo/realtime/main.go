// Yogo real vaqt xizmati: haydovchi joylashuvi, buyurtmani eng yaqin haydovchiga taklif qilish, SSE.
package main

import (
	"context"
	"crypto/sha256"
	"crypto/subtle"
	"database/sql"
	"encoding/hex"
	"encoding/json"
	"io"
	"log"
	"net/http"
	"os"
	"os/signal"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	_ "github.com/go-sql-driver/mysql"
	_ "github.com/jackc/pgx/v5/stdlib"
)

type server struct {
	db     *sql.DB
	pg     bool // baza Postgres (Supabase)
	hub    *hub
	secret string
	php    string
	origin string
	mu     sync.Mutex
	last   map[int64]time.Time // joylashuv chastotasi
}

const ts = "2006-01-02 15:04:05"

func now(d time.Duration) string { return time.Now().UTC().Add(d).Format(ts) }

// q: ? belgilarini Postgres uchun $1, $2 ga aylantiradi
func (s *server) q(sql string) string {
	if !s.pg {
		return sql
	}
	var b strings.Builder
	n := 0
	for _, c := range sql {
		if c == '?' {
			n++
			b.WriteString("$" + strconv.Itoa(n))
		} else {
			b.WriteRune(c)
		}
	}
	return b.String()
}

func loadEnv() {
	f := os.Getenv("YOGO_ENV")
	if f == "" {
		f = "../.env"
	}
	b, err := os.ReadFile(f)
	if err != nil {
		return
	}
	for _, l := range strings.Split(string(b), "\n") {
		if k, v, ok := strings.Cut(strings.TrimSpace(l), "="); ok && !strings.HasPrefix(k, "#") {
			if _, set := os.LookupEnv(k); !set {
				os.Setenv(k, v)
			}
		}
	}
}

func main() {
	loadEnv()
	s := &server{hub: newHub(), secret: os.Getenv("INTERNAL_SECRET"), php: os.Getenv("GO_PHP"), origin: os.Getenv("APP_URL"), last: map[int64]time.Time{}}
	if len(s.secret) < 32 {
		log.Fatal("INTERNAL_SECRET kamida 32 belgi bo'lsin")
	}
	dsn, driver := os.Getenv("GO_DB_DSN"), "mysql"
	if s.pg = strings.HasPrefix(dsn, "postgres"); s.pg {
		driver = "pgx"
	}
	db, err := sql.Open(driver, dsn)
	if err != nil {
		log.Fatal(err)
	}
	// Supabase pooler'da ulanishlar kam: serverda GO_DB_MAX bilan cheklanadi
	max, _ := strconv.Atoi(os.Getenv("GO_DB_MAX"))
	if max < 1 {
		max = 20
	}
	db.SetMaxOpenConns(max)
	db.SetConnMaxLifetime(5 * time.Minute)
	if err := db.Ping(); err != nil {
		log.Fatal("baza: ", err)
	}
	s.db = db
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	go s.every(ctx, time.Second, s.dispatch)
	go s.every(ctx, 20*time.Second, s.cron)

	m := http.NewServeMux()
	m.HandleFunc("GET /health", func(w http.ResponseWriter, _ *http.Request) { io.WriteString(w, "ok") })
	m.HandleFunc("GET /events", s.events)
	m.HandleFunc("POST /position", s.position)
	m.HandleFunc("OPTIONS /", func(w http.ResponseWriter, _ *http.Request) { s.cors(w); w.WriteHeader(204) })
	m.HandleFunc("POST /internal/publish", s.publish)
	addr := os.Getenv("GO_LISTEN")
	if addr == "" {
		addr = "127.0.0.1:8090"
	}
	h := &http.Server{Addr: addr, Handler: m, ReadHeaderTimeout: 5 * time.Second, BaseContext: nil}
	go func() {
		<-ctx.Done()
		c, cancel := context.WithTimeout(context.Background(), 3*time.Second)
		defer cancel()
		h.Shutdown(c)
	}()
	log.Println("Yogo realtime:", addr)
	if err := h.ListenAndServe(); err != http.ErrServerClosed {
		log.Fatal(err)
	}
}

func (s *server) every(ctx context.Context, d time.Duration, f func(context.Context) error) {
	t := time.NewTicker(d)
	defer t.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-t.C:
			c, cancel := context.WithTimeout(ctx, 60*time.Second)
			if err := f(c); err != nil && ctx.Err() == nil {
				log.Println("fon ishi:", err)
			}
			cancel()
		}
	}
}

func (s *server) cors(w http.ResponseWriter) {
	w.Header().Set("Access-Control-Allow-Origin", s.origin)
	w.Header().Set("Access-Control-Allow-Credentials", "true")
	w.Header().Set("Access-Control-Allow-Headers", "Authorization, Content-Type, X-Yogo")
	w.Header().Set("Vary", "Origin")
}

type session struct {
	id    int64
	staff bool
	role  string
}

// auth PHP bilan bir xil sessiyalar jadvalidan tekshiradi (bazada faqat hash).
func (s *server) auth(r *http.Request) (session, bool) {
	t := strings.TrimPrefix(r.Header.Get("Authorization"), "Bearer ")
	if t == "" {
		if c, err := r.Cookie("yogo"); err == nil && (r.Method == http.MethodGet || r.Header.Get("X-Yogo") == "1") {
			t = c.Value
		}
	}
	if t == "" {
		return session{}, false
	}
	h := sha256.Sum256([]byte(t))
	var u session
	err := s.db.QueryRowContext(r.Context(), s.q(`SELECT u.id, u.role='staff', u.role FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>? AND u.blocked=0 AND u.deleted_at IS NULL`), hex.EncodeToString(h[:]), now(0)).Scan(&u.id, &u.staff, &u.role)
	return u, err == nil
}

var shareRe = regexp.MustCompile(`^[0-9a-f]{24}$`)

func (s *server) events(w http.ResponseWriter, r *http.Request) {
	s.cors(w)
	var chs []string
	if sh := r.URL.Query().Get("share"); shareRe.MatchString(sh) {
		chs = []string{"share:" + sh}
	} else if u, ok := s.auth(r); ok {
		chs = []string{"user:" + strconv.FormatInt(u.id, 10), "role:" + u.role}
		if u.staff {
			chs = append(chs, "staff")
		}
	} else {
		http.Error(w, "login", 401)
		return
	}
	f, ok := w.(http.Flusher)
	if !ok {
		http.Error(w, "stream", 500)
		return
	}
	c, off := s.hub.sub(chs)
	defer off()
	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Accel-Buffering", "no")
	io.WriteString(w, "retry: 3000\nevent: hello\ndata: {}\n\n")
	f.Flush()
	t := time.NewTicker(25 * time.Second)
	defer t.Stop()
	for {
		select {
		case <-r.Context().Done():
			return
		case m := <-c:
			if _, err := w.Write(m); err != nil {
				return
			}
		case <-t.C:
			if _, err := io.WriteString(w, ": ping\n\n"); err != nil {
				return
			}
		}
		f.Flush()
	}
}

func (s *server) publish(w http.ResponseWriter, r *http.Request) {
	if subtle.ConstantTimeCompare([]byte(r.Header.Get("X-Internal")), []byte(s.secret)) != 1 {
		http.Error(w, "no", 403)
		return
	}
	var b struct {
		Channel, Event string
		Data           json.RawMessage
	}
	if json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&b) != nil || b.Channel == "" || strings.ContainsAny(b.Event, "\r\n") {
		http.Error(w, "bad", 400)
		return
	}
	s.hub.pub(b.Channel, b.Event, b.Data)
	w.Header().Set("Content-Type", "application/json")
	io.WriteString(w, `{"ok":true}`)
}

func (s *server) position(w http.ResponseWriter, r *http.Request) {
	s.cors(w)
	u, ok := s.auth(r)
	if !ok {
		http.Error(w, "login", 401)
		return
	}
	var p struct {
		Lat, Lng float64
		Heading  int
		Mock     bool
	}
	if json.NewDecoder(io.LimitReader(r.Body, 4096)).Decode(&p) != nil || p.Lat < -90 || p.Lat > 90 || p.Lng < -180 || p.Lng > 180 || (p.Lat == 0 && p.Lng == 0) {
		http.Error(w, "bad", 400)
		return
	}
	s.mu.Lock()
	if time.Since(s.last[u.id]) < 900*time.Millisecond {
		s.mu.Unlock()
		w.WriteHeader(204)
		return
	}
	s.last[u.id] = time.Now()
	s.mu.Unlock()
	ctx := r.Context()
	var la, ln sql.NullFloat64
	var at sql.NullTime
	if s.db.QueryRowContext(ctx, s.q("SELECT lat,lng,pos_at FROM drivers WHERE user_id=? AND status='approved' AND online=1"), u.id).Scan(&la, &ln, &at) != nil {
		http.Error(w, "offline", 409)
		return
	}
	bad := p.Mock
	if la.Valid && at.Valid && !plausible(km(la.Float64, ln.Float64, p.Lat, p.Lng)*1000, time.Since(at.Time).Seconds()) {
		bad = true
	}
	if bad && s.feature(ctx, "fake_gps", true) {
		s.db.ExecContext(ctx, s.q("UPDATE drivers SET gps_bad_until=?, lat=?, lng=?, pos_at=? WHERE user_id=?"), now(2*time.Minute), p.Lat, p.Lng, now(0), u.id)
		w.Header().Set("Content-Type", "application/json")
		io.WriteString(w, `{"ok":false,"error":"fake_gps"}`)
		return
	}
	if _, err := s.db.ExecContext(ctx, s.q("UPDATE drivers SET lat=?,lng=?,heading=?,pos_at=? WHERE user_id=?"), p.Lat, p.Lng, ((p.Heading%360)+360)%360, now(0), u.id); err != nil {
		http.Error(w, "db", 500)
		return
	}
	d, _ := json.Marshal(map[string]any{"id": u.id, "lat": p.Lat, "lng": p.Lng, "heading": p.Heading})
	s.hub.pub("staff", "car", d)
	var client int64
	var share string
	if s.db.QueryRowContext(ctx, s.q("SELECT client_id,share_token FROM rides WHERE driver_id=? AND status IN ('accepted','arrived','started') LIMIT 1"), u.id).Scan(&client, &share) == nil {
		s.hub.pub("user:"+strconv.FormatInt(client, 10), "car", d)
		s.hub.pub("share:"+share, "car", d)
	}
	w.Header().Set("Content-Type", "application/json")
	io.WriteString(w, `{"ok":true}`)
}

func (s *server) setting(ctx context.Context, k, def string) string {
	v := def
	s.db.QueryRowContext(ctx, s.q("SELECT v FROM settings WHERE k=?"), k).Scan(&v)
	return v
}
func (s *server) num(ctx context.Context, k string, def float64) float64 {
	if f, err := strconv.ParseFloat(s.setting(ctx, k, ""), 64); err == nil {
		return f
	}
	return def
}
func (s *server) feature(ctx context.Context, k string, def bool) bool {
	d := "0"
	if def {
		d = "1"
	}
	return s.setting(ctx, "f."+k, d) == "1"
}

func (s *server) cron(ctx context.Context) error {
	q, _ := http.NewRequestWithContext(ctx, "POST", s.php+"/api/internal/cron", nil)
	q.Header.Set("X-Internal", s.secret)
	r, err := http.DefaultClient.Do(q)
	if err != nil {
		return err
	}
	defer r.Body.Close()
	io.Copy(io.Discard, io.LimitReader(r.Body, 1<<20))
	return nil
}
