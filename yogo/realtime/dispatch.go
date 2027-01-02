package main

import (
	"context"
	"database/sql"
	"encoding/json"
	"sort"
	"strconv"
	"strings"
	"time"
)

// nextLeft joriy safar tugashiga shuncha km qolganda keyingi buyurtma taklif qilinadi.
const nextLeft = 2.0

type cand struct {
	id   int64
	km   float64
	ring int // nechanchi qidiruv doirasi
	ad   bool
}

// rings "2,4,6" ko'rinishidagi bosqichli radiuslarni o'sish tartibida beradi; bo'sh bo'lsa bitta umumiy radius.
func rings(list string, def float64) []float64 {
	var out []float64
	for _, x := range strings.Split(list, ",") {
		if v, err := strconv.ParseFloat(strings.TrimSpace(x), 64); err == nil && v > 0 && v <= 100 {
			out = append(out, v)
		}
	}
	if len(out) == 0 {
		return []float64{def}
	}
	sort.Float64s(out)
	return out
}

// pick avval eng kichik bo'sh bo'lmagan doirani, uning ichida reklama mashinalarini, keyin eng yaqinini oladi.
func pick(cs []cand, limit int) []cand {
	sort.SliceStable(cs, func(i, j int) bool {
		a, b := cs[i], cs[j]
		if a.ring != b.ring {
			return a.ring < b.ring
		}
		if a.ad != b.ad {
			return a.ad
		}
		return a.km < b.km
	})
	n := 0
	for n < len(cs) && n < limit && cs[n].ring == cs[0].ring {
		n++
	}
	return cs[:n]
}

// dispatch har soniyada: muddati o'tgan takliflarni yopadi, har bir buyurtmaga keyingi haydovchini topadi.
func (s *server) dispatch(ctx context.Context) error {
	// Bir nechta nusxa ishlasa ham faqat bittasi tarqatadi
	conn, err := s.db.Conn(ctx)
	if err != nil {
		return err
	}
	defer conn.Close()
	lock, unlock := "SELECT GET_LOCK('yogo_dispatch',0)=1", "SELECT RELEASE_LOCK('yogo_dispatch')"
	if s.pg {
		lock, unlock = "SELECT pg_try_advisory_lock(hashtext('yogo_dispatch'))", "SELECT pg_advisory_unlock(hashtext('yogo_dispatch'))"
	}
	var got sql.NullBool
	if err := conn.QueryRowContext(ctx, lock).Scan(&got); err != nil || !got.Bool {
		return err
	}
	defer conn.ExecContext(context.Background(), unlock)

	if _, err := s.db.ExecContext(ctx, s.q("UPDATE offers SET status='expired',missed=1 WHERE status='sent' AND expires_at<?"), now(-2*time.Second)); err != nil {
		return err
	}
	rows, err := s.db.QueryContext(ctx, s.q(`SELECT r.id,r.class_id,c.rank_no,c.kind,r.service,COALESCE(r.parcel_size,''),r.from_lat,r.from_lng,COALESCE(r.to_lat,0),COALESCE(r.to_lng,0),r.to_lat IS NOT NULL,r.km,r.client_id
		FROM rides r JOIN classes c ON c.id=r.class_id WHERE r.status='searching' AND r.driver_id IS NULL AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.ride_id=r.id AND o.status='sent') ORDER BY r.search_at LIMIT 200`))
	if err != nil {
		return err
	}
	var rides []Ride
	for rows.Next() {
		var r Ride
		if err := rows.Scan(&r.ID, &r.Class, &r.Rank, &r.Kind, &r.Service, &r.Size, &r.Lat, &r.Lng, &r.ToLat, &r.ToLng, &r.HasTo, &r.Km, &r.Client); err != nil {
			rows.Close()
			return err
		}
		rides = append(rides, r)
	}
	rows.Close()
	if len(rides) == 0 {
		return rows.Err()
	}
	radii, sec := rings(s.setting(ctx, "offer_radii", ""), s.num(ctx, "search_radius_km", 6)), s.num(ctx, "offer_seconds", 15)
	nextKm := 0.0
	if s.feature(ctx, "next_order", true) {
		nextKm = s.num(ctx, "next_km", 2)
	}
	limit := 1
	if s.setting(ctx, "offer_mode", "nearest") == "all" {
		limit = 10
	}
	for _, r := range rides {
		cs, err := s.candidates(ctx, r, radii, limit, false)
		if err != nil {
			return err
		}
		// 2-liniya: bo'sh mashina yo'q, lekin kimdir shu yaqinda safarini tugatyapti
		if len(cs) == 0 && nextKm > 0 && r.Service != "rental" {
			if cs, err = s.candidates(ctx, r, []float64{nextKm}, 1, true); err != nil {
				return err
			}
		}
		for _, c := range cs {
			if err := s.offer(ctx, r, c, int(sec)); err != nil {
				return err
			}
		}
	}
	return nil
}

