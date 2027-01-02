<?php
declare(strict_types=1);
/** Shaharlararo reyslar: haydovchi reys ochadi, yo'lovchi o'rindiq, butun mashina yoki posilka uchun joy oladi */
final class Trips {
    private const DIR = 'SELECT l.*,a.name from_name,a.lat from_lat,a.lng from_lng,b.name to_name,b.lat to_lat,b.lng to_lng,c.name_uz class_name,c.seats class_seats FROM trip_lines l JOIN cities a ON a.id=l.from_city JOIN cities b ON b.id=l.to_city JOIN classes c ON c.id=l.class_id';
    private const LIVE = "('booked','in','done')";
    private static function tz(): int { return 3600 * (int)Settings::get('tz_offset'); }
    public static function ready(): bool { return Settings::on('trips') && (bool)Db::val('SELECT 1 FROM trip_lines WHERE active=1 LIMIT 1'); }

    // ---- Yo'nalish va narx
    /** Yo'nalish ikki tomonga bitta yozuv: back=1 bo'lsa shaharlar o'rin almashadi */
    public static function line(int $id, bool $back, bool $any = false): array {
        $l = Db::one(self::DIR . ' WHERE l.id=?' . ($any ? '' : ' AND l.active=1'), [$id]) ?? fail('no_class', 422);
        if ($back) { if (!$any && !$l['both_ways']) fail('no_class', 422); foreach (['city', 'name', 'lat', 'lng'] as $k) [$l["from_$k"], $l["to_$k"]] = [$l["to_$k"], $l["from_$k"]]; }
        $l['back'] = (int)$back; return $l;
    }
    /** Hamma ochiq yo'nalishlar, ikki tomonga yoyilgan */
    public static function lines(?int $class = null): array {
        $o = [];
        foreach (Db::all(self::DIR . ' WHERE l.active=1 AND a.active=1 AND b.active=1' . ($class ? ' AND l.class_id=?' : '') . ' ORDER BY a.name,b.name,c.rank_no', $class ? [$class] : []) as $l) foreach ($l['both_ways'] ? [0, 1] : [0] as $b) $o[] = self::short($b ? self::line((int)$l['id'], true) : $l + ['back' => 0]);
        return $o;
    }
    private static function short(array $l): array {
        return ['line_id' => (int)$l['id'], 'back' => (int)$l['back'], 'from_city' => (int)$l['from_city'], 'to_city' => (int)$l['to_city'], 'from' => $l['from_name'], 'to' => $l['to_name'], 'class_id' => (int)$l['class_id'], 'class' => $l['class_name'], 'seats' => max(1, (int)$l['class_seats']), 'seat' => (int)$l['seat'], 'front_add' => (int)$l['front_add'], 'car' => (int)$l['car'], 'parcel' => ['small' => (int)$l['parcel_s'], 'medium' => (int)$l['parcel_m'], 'big' => (int)$l['parcel_l']], 'pick_fee' => (int)$l['pick_fee'], 'drop_fee' => (int)$l['drop_fee'], 'station' => self::station((int)$l['from_city'])];
    }
    private static function station(int $city): ?array { return Db::one('SELECT id,name,lat,lng,radius_m FROM stations WHERE city_id=? AND active=1 ORDER BY id LIMIT 1', [$city]); }
    /** PIK vaqti, hafta kuni yoki bayram ustamasi: [foiz, har o'rindiqqa so'm] */
    public static function peak(int $at): array {
        $t = $at + self::tz(); $d = gmdate('Y-m-d', $t); $hm = gmdate('H:i', $t); $pct = $add = 0; $names = [];
        foreach (Db::all('SELECT * FROM trip_peaks WHERE active=1') as $p) {
            if ($p['days'] !== '' && !in_array(gmdate('N', $t), explode(',', $p['days']), true)) continue;
            if (($p['day_from'] && $d < $p['day_from']) || ($p['day_to'] && $d > $p['day_to'])) continue;
            $a = $p['hm_from']; $b = $p['hm_to']; if ($a !== $b && !($a < $b ? $hm >= $a && $hm < $b : $hm >= $a || $hm < $b)) continue;
            $pct += (int)$p['pct']; $add += (int)$p['add_sum']; $names[] = $p['name'];
        }
        return [$pct, $add, $names];
    }
    /** @param array $b kind, seats, front, size, pick, drop. Narx va nimadan iboratligi */
    public static function price(array $l, array $b, int $at): array {
        $n = $b['seats']; [$pct, $add, $names] = self::peak($at); $up = fn(int $x, int $k) => (int)round($x * (1 + $pct / 100)) + $add * $k; $door = ($b['pick'] ? (int)$l['pick_fee'] : 0) + ($b['drop'] ? (int)$l['drop_fee'] : 0);
        $sum = match ($b['kind']) {
            'seat' => $up((int)$l['seat'] * $n, $n) + ($b['front'] ? (int)$l['front_add'] : 0) + $door,
            'car' => (int)$l['car'] > 0 ? $up((int)$l['car'], max(1, (int)$l['class_seats'])) : fail('no_class', 422),
            'parcel' => (($x = (int)$l[['small' => 'parcel_s', 'medium' => 'parcel_m', 'big' => 'parcel_l'][$b['size']]]) > 0 ? $x : fail('no_class', 422)) + $door };
        return ['price' => (int)(ceil($sum / 500) * 500), 'peak' => $b['kind'] === 'parcel' ? [] : $names];
    }

