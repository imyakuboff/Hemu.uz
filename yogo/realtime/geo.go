package main

import "math"

// km ikki nuqta orasidagi masofa.
func km(a, b, c, d float64) float64 {
	r := math.Pi / 180
	x := math.Pow(math.Sin((c-a)*r/2), 2) + math.Cos(a*r)*math.Cos(c*r)*math.Pow(math.Sin((d-b)*r/2), 2)
	return 12742 * math.Asin(math.Min(1, math.Sqrt(x)))
}

// Ride — haydovchi kutayotgan buyurtma.
type Ride struct {
	ID, Class, Rank            int64
	Kind, Service, Size        string
	Lat, Lng, ToLat, ToLng, Km float64
	HasTo                      bool
	Client                     int64
}

// Driver — liniyadagi haydovchi yoki kuryer.
type Driver struct {
	ID, Class, Rank                 int64
	Kind, Transport                 string
	Lat, Lng, HomeLat, HomeLng      float64
	TakeLower, TakeDelivery, HomeOn bool
	MaxKm                           float64
	Big                             bool
}

// fits haydovchi shu buyurtmaga mosligini aytadi.
func fits(r Ride, d Driver) bool {
	if r.Kind != d.Kind {
		return false
	}
	if r.Kind == "courier" {
		if r.Km > d.MaxKm || (r.Size == "big" && !d.Big) {
			return false
		}
	} else {
		if r.Service == "delivery" && !d.TakeDelivery {
			return false
		}
		if d.Class != r.Class && (!d.TakeLower || d.Rank <= r.Rank) {
			return false
		}
	}
	if d.HomeOn && r.HasTo {
		// Uyga yo'l-yo'lakay: safar haydovchini uyiga kamida 30% yaqinlashtirsin
		return km(r.ToLat, r.ToLng, d.HomeLat, d.HomeLng) < 0.7*km(d.Lat, d.Lng, d.HomeLat, d.HomeLng)
	}
	return true
}

// plausible: GPS sakrashi haqiqiymi. 220 km/soatdan tez — soxta.
func plausible(meters, seconds float64) bool {
	if meters < 500 {
		return true
	}
	return seconds > 0 && meters/seconds*3.6 <= 220
}
