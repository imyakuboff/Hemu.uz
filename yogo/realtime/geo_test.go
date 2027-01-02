package main

import "testing"

func TestKm(t *testing.T) {
	if d := km(41.3111, 69.2797, 39.6547, 66.9758); d < 262 || d > 272 {
		t.Fatalf("Toshkent–Samarqand %.1f", d)
	}
}

func TestFits(t *testing.T) {
	eco := Ride{Kind: "taxi", Class: 1, Rank: 1, Service: "taxi"}
	biz := Ride{Kind: "taxi", Class: 3, Rank: 3, Service: "taxi"}
	del := Ride{Kind: "courier", Service: "delivery", Km: 5}
	cases := []struct {
		name string
		r    Ride
		d    Driver
		want bool
	}{
		{"o'z klassi", eco, Driver{Kind: "taxi", Class: 1, Rank: 1}, true},
		{"yuqori klass pastkisini oladi", eco, Driver{Kind: "taxi", Class: 3, Rank: 3, TakeLower: true}, true},
		{"yuqori klass rozi emas", eco, Driver{Kind: "taxi", Class: 3, Rank: 3}, false},
		{"ekonom biznesni olmaydi", biz, Driver{Kind: "taxi", Class: 1, Rank: 1, TakeLower: true}, false},
		{"piyoda 3 km", del, Driver{Kind: "courier", MaxKm: 3}, false},
		{"velosiped 8 km", del, Driver{Kind: "courier", MaxKm: 8}, true},
		{"taksi kuryer buyurtmasini olmaydi", del, Driver{Kind: "taxi"}, false},
		{"posilka istamagan taksi", Ride{Kind: "taxi", Class: 1, Service: "delivery"}, Driver{Kind: "taxi", Class: 1}, false},
		{"yuk mashinasi yukni oladi", Ride{Kind: "cargo", Class: 20, Rank: 1, Service: "cargo"}, Driver{Kind: "cargo", Class: 20, Rank: 1}, true},
		{"biznes yukni olmaydi", Ride{Kind: "cargo", Class: 20, Rank: 1, Service: "cargo"}, Driver{Kind: "taxi", Class: 3, Rank: 4, TakeLower: true}, false},
		{"yuk mashinasi yo'lovchi olmaydi", eco, Driver{Kind: "cargo", Class: 21, Rank: 2, TakeLower: true}, false},
		{"katta posilka", Ride{Kind: "courier", Size: "big"}, Driver{Kind: "courier", MaxKm: 25}, false},
	}
	for _, c := range cases {
		if got := fits(c.r, c.d); got != c.want {
			t.Errorf("%s: %v", c.name, got)
		}
	}
}

func TestHomeward(t *testing.T) {
	d := Driver{Kind: "taxi", Class: 1, HomeOn: true, Lat: 41.30, Lng: 69.20, HomeLat: 41.30, HomeLng: 69.40}
	r := Ride{Kind: "taxi", Class: 1, HasTo: true, ToLat: 41.30, ToLng: 69.38}
	if !fits(r, d) {
		t.Error("uy tomonga safar berilishi kerak")
	}
	r.ToLng = 69.10
	if fits(r, d) {
		t.Error("teskari tomonga berilmasligi kerak")
	}
}

func TestPlausible(t *testing.T) {
	if !plausible(100, 1) || !plausible(1000, 40) || plausible(20000, 10) || plausible(600, 0) {
		t.Error("GPS tekshiruvi")
	}
}

func TestHub(t *testing.T) {
	h := newHub()
	c, off := h.sub([]string{"user:1"})
	h.pub("user:2", "x", []byte("{}"))
	h.pub("user:1", "ride", []byte(`{"id":1}`))
	if m := <-c; string(m) != "event: ride\ndata: {\"id\":1}\n\n" {
		t.Fatalf("%q", m)
	}
	off()
	h.pub("user:1", "ride", nil) // obuna yopilgach yiqilmasin
	if len(h.subs) != 0 {
		t.Error("obuna qolib ketdi")
	}
}

func TestRings(t *testing.T) {
	if r := rings(" 6, 2,x,4", 9); len(r) != 3 || r[0] != 2 || r[2] != 6 {
		t.Fatal(r)
	}
	if r := rings("", 9); len(r) != 1 || r[0] != 9 {
		t.Fatal(r)
	}
}

func TestPick(t *testing.T) {
	cs := []cand{{1, 3, 1, true}, {2, 1.5, 0, false}, {3, 1.8, 0, true}}
	if p := pick(cs, 10); len(p) != 2 || p[0].id != 3 || p[1].id != 2 {
		t.Fatal(p)
	}
	if p := pick(nil, 1); len(p) != 0 {
		t.Fatal(p)
	}
}