    // ---- Reyslar
    public static function free(array $t): array {
        $r = Db::one("SELECT COALESCE(SUM(CASE WHEN kind='seat' THEN seats ELSE 0 END),0) s,COALESCE(SUM(CASE WHEN kind='car' THEN 1 ELSE 0 END),0) c,COALESCE(SUM(CASE WHEN kind='parcel' THEN 1 ELSE 0 END),0) p,COALESCE(SUM(front),0) f FROM bookings WHERE trip_id=? AND status IN " . self::LIVE, [$t['id']]);
        $used = (int)$r['c'] ? (int)$t['seats'] : (int)$r['s'];
        return ['seats' => max(0, (int)$t['seats'] - $used), 'front' => !(int)$r['f'] && !(int)$r['c'], 'parcels' => max(0, (int)$t['parcels'] - (int)$r['p']), 'used' => $used, 'car' => !$used];
    }
    private static function queueNo(array $t): ?int {
        if (!$t['queue_at']) return null;
        return 1 + (int)Db::val("SELECT COUNT(*) FROM trips WHERE line_id=? AND back=? AND status='open' AND queue_at IS NOT NULL AND (queue_at<? OR (queue_at=? AND id<?))", [$t['line_id'], $t['back'], $t['queue_at'], $t['queue_at'], $t['id']]);
    }
    /** @param string $for client — begonaga ko'rinadigan qism, driver va staff — to'liq */
    public static function view(array $t, string $for = 'client'): array {
        $l = self::short(self::line((int)$t['line_id'], (bool)$t['back'], true)); $d = Db::one('SELECT u.id,u.name,u.phone,d.car,d.color,d.plate,(SELECT ROUND(AVG(r.stars),1) FROM ratings r WHERE r.to_id=u.id AND r.counted=1) rating FROM users u JOIN drivers d ON d.user_id=u.id WHERE u.id=?', [$t['driver_id']]);
        $o = ['id' => (int)$t['id'], 'status' => $t['status'], 'leave_at' => $t['leave_at'], 'seats' => (int)$t['seats'], 'parcels' => (int)$t['parcels'], 'note' => $t['note'], 'free' => self::free($t), 'queue' => self::queueNo($t), 'line' => $l, 'driver' => ['id' => (int)$d['id'], 'name' => $d['name'], 'car' => $d['car'], 'color' => $d['color'], 'rating' => $d['rating'] !== null ? (float)$d['rating'] : null]];
        if ($for !== 'client') { $o['driver'] += ['phone' => $d['phone'], 'plate' => $d['plate']]; $o['bookings'] = array_map(fn($b) => self::bookView($b, $for), Db::all("SELECT * FROM bookings WHERE trip_id=? AND status<>'cancelled' ORDER BY id", [$t['id']])); $o['sum'] = array_sum(array_map(fn($b) => $b['price'], $o['bookings'])); }
        return $o;
    }
    /** Kun mahalliy vaqt bo'yicha: [boshi, oxiri] UTC */
    public static function day(string $d): array {
        $s = preg_match('/^\d{4}-\d\d-\d\d$/', $d) ? strtotime("$d 00:00:00 UTC") : false; if ($s === false) $s = intdiv(time() + self::tz(), 86400) * 86400;
        return [gmdate('Y-m-d H:i:s', $s - self::tz()), gmdate('Y-m-d H:i:s', $s + 86400 - self::tz())];
    }
    /** Mijozga: shu kungi ochiq reyslar. Bekatda navbatda turgani birinchi */
    public static function find(int $from, int $to, string $day): array {
        [$a, $b] = self::day($day);
        $r = Db::all("SELECT t.* FROM trips t JOIN trip_lines l ON l.id=t.line_id WHERE t.status='open' AND t.leave_at>=? AND t.leave_at<? AND t.leave_at>? AND ((t.back=0 AND l.from_city=? AND l.to_city=?) OR (t.back=1 AND l.from_city=? AND l.to_city=?)) ORDER BY CASE WHEN t.queue_at IS NULL THEN 1 ELSE 0 END,t.queue_at,t.leave_at LIMIT 60", [$a, $b, now(-1800), $from, $to, $to, $from]);
        return array_map(fn($t) => self::view($t) + ['peak' => self::peak(strtotime($t['leave_at'] . ' UTC'))], $r);
    }
    public static function lock(int $id): array { return Db::one('SELECT * FROM trips WHERE id=? FOR UPDATE', [$id]) ?? fail('not_found', 404); }
    private static function when(string $s, int $days = 31): int { $at = strtotime($s); if (!$at || $at < time() - 300 || $at > time() + 86400 * $days) fail('bad_time', 422); return $at; }
    public static function open(int $driver, int $line, bool $back, string $leave, int $seats, int $parcels, string $note): array {
        $at = self::when($leave); $l = self::line($line, $back);
        $id = Db::tx(function () use ($driver, $l, $back, $at, $seats, $parcels, $note) {
            $d = Db::one("SELECT * FROM drivers WHERE user_id=? AND status='approved' FOR UPDATE", [$driver]) ?? fail('not_approved', 403); if ((int)$d['class_id'] !== (int)$l['class_id']) fail('bad_field', 422, ['field' => 'class_id']);
            if ($seats > max(1, (int)$l['class_seats'])) fail('bad_field', 422, ['field' => 'seats']);
            if (Db::val("SELECT 1 FROM trips WHERE driver_id=? AND status='open' AND leave_at BETWEEN ? AND ? LIMIT 1", [$driver, gmdate('Y-m-d H:i:s', $at - 7200), gmdate('Y-m-d H:i:s', $at + 7200)])) fail('already', 409);
            return Db::insert('trips', ['line_id' => $l['id'], 'back' => (int)$back, 'driver_id' => $driver, 'leave_at' => gmdate('Y-m-d H:i:s', $at), 'seats' => $seats, 'parcels' => $parcels, 'note' => $note]);
        });
        return self::view(Db::one('SELECT * FROM trips WHERE id=?', [$id]), 'driver');
    }
    /** Reys bosqichi: go — yo'lga chiqdi, done — yetib keldi, cancel — bekor (bronlar doskaga qaytadi) */
    public static function step(int $id, string $act, int $by): array {
        Db::tx(function () use ($id, $act, $by) {
            $t = self::lock($id); $l = self::line((int)$t['line_id'], (bool)$t['back'], true); $way = "{$l['from_name']} → {$l['to_name']}";
            if ($act === 'go') {
                if ($t['status'] !== 'open') fail('bad_step', 409); Db::update('trips', ['status' => 'gone', 'queue_at' => null, 'gone_at' => now()], 'id=?', [$id]);
                foreach (self::of($id, "'booked','in'") as $b) if ($b['client_id']) Notify::user((int)$b['client_id'], 'Reys yo\'lga chiqdi', $way);
            } elseif ($act === 'done') {
                if ($t['status'] !== 'gone') fail('bad_step', 409); Db::update('trips', ['status' => 'done', 'done_at' => now()], 'id=?', [$id]);
                foreach (self::of($id, "'in'") as $b) self::finish($b, $t); // chiqmagan yo'lovchi: bron yopiladi, pul qaytadi
                foreach (self::of($id, "'booked'") as $b) self::drop($b, 'system', 'Yo\'lovchi chiqmadi');
            } elseif ($act === 'cancel') {
                if ($t['status'] !== 'open') fail('bad_step', 409); Db::update('trips', ['status' => 'cancelled', 'queue_at' => null], 'id=?', [$id]);
                foreach (self::of($id, "'booked','in'") as $b) {
                    if (!$b['client_id'] && $b['phone'] === '') { Db::update('bookings', ['status' => 'cancelled'], 'id=?', [$b['id']]); continue; }
                    Db::update('bookings', ['trip_id' => null, 'status' => 'wait'], 'id=?', [$b['id']]); if ($b['client_id']) Notify::user((int)$b['client_id'], 'Reys bekor bo\'ldi', "$way: sizga boshqa mashina qidiryapmiz");
                }
            } else fail('bad_field', 422, ['field' => 'act']);
            if ((int)$t['driver_id'] !== $by) { Auth::audit($by, "trip_$act", "#$id"); Notify::user((int)$t['driver_id'], ['go' => 'Reys yo\'lga chiqdi', 'done' => 'Reys yakunlandi', 'cancel' => 'Reys bekor bo\'ldi'][$act], $way); }
            self::changed($t);
        });
        return self::view(Db::one('SELECT * FROM trips WHERE id=?', [$id]), 'driver');
    }
    private static function of(int $trip, string $st): array { return Db::all("SELECT * FROM bookings WHERE trip_id=? AND status IN ($st) ORDER BY id FOR UPDATE", [$trip]); }
    private static function changed(array $t): void { Notify::push("user:{$t['driver_id']}", 'trip', ['id' => (int)$t['id']]); Notify::push('staff', 'trip', ['id' => (int)$t['id']]); }

