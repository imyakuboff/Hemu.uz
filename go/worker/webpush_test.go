package main

import (
	"crypto/ecdh"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"encoding/json"
	"os"
	"testing"
)

// Shifrlangan push va VAPID imzosini faylga yozadi — mustaqil Python tekshiruvi (cryptography) uchun
func TestDumpForPython(t *testing.T) {
	out := os.Getenv("WP_DUMP")
	if out == "" {
		t.Skip("WP_DUMP berilmagan")
	}
	ua, _ := ecdh.P256().GenerateKey(rand.Reader)
	auth := make([]byte, 16)
	rand.Read(auth)
	body, err := encrypt(Sub{P256dh: b64.EncodeToString(ua.PublicKey().Bytes()), Auth: b64.EncodeToString(auth)}, []byte(`{"title":"HEMU","body":"Salom"}`))
	if err != nil {
		t.Fatal(err)
	}
	vk, _ := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	d := make([]byte, 32)
	vk.D.FillBytes(d)
	pub := elliptic.Marshal(elliptic.P256(), vk.X, vk.Y)
	v, err := newVapid(b64.EncodeToString(pub), b64.EncodeToString(d), "https://hemu.uz")
	if err != nil {
		t.Fatal(err)
	}
	jwt, err := v.token("https://fcm.googleapis.com")
	if err != nil {
		t.Fatal(err)
	}
	j, _ := json.Marshal(map[string]string{"ua_priv": b64.EncodeToString(ua.Bytes()), "ua_pub": b64.EncodeToString(ua.PublicKey().Bytes()), "auth": b64.EncodeToString(auth), "body": b64.EncodeToString(body), "jwt": jwt, "vapid_pub": b64.EncodeToString(pub)})
	os.WriteFile(out, j, 0o600)
}