func (s *server) candidates(ctx context.Context, r Ride, radii []float64, limit int, next bool) ([]cand, error) {
	radius := radii[len(radii)-1]
	dLat := radius / 111
	dLng := radius / 80
	debt := s.num(ctx, "debt_limit", 100000)
	minPoints := 0.0
	if s.feature(ctx, "activity", false) {
		minPoints = s.num(ctx, "points_min", 50)
	}
	adFirst := s.setting(ctx, "ad_first", "1") != "0"
	busy, lat, lng, join := "NOT EXISTS (SELECT 1 FROM rides x WHERE x.driver_id=d.user_id AND x.status IN ('accepted','arrived','started'))", "d.lat", "d.lng", ""
	rest := "0,0"
	if next {
		// Masofa haydovchining o'zidan emas, joriy safari tugaydigan joydan o'lchanadi
		lat, lng, rest, join = "w.to_lat", "w.to_lng", "w.to_lat,w.to_lng", "JOIN rides w ON w.driver_id=d.user_id AND w.status='started' AND w.to_lat IS NOT NULL"
		busy = "NOT EXISTS (SELECT 1 FROM rides x WHERE x.driver_id=d.user_id AND x.id<>w.id AND x.status IN ('accepted','arrived','started'))"
	}
	// Bo'sh, joylashuvi yangi, qarzi limitdan oshmagan, bu buyurtmani hali ko'rmagan haydovchilar
	rows, err := s.db.QueryContext(ctx, s.q(`SELECT d.user_id,COALESCE(d.class_id,0),COALESCE(c.rank_no,0),CASE WHEN d.kind='courier' THEN 'courier' ELSE COALESCE(c.kind,'taxi') END,d.transport,d.lat,d.lng,COALESCE(d.home_lat,0),COALESCE(d.home_lng,0),d.take_lower,d.take_delivery,d.home_on,COALESCE(t.max_km,0),COALESCE(t.big,0),d.ad_car,`+rest+`
		FROM drivers d `+join+` LEFT JOIN classes c ON c.id=d.class_id LEFT JOIN transports t ON t.code=d.transport LEFT JOIN fleets f ON f.id=d.fleet_id AND f.status='active'
		LEFT JOIN balances b ON b.owner=CASE WHEN f.id IS NULL THEN 'user' ELSE 'fleet' END AND b.owner_id=COALESCE(f.id,d.user_id) AND b.account='money'
		WHERE d.online=1 AND d.status='approved' AND d.pos_at>? AND (d.gps_bad_until IS NULL OR d.gps_bad_until<?) AND `+lat+` BETWEEN ? AND ? AND `+lng+` BETWEEN ? AND ? AND d.user_id<>?
		AND COALESCE(b.amount,0) > -CASE WHEN f.id IS NULL THEN ? ELSE f.debt_limit END
		AND d.points>=? AND (d.pause_until IS NULL OR d.pause_until<?)
		AND `+busy+`
		AND NOT EXISTS (SELECT 1 FROM rides x WHERE x.driver_id=d.user_id AND x.status='scheduled' AND x.at<?)
		AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.driver_id=d.user_id AND (o.status='sent' OR o.ride_id=?))`),
		now(-90*time.Second), now(0), r.Lat-dLat, r.Lat+dLat, r.Lng-dLng, r.Lng+dLng, r.Client, int64(debt), int64(minPoints), now(0), now(45*time.Minute), r.ID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []cand
	for rows.Next() {
		var d Driver
		var ad bool
		var toLat, toLng float64
		if err := rows.Scan(&d.ID, &d.Class, &d.Rank, &d.Kind, &d.Transport, &d.Lat, &d.Lng, &d.HomeLat, &d.HomeLng, &d.TakeLower, &d.TakeDelivery, &d.HomeOn, &d.MaxKm, &d.Big, &ad, &toLat, &toLng); err != nil {
			return nil, err
		}
		if next {
			left := km(d.Lat, d.Lng, toLat, toLng)
			if left > nextLeft {
				continue
			}
			if k := km(toLat, toLng, r.Lat, r.Lng); k <= radius && fits(r, d) {
				out = append(out, cand{d.ID, left + k, 0, ad && adFirst})
			}
			continue
		}
		if k := km(d.Lat, d.Lng, r.Lat, r.Lng); k <= radius && fits(r, d) {
			ring := 0
			for k > radii[ring] {
				ring++
			}
			out = append(out, cand{d.ID, k, ring, ad && adFirst})
		}
	}
	return pick(out, limit), rows.Err()
}

func (s *server) offer(ctx context.Context, r Ride, c cand, sec int) error {
	tx, err := s.db.BeginTx(ctx, nil)
	if err != nil {
		return err
	}
	defer tx.Rollback()
	var st string
	if err := tx.QueryRowContext(ctx, s.q("SELECT status FROM rides WHERE id=? FOR UPDATE"), r.ID).Scan(&st); err != nil || st != "searching" {
		return err
	}
	ins := "INSERT IGNORE INTO offers (ride_id,driver_id,km,expires_at,at) VALUES (?,?,?,?,?)"
	if s.pg {
		ins = "INSERT INTO offers (ride_id,driver_id,km,expires_at,at) VALUES (?,?,?,?,?) ON CONFLICT DO NOTHING"
	}
	res, err := tx.ExecContext(ctx, s.q(ins), r.ID, c.id, c.km, now(time.Duration(sec)*time.Second), now(0))
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return nil
	}
	if _, err := tx.ExecContext(ctx, s.q("UPDATE drivers SET offers_cnt=offers_cnt+1 WHERE user_id=?"), c.id); err != nil {
		return err
	}
	if err := tx.Commit(); err != nil {
		return err
	}
	d, _ := json.Marshal(map[string]any{"ride_id": r.ID, "km": c.km, "left": sec})
	s.hub.pub("user:"+strconv.FormatInt(c.id, 10), "offer", d)
	return nil
}