    // ---- Bekat navbati
    public static function queue(int $id, int $driver, bool $on, ?float $lat, ?float $lng): array {
        Db::tx(function () use ($id, $driver, $on, $lat, $lng) {
            $t = self::lock($id); if ((int)$t['driver_id'] !== $driver) fail('not_found', 404); if ($t['status'] !== 'open') fail('bad_step', 409);
            if (!$on) { Db::update('trips', ['queue_at' => null], 'id=?', [$id]); return; } if ($t['queue_at']) return;
            $l = self::line((int)$t['line_id'], (bool)$t['back'], true); $s = self::station((int)$l['from_city']) ?? fail('no_station', 422);
            if ($lat === null || $lng === null || Geo::km($lat, $lng, (float)$s['lat'], (float)$s['lng']) * 1000 > (int)$s['radius_m']) fail('not_at_station', 422, ['name' => $s['name']]);
            if (strtotime($t['leave_at'] . ' UTC') > time() + 6 * 3600) fail('bad_time', 422);
            if (Db::val("SELECT 1 FROM trips WHERE driver_id=? AND status='open' AND queue_at IS NOT NULL AND id<>? LIMIT 1", [$driver, $id])) fail('already', 409);
            Db::update('trips', ['queue_at' => now()], 'id=?', [$id]); self::changed($t);
        });
        return self::view(Db::one('SELECT * FROM trips WHERE id=?', [$id]), 'driver');
    }

