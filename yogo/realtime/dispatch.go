package main

import (
	"context"
	"database/sql"
	"encoding/json"
	"strconv"
	"time"
)

type cand struct {
	id int64
	km float64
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

	if _, err := s.db.ExecContext(ctx, s.q("UPDATE offers SET status='expired' WHERE status='sent' AND expires_at<?"), now(-2*time.Second)); err != nil {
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
	radius, sec := s.num(ctx, "search_radius_km", 6), s.num(ctx, "offer_seconds", 15)
	limit := 1
	if s.setting(ctx, "offer_mode", "nearest") == "all" {
		limit = 10
	}
	for _, r := range rides {
		cs, err := s.candidates(ctx, r, radius, limit)
		if err != nil {
			return err
		}
		for _, c := range cs {
			if err := s.offer(ctx, r, c, int(sec)); err != nil {
				return err
			}
		}
	}
	return nil
}

func (s *server) candidates(ctx context.Context, r Ride, radius float64, limit int) ([]cand, error) {
	dLat := radius / 111
	dLng := radius / 80
	debt := s.num(ctx, "debt_limit", 100000)
	// Bo'sh, joylashuvi yangi, qarzi limitdan oshmagan, bu buyurtmani hali ko'rmagan haydovchilar
	rows, err := s.db.QueryContext(ctx, s.q(`SELECT d.user_id,COALESCE(d.class_id,0),COALESCE(c.rank_no,0),CASE WHEN d.kind='courier' THEN 'courier' ELSE COALESCE(c.kind,'taxi') END,d.transport,d.lat,d.lng,COALESCE(d.home_lat,0),COALESCE(d.home_lng,0),d.take_lower,d.take_delivery,d.home_on,COALESCE(t.max_km,0),COALESCE(t.big,0)
		FROM drivers d LEFT JOIN classes c ON c.id=d.class_id LEFT JOIN transports t ON t.code=d.transport LEFT JOIN fleets f ON f.id=d.fleet_id AND f.status='active'
		LEFT JOIN balances b ON b.owner=CASE WHEN f.id IS NULL THEN 'user' ELSE 'fleet' END AND b.owner_id=COALESCE(f.id,d.user_id) AND b.account='money'
		WHERE d.online=1 AND d.status='approved' AND d.pos_at>? AND (d.gps_bad_until IS NULL OR d.gps_bad_until<?) AND d.lat BETWEEN ? AND ? AND d.lng BETWEEN ? AND ? AND d.user_id<>?
		AND COALESCE(b.amount,0) > -CASE WHEN f.id IS NULL THEN ? ELSE f.debt_limit END
		AND NOT EXISTS (SELECT 1 FROM rides x WHERE x.driver_id=d.user_id AND x.status IN ('accepted','arrived','started'))
		AND NOT EXISTS (SELECT 1 FROM rides x WHERE x.driver_id=d.user_id AND x.status='scheduled' AND x.at<?)
		AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.driver_id=d.user_id AND (o.status='sent' OR o.ride_id=?))`),
		now(-90*time.Second), now(0), r.Lat-dLat, r.Lat+dLat, r.Lng-dLng, r.Lng+dLng, r.Client, int64(debt), now(45*time.Minute), r.ID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []cand
	for rows.Next() {
		var d Driver
		if err := rows.Scan(&d.ID, &d.Class, &d.Rank, &d.Kind, &d.Transport, &d.Lat, &d.Lng, &d.HomeLat, &d.HomeLng, &d.TakeLower, &d.TakeDelivery, &d.HomeOn, &d.MaxKm, &d.Big); err != nil {
			return nil, err
		}
		if k := km(d.Lat, d.Lng, r.Lat, r.Lng); k <= radius && fits(r, d) {
			i := len(out)
			out = append(out, cand{d.ID, k})
			for i > 0 && out[i-1].km > out[i].km {
				out[i-1], out[i] = out[i], out[i-1]
				i--
			}
			if len(out) > limit {
				out = out[:limit]
			}
		}
	}
	return out, rows.Err()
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