    // ---- Bronlar
    public static function bookView(array $b, string $for = 'client'): array {
        $l = self::line((int)$b['line_id'], (bool)$b['back'], true); $pt = fn(string $k) => $b["{$k}_lat"] !== null ? ['title' => $b["{$k}_title"], 'lat' => (float)$b["{$k}_lat"], 'lng' => (float)$b["{$k}_lng"]] : null;
        $o = ['id' => (int)$b['id'], 'trip_id' => $b['trip_id'] ? (int)$b['trip_id'] : null, 'line_id' => (int)$b['line_id'], 'back' => (int)$b['back'], 'from' => $l['from_name'], 'to' => $l['to_name'], 'class' => $l['class_name'], 'status' => $b['status'], 'kind' => $b['kind'], 'seats' => (int)$b['seats'], 'front' => (bool)$b['front'], 'size' => $b['size'], 'leave_at' => $b['leave_at'], 'pick' => $pt('pick'), 'drop' => $pt('drop'), 'note' => $b['note'], 'price' => (int)$b['price'], 'pay' => $b['pay'], 'name' => $b['name'], 'phone' => $b['phone'], 'reason' => $b['reason']];
        if ($for === 'client') { $o['station'] = self::station((int)$l['from_city']); if ($b['trip_id'] && ($t = Db::one('SELECT * FROM trips WHERE id=?', [$b['trip_id']]))) { $d = Db::one('SELECT u.name,u.phone,d.car,d.color,d.plate FROM users u JOIN drivers d ON d.user_id=u.id WHERE u.id=?', [$t['driver_id']]); $o['leave_at'] = $t['leave_at']; $o['gone'] = $t['status'] === 'gone'; $o['driver'] = in_array($b['status'], ['booked', 'in'], true) ? $d : array_diff_key($d, ['phone' => 1]); } }
        return $o;
    }
    /** So'rovdan kerakli maydonlarni o'qiydi */
    public static function read(): array {
        $b = Http::body(); $kind = Http::str('kind', 10, true); if (!in_array($kind, ['seat', 'car', 'parcel'], true)) fail('bad_field', 422, ['field' => 'kind']); $size = $kind === 'parcel' ? Http::str('size', 10, true) : null; if ($size !== null && !in_array($size, ['small', 'medium', 'big'], true)) fail('bad_field', 422, ['field' => 'size']);
        $pay = Http::str('pay', 10) ?: 'cash'; if (!in_array($pay, ['cash', 'wallet'], true)) fail('bad_field', 422, ['field' => 'pay']);
        return ['kind' => $kind, 'seats' => $kind === 'seat' ? Http::int('seats', 1, 12, 1) : 0, 'front' => $kind === 'seat' && !empty($b['front']), 'size' => $size, 'pick' => !empty($b['pick']) ? Geo::point($b['pick'], 'pick') : null, 'drop' => !empty($b['drop']) ? Geo::point($b['drop'], 'drop') : null, 'note' => Http::str('note', 200), 'pay' => $pay];
    }
    private static function fits(array $t, array $b): void {
        $f = self::free($t); if ($t['status'] !== 'open') fail('bad_step', 409);
        if ($b['kind'] === 'seat' ? $f['seats'] < $b['seats'] || ($b['front'] && !$f['front']) : ($b['kind'] === 'car' ? !$f['car'] : $f['parcels'] < 1)) fail('no_seats', 409);
    }
    /** Reys tanlangan bo'lsa shunga, aks holda navbatdagi birinchi mashinaga, u ham bo'lmasa doskaga yoziladi */
    public static function book(?int $client, string $name, string $phone, array $b, ?int $trip, int $line, bool $back, string $leave, ?int $staff = null): array {
        $id = Db::tx(function () use ($client, $name, $phone, $b, $trip, $line, $back, $leave, $staff) {
            if ($trip) { $t = self::lock($trip); $line = (int)$t['line_id']; $back = (bool)$t['back']; $at = strtotime($t['leave_at'] . ' UTC'); if ((int)$t['driver_id'] === $client) fail('bad_step'); }
            else { $at = self::when($leave); $t = null; }
            $l = self::line($line, $back, (bool)$trip); if ($b['seats'] > max(1, (int)$l['class_seats'])) fail('no_seats', 409);
            foreach ([['pick', 'from'], ['drop', 'to']] as [$k, $c]) if ($b[$k] && Geo::km($b[$k]['lat'], $b[$k]['lng'], (float)$l["{$c}_lat"], (float)$l["{$c}_lng"]) > (float)Settings::num('trip_door_km')) fail('out_of_zone', 422);
            if ($client && (int)Db::val("SELECT COUNT(*) FROM bookings WHERE client_id=? AND status IN ('wait','booked')", [$client]) >= 5) fail('too_many_rides', 409);
            if ($t) self::fits($t, $b);
            elseif ($at < time() + 3 * 3600) foreach (Db::all("SELECT * FROM trips WHERE line_id=? AND back=? AND status='open' AND queue_at IS NOT NULL AND leave_at>? ORDER BY queue_at,id LIMIT 10 FOR UPDATE", [$line, (int)$back, now(-1800)]) as $q) { try { self::fits($q, $b); $t = $q; break; } catch (Fail) { continue; } }
            $p = self::price($l, $b, $at)['price'];
            $id = Db::insert('bookings', ['trip_id' => $t['id'] ?? null, 'line_id' => $line, 'back' => (int)$back, 'client_id' => $client, 'operator_id' => $staff, 'name' => $name, 'phone' => $phone, 'kind' => $b['kind'], 'seats' => $b['seats'], 'front' => (int)$b['front'], 'size' => $b['size'], 'leave_at' => gmdate('Y-m-d H:i:s', $at), 'pick_title' => $b['pick']['title'] ?? null, 'pick_lat' => $b['pick']['lat'] ?? null, 'pick_lng' => $b['pick']['lng'] ?? null, 'drop_title' => $b['drop']['title'] ?? null, 'drop_lat' => $b['drop']['lat'] ?? null, 'drop_lng' => $b['drop']['lng'] ?? null, 'note' => $b['note'], 'price' => $p, 'pay' => $b['pay'], 'status' => $t ? 'booked' : 'wait']);
            if ($b['pay'] === 'wallet') { if (!$client) fail('bad_field', 422, ['field' => 'pay']); Ledger::add('user', $client, -$p, 'trip_hold', "trip_hold:$id", null, 'money', "{$l['from_name']} → {$l['to_name']}", 0); }
            if ($t) { Notify::user((int)$t['driver_id'], 'Yangi bron', self::what($b) . ": {$l['from_name']} → {$l['to_name']}, $name"); self::changed($t); }
            else { foreach (Db::all("SELECT DISTINCT driver_id FROM trips WHERE line_id=? AND back=? AND status='open' AND leave_at BETWEEN ? AND ? LIMIT 50", [$line, (int)$back, gmdate('Y-m-d H:i:s', $at - 43200), gmdate('Y-m-d H:i:s', $at + 43200)]) as $x) Notify::user((int)$x['driver_id'], 'Doskada yangi yo\'lovchi', self::what($b) . ": {$l['from_name']} → {$l['to_name']}"); Notify::push('staff', 'trip', ['id' => 0]); }
            return $id;
        });
        return self::bookView(Db::one('SELECT * FROM bookings WHERE id=?', [$id]));
    }
    private static function what(array $b): string { return match ($b['kind']) { 'seat' => "{$b['seats']} o'rindiq", 'car' => 'butun mashina', default => 'posilka' }; }
    private static function lockBook(int $id): array { // avval reys, keyin bron: hamma joyda bir xil tartib, o'zaro to'silib qolmaydi
        $x = Db::one('SELECT trip_id FROM bookings WHERE id=?', [$id]) ?? fail('not_found', 404); if ($x['trip_id']) self::lock((int)$x['trip_id']);
        $b = Db::one('SELECT * FROM bookings WHERE id=? FOR UPDATE', [$id]); if ((int)$b['trip_id'] !== (int)$x['trip_id']) fail('bad_step', 409); return $b;
    }
    /** Doskadagi so'rovni reysga olish (haydovchi yoki dispetcher) */
    public static function assign(int $id, int $trip, int $by, bool $staff = false): array {
        Db::tx(function () use ($id, $trip, $by, $staff) {
            $t = self::lock($trip); if (!$staff && (int)$t['driver_id'] !== $by) fail('not_found', 404);
            $b = Db::one('SELECT * FROM bookings WHERE id=? FOR UPDATE', [$id]) ?? fail('not_found', 404); if ($b['status'] !== 'wait') fail('ride_taken', 409); if ((int)$b['line_id'] !== (int)$t['line_id'] || (int)$b['back'] !== (int)$t['back']) fail('bad_step', 409);
            self::fits($t, ['kind' => $b['kind'], 'seats' => (int)$b['seats'], 'front' => (bool)$b['front']]); Db::update('bookings', ['trip_id' => $trip, 'status' => 'booked'], 'id=?', [$id]);
            $at = gmdate('d.m H:i', strtotime($t['leave_at'] . ' UTC') + self::tz()); if ($b['client_id']) Notify::user((int)$b['client_id'], 'Mashina topildi', "Jo'nash: $at");
            if ($staff) { Auth::audit($by, 'trip_assign', "#$id → #$trip"); Notify::user((int)$t['driver_id'], 'Yangi bron', self::what($b) . ", {$b['name']}"); } self::changed($t);
        });
        return self::view(Db::one('SELECT * FROM trips WHERE id=?', [$trip]), 'driver');
    }
    /** Yo'lovchi: in — chiqdi, done — tushdi, noshow — kelmadi */
    public static function passenger(int $id, string $act, int $driver): array {
        $tid = Db::tx(function () use ($id, $act, $driver) {
            $b = self::lockBook($id); $t = $b['trip_id'] ? Db::one('SELECT * FROM trips WHERE id=?', [$b['trip_id']]) : null; if (!$t || (int)$t['driver_id'] !== $driver) fail('not_found', 404);
            if ($act === 'in' && $b['status'] === 'booked' && in_array($t['status'], ['open', 'gone'], true)) Db::update('bookings', ['status' => 'in'], 'id=?', [$id]);
            elseif ($act === 'done' && $b['status'] === 'in' && $t['status'] === 'gone') self::finish($b, $t);
            elseif ($act === 'noshow' && $b['status'] === 'booked') self::drop($b, 'driver', 'Yo\'lovchi chiqmadi');
            else fail('bad_step', 409);
            self::changed($t); return (int)$t['id'];
        });
        return self::view(Db::one('SELECT * FROM trips WHERE id=?', [$tid]), 'driver');
    }
    /** Bekatdan o'tirgan yo'lovchi: haydovchi o'zi belgilaydi, pulni naqd oladi */
    public static function walk(int $trip, int $driver, int $seats): array {
        Db::tx(function () use ($trip, $driver, $seats) {
            $t = self::lock($trip); if ((int)$t['driver_id'] !== $driver) fail('not_found', 404); $b = ['kind' => 'seat', 'seats' => $seats, 'front' => false, 'pick' => null, 'drop' => null]; self::fits($t, $b); $l = self::line((int)$t['line_id'], (bool)$t['back'], true);
            Db::insert('bookings', ['trip_id' => $trip, 'line_id' => $t['line_id'], 'back' => $t['back'], 'name' => 'Bekatdan', 'phone' => '', 'kind' => 'seat', 'seats' => $seats, 'leave_at' => $t['leave_at'], 'price' => self::price($l, $b, strtotime($t['leave_at'] . ' UTC'))['price'], 'status' => 'in']); self::changed($t);
        });
        return self::view(Db::one('SELECT * FROM trips WHERE id=?', [$trip]), 'driver');
    }
    /** Hisob-kitob: naqdda faqat komissiya yechiladi, hamyonda puli haydovchiga o'tadi. Bekatdan o'tirganga komissiya yo'q */
    private static function finish(array $b, array $t): void {
        $id = (int)$b['id']; Db::update('bookings', ['status' => 'done', 'done_at' => now()], 'id=?', [$id]); $f = Db::val("SELECT f.id FROM drivers d JOIN fleets f ON f.id=d.fleet_id AND f.status='active' WHERE d.user_id=?", [$t['driver_id']]); [$o, $w] = $f ? ['fleet', (int)$f] : ['user', (int)$t['driver_id']];
        if ($b['pay'] === 'wallet') Ledger::add($o, $w, (int)$b['price'], 'trip', "trip:$id");
        $walk = !$b['client_id'] && $b['phone'] === ''; $free = (bool)Db::val('SELECT 1 FROM drivers WHERE user_id=? AND sub_until>?', [$t['driver_id'], now()]); $c = $walk || $free ? 0 : (int)round($b['price'] * Settings::num('trip_pct') / 100) + (int)Settings::num('trip_fee');
        if ($c > 0) { Ledger::add($o, $w, -$c, 'commission', "trip_com:$id", null, 'money', 'Reys'); Db::update('bookings', ['commission' => $c], 'id=?', [$id]); }
        if ($b['client_id']) Notify::user((int)$b['client_id'], 'Yetib keldingiz', 'Yogo bilan yurganingiz uchun rahmat');
    }
    private static function drop(array $b, string $by, string $why): void {
        Db::update('bookings', ['status' => 'cancelled', 'cancel_by' => $by, 'reason' => mb_substr($why, 0, 200)], 'id=?', [$b['id']]);
        if ($b['pay'] === 'wallet') Ledger::add('user', (int)$b['client_id'], (int)$b['price'], 'trip_back', "trip_back:{$b['id']}");
        if ($by !== 'client' && $b['client_id']) Notify::user((int)$b['client_id'], 'Bron bekor bo\'ldi', $why);
    }
    public static function cancel(int $id, ?int $client, string $why, ?int $staff = null): void {
        Db::tx(function () use ($id, $client, $why, $staff) {
            $b = self::lockBook($id); if ($client !== null && (int)$b['client_id'] !== $client) fail('not_found', 404); if (!in_array($b['status'], ['wait', 'booked'], true)) fail('bad_step', 409); $t = $b['trip_id'] ? Db::one('SELECT * FROM trips WHERE id=?', [$b['trip_id']]) : null; if ($t && $t['status'] !== 'open' && !$staff) fail('bad_step', 409);
            self::drop($b, $staff ? 'staff' : 'client', $why); if ($staff) Auth::audit($staff, 'trip_book_cancel', "#$id $why"); if ($t) { Notify::user((int)$t['driver_id'], 'Bron bekor bo\'ldi', self::what($b) . ", {$b['name']}"); self::changed($t); } else Notify::push('staff', 'trip', ['id' => 0]);
        });
    }

    // ---- Ekranlar
    public static function driverView(int $driver, int $class): array {
        $t = Db::all("SELECT * FROM trips WHERE driver_id=? AND status IN ('open','gone') ORDER BY leave_at LIMIT 20", [$driver]); $l = self::lines($class); $board = [];
        if ($l) { $ids = array_values(array_unique(array_column($l, 'line_id'))); $q = implode(',', array_fill(0, count($ids), '?')); foreach (Db::all("SELECT * FROM bookings WHERE status='wait' AND leave_at>? AND line_id IN ($q) ORDER BY leave_at LIMIT 50", [now(-7200), ...$ids]) as $b) { $v = self::bookView($b, 'driver'); unset($v['phone']); $board[] = $v; } } // raqam olingandan keyin ochiladi
        return ['lines' => $l, 'trips' => array_map(fn($x) => self::view($x, 'driver'), $t), 'board' => $board];
    }
    public static function staffView(string $day): array {
        [$a, $b] = self::day($day); $t = Db::all('SELECT * FROM trips WHERE leave_at>=? AND leave_at<? ORDER BY leave_at,id LIMIT 200', [$a, $b]);
        return ['lines' => self::lines(), 'trips' => array_map(fn($x) => self::view($x, 'staff'), $t), 'board' => array_map(fn($x) => self::bookView($x, 'staff'), Db::all("SELECT * FROM bookings WHERE status='wait' ORDER BY leave_at LIMIT 200")), 'drivers' => Db::all("SELECT u.id,u.name,u.phone,d.class_id,d.car,d.plate FROM drivers d JOIN users u ON u.id=d.user_id WHERE d.status='approved' AND d.class_id IN (SELECT class_id FROM trip_lines WHERE active=1) ORDER BY u.name LIMIT 500")];
    }
    /** Shaharlararo butun mashina narxidan o'rindiq narxini tayyorlab beradi; mavjud yo'nalishga tegmaydi */
    public static function fromPrices(): int {
        $n = 0;
        foreach (Db::all('SELECT i.*,c.seats FROM intercity i JOIN classes c ON c.id=i.class_id WHERE i.active=1') as $i) {
            if (Db::val('SELECT 1 FROM trip_lines WHERE class_id=? AND ((from_city=? AND to_city=?) OR (from_city=? AND to_city=?)) LIMIT 1', [$i['class_id'], $i['from_city'], $i['to_city'], $i['to_city'], $i['from_city']])) continue;
            $s = (int)(ceil($i['price'] / max(1, (int)$i['seats']) / 5000) * 5000); Db::insert('trip_lines', ['from_city' => $i['from_city'], 'to_city' => $i['to_city'], 'class_id' => $i['class_id'], 'seat' => $s, 'car' => $i['price']]); $n++;
        }
        return $n;
    }
    /** Har 20 soniyada: navbatdan ketganlar, jo'nash eslatmasi, egasiz qolganlar */
    public static function cron(): int {
        if (!Settings::on('trips')) return 0; $n = 0;
        foreach (Db::all("SELECT t.id,t.line_id,t.back,t.driver_id,d.lat,d.lng,d.pos_at FROM trips t JOIN drivers d ON d.user_id=t.driver_id WHERE t.status='open' AND t.queue_at IS NOT NULL AND d.pos_at>?", [now(-120)]) as $t) {
            if ($t['lat'] === null) continue; $s = self::station((int)self::line((int)$t['line_id'], (bool)$t['back'], true)['from_city']); if ($s && Geo::km((float)$t['lat'], (float)$t['lng'], (float)$s['lat'], (float)$s['lng']) * 1000 <= 1.5 * $s['radius_m']) continue;
            if (Db::update('trips', ['queue_at' => null], 'id=? AND queue_at IS NOT NULL', [$t['id']])) { Notify::user((int)$t['driver_id'], 'Navbatdan chiqdingiz', 'Bekatdan uzoqlashdingiz'); $n++; }
        }
        foreach (Db::all("SELECT * FROM trips WHERE status='open' AND reminded=0 AND leave_at<=?", [now(3600)]) as $t) if (Db::update('trips', ['reminded' => 1], 'id=? AND reminded=0', [$t['id']])) {
            $at = gmdate('H:i', strtotime($t['leave_at'] . ' UTC') + self::tz()); Notify::user((int)$t['driver_id'], 'Reysga oz qoldi', "Jo'nash: $at"); foreach (Db::all("SELECT client_id FROM bookings WHERE trip_id=? AND status='booked' AND client_id IS NOT NULL", [$t['id']]) as $b) Notify::user((int)$b['client_id'], 'Reysga oz qoldi', "Jo'nash: $at"); $n++;
        }
        foreach (Db::all("SELECT id,driver_id FROM trips WHERE status='open' AND leave_at<?", [now(-43200)]) as $t) { self::step((int)$t['id'], 'cancel', (int)$t['driver_id']); $n++; }
        foreach (Db::all("SELECT id FROM bookings WHERE status='wait' AND leave_at<?", [now(-7200)]) as $b) Db::tx(function () use ($b, &$n) { $x = self::lockBook((int)$b['id']); if ($x['status'] === 'wait') { self::drop($x, 'system', 'Mashina topilmadi'); $n++; } });
        return $n;
    }
}
