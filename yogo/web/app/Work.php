<?php
declare(strict_types=1);
/** Haydovchi intizomi: faollik bali, kunlik va haftalik bonus-jarima rejasi, qisqa safar jarimasi */
final class Work {
    public const KINDS = ['accept', 'decline', 'timeout', 'cancel', 'daily', 'manual'];
    /** Jarima va bonus kimning hisobiga yoziladi: avtopark haydovchisida pul avtoparkniki */
    private static function owner(int $driver): array {
        $f = Db::val("SELECT f.id FROM drivers d JOIN fleets f ON f.id=d.fleet_id AND f.status='active' WHERE d.user_id=?", [$driver]); return $f ? ['fleet', (int)$f] : ['user', $driver];
    }
    public static function points(int $driver, string $kind, ?int $ride = null, ?int $delta = null, string $note = ''): void {
        if ($kind !== 'manual' && !Settings::on('activity')) return;
        $delta ??= (int)Settings::num("points_$kind"); if ($delta === 0) return;
        Db::tx(function () use ($driver, $kind, $ride, $delta, $note) {
            $was = Db::val('SELECT points FROM drivers WHERE user_id=? FOR UPDATE', [$driver]); if ($was === null) return; $was = (int)$was; $min = (int)Settings::num('points_min');
            $now = max(0, min((int)Settings::num('points_max'), $was + $delta)); if ($now === $was) return;
            Db::update('drivers', ['points' => $now], 'user_id=?', [$driver]); Db::insert('point_log', ['driver_id' => $driver, 'ride_id' => $ride, 'kind' => $kind, 'delta' => $now - $was, 'after_points' => $now, 'note' => $note]);
            if ($was >= $min && $now < $min) Notify::user($driver, 'Faollik bali past', "Ball $now. $min dan past bo'lsa buyurtma kelmaydi");
        });
    }
    /** Javobsiz qolgan takliflarni Go belgilaydi, ball shu yerda yechiladi */
    public static function missed(): int {
        $l = Db::all('SELECT id,driver_id,ride_id FROM offers WHERE missed=1 LIMIT 500'); $n = 0;
        foreach ($l as $o) if (Db::update('offers', ['missed' => 2], 'id=? AND missed=1', [$o['id']])) { self::points((int)$o['driver_id'], 'timeout', (int)$o['ride_id']); $n++; }
        return $n;
    }
    /** Past ball har kuni ozgina tiklanadi, aks holda buyurtmasiz qolgan haydovchi qayta ko'tarila olmaydi */
    public static function daily(): int {
        $add = (int)Settings::num('points_daily'); $top = (int)Settings::num('points_start'); if (!Settings::on('activity') || $add <= 0) return 0;
        $tz = 3600 * (int)Settings::get('tz_offset'); $day = gmdate('Y-m-d H:i:s', intdiv(time() + $tz, 86400) * 86400 - $tz); $n = 0;
        foreach (Db::all("SELECT user_id,points FROM drivers d WHERE points<? AND status='approved' AND NOT EXISTS (SELECT 1 FROM point_log p WHERE p.driver_id=d.user_id AND p.kind='daily' AND p.at>=?) LIMIT 500", [$top, $day]) as $d) { self::points((int)$d['user_id'], 'daily', null, min($add, $top - (int)$d['points'])); $n++; }
        return $n;
    }
    /** Davr boshi va oxiri (UTC vaqt tamg'asi): kun yoki dushanbadan boshlanadigan hafta. $back=1 — tugagan davr */
    private static function span(string $period, int $back): array {
        $tz = 3600 * (int)Settings::get('tz_offset'); $d = intdiv(time() + $tz, 86400); $len = $period === 'week' ? 7 : 1;
        $s = $period === 'week' ? $d - ($d + 3) % 7 : $d; $s -= $back * $len; return [$s * 86400 - $tz, ($s + $len) * 86400 - $tz, gmdate('Ymd', $s * 86400)];
    }
    /** Bitta mijoz bilan kuniga 2 tadan ortiq safar sanalmaydi (o'zaro soxta safarlarga qarshi) */
    private static function done(int $driver, int $a, int $b): int {
        $tz = (int)Settings::get('tz_offset');
        return (int)Db::val("SELECT COALESCE(SUM(LEAST(c,2)),0) FROM (SELECT COUNT(*) c FROM rides WHERE driver_id=? AND client_id<>? AND status='done' AND is_demo=0 AND done_at>=? AND done_at<? GROUP BY client_id, DATE(done_at + INTERVAL $tz HOUR)) x", [$driver, $driver, gmdate('Y-m-d H:i:s', $a), gmdate('Y-m-d H:i:s', $b)]);
    }
    /** Davr tugagach hisob-kitob. Jarima faqat shu davrda buyurtma taklif qilingan haydovchiga: dam olgan odam jazolanmaydi */
    public static function settle(): int {
        $n = 0;
        foreach (Db::all('SELECT * FROM work_plans WHERE active=1') as $p) {
            [$a, $b, $key] = self::span($p['period'], 1); if ($p['last_key'] === $key) continue;
            // Yangi reja o'zidan oldingi davr uchun hisoblanmaydi
            if ($p['last_key'] !== null) foreach (Db::all("SELECT d.user_id FROM drivers d WHERE d.status='approved' AND EXISTS (SELECT 1 FROM offers o WHERE o.driver_id=d.user_id AND o.at>=? AND o.at<?)", [gmdate('Y-m-d H:i:s', $a), gmdate('Y-m-d H:i:s', $b)]) as $d) {
                $id = (int)$d['user_id']; $done = self::done($id, $a, $b); $ok = $done >= (int)$p['n_rides']; $sum = $ok ? (int)$p['bonus'] : -(int)$p['fine']; if (!$sum) continue;
                [$o, $oid] = self::owner($id);
                if (Ledger::add($o, $oid, $sum, $ok ? 'plan_bonus' : 'plan_fine', "plan:{$p['id']}:$key:$id", null, 'money', $p['name'])) { Notify::user($id, $ok ? 'Reja bajarildi: bonus ' . som($sum) : 'Reja bajarilmadi: jarima ' . som(-$sum), "{$p['name']}: $done / {$p['n_rides']} safar"); $n++; }
            }
            Db::update('work_plans', ['last_key' => $key], 'id=?', [$p['id']]);
        }
        return $n;
    }
    /** Manzilga bormay, olish joyi yonida yakunlangan safar: jarima va vaqtincha to'xtatish */
    public static function shortTrip(array $r, array $d): void {
        $m = (int)Settings::num('short_m'); $f = (int)Settings::num('short_fine'); $min = (int)Settings::num('short_block');
        if ($m <= 0 || ($f <= 0 && $min <= 0) || $r['to_lat'] === null || $r['rental_id'] || json_decode($r['stops'] ?? '[]', true) || !$d['lat'] || !$d['pos_at'] || $d['pos_at'] < now(-90)) return;
        $km = fn($a, $b) => 1000 * Geo::km((float)$r['from_lat'], (float)$r['from_lng'], (float)$a, (float)$b);
        if ($km($r['to_lat'], $r['to_lng']) <= $m * 1.5 || $km($d['lat'], $d['lng']) >= $m) return;
        $id = (int)$d['user_id']; [$o, $oid] = self::owner($id);
        if ($f > 0) Ledger::add($o, $oid, -$f, 'short_fine', "short:{$r['id']}", (int)$r['id']);
        if ($min > 0) Db::update('drivers', ['pause_until' => now(60 * $min)], 'user_id=?', [$id]);
        Rides::event((int)$r['id'], 'short_trip', $id, som($f) . ", $min daq");
        Notify::user($id, 'Qisqa safar', trim(($f > 0 ? 'Jarima ' . som($f) . '. ' : '') . ($min > 0 ? "$min daqiqa buyurtma kelmaydi" : '')), (int)$r['id']);
    }
    /** Haydovchi ilovasi uchun holat */
    public static function view(int $driver): array {
        $d = Db::one('SELECT points,ad_car,pause_until FROM drivers WHERE user_id=?', [$driver]); $pl = [];
        foreach (Db::all('SELECT * FROM work_plans WHERE active=1 ORDER BY period,n_rides') as $p) { [$a, $b] = self::span($p['period'], 0); $pl[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'period' => $p['period'], 'n' => (int)$p['n_rides'], 'bonus' => (int)$p['bonus'], 'fine' => (int)$p['fine'], 'done' => self::done($driver, $a, $b)]; }
        $on = Settings::on('activity'); $g = fn($k) => (int)Settings::num("points_$k");
        return ['activity' => $on ? ['points' => (int)$d['points'], 'min' => $g('min'), 'max' => $g('max'), 'rules' => ['accept' => $g('accept'), 'decline' => $g('decline'), 'timeout' => $g('timeout'), 'cancel' => $g('cancel')], 'log' => self::log($driver, 20)] : null, 'plans' => $pl, 'ad_car' => (bool)$d['ad_car'], 'pause_until' => $d['pause_until'] && $d['pause_until'] > now() ? $d['pause_until'] : null];
    }
    public static function log(int $driver, int $n): array { return Db::all("SELECT kind,delta,after_points,ride_id,note,at FROM point_log WHERE driver_id=? ORDER BY id DESC LIMIT $n", [$driver]); }

    // ---- Naqd yoki karta orqali hisob to'ldirish: haydovchi so'raydi, xodim pulni olgach tasdiqlaydi
    public static function askTopup(int $driver, int $sum, string $method, string $note): array {
        Settings::need('topup_ask'); if (trim(Settings::get("topup_$method")) === '') fail('pay_off');
        return Db::tx(function () use ($driver, $sum, $method, $note) {
            Db::one('SELECT user_id FROM drivers WHERE user_id=? FOR UPDATE', [$driver]); if ((int)Db::val("SELECT COUNT(*) FROM topups WHERE driver_id=? AND status='new'", [$driver]) >= 3) fail('already');
            $id = Db::insert('topups', ['driver_id' => $driver, 'amount' => $sum, 'method' => $method, 'note' => $note]); Notify::push('staff', 'topup', ['id' => $id]); return ['id' => $id];
        });
    }
    public static function topup(int $id, bool $ok, int $staff, string $why): void {
        Db::tx(function () use ($id, $ok, $staff, $why) {
            $t = Db::one("SELECT * FROM topups WHERE id=? AND status='new' FOR UPDATE", [$id]) ?? fail('already', 409);
            if ($ok) { [$o, $oid] = self::owner((int)$t['driver_id']); Ledger::add($o, $oid, (int)$t['amount'], 'topup', "topreq:$id", null, 'money', $t['method'] === 'cash' ? 'Naqd' : 'Karta'); }
            Db::update('topups', ['status' => $ok ? 'paid' : 'rejected', 'reason' => $ok ? null : $why, 'done_at' => now()], 'id=?', [$id]);
            Notify::user((int)$t['driver_id'], $ok ? 'Hisob to\'ldirildi' : 'To\'ldirish so\'rovi rad etildi', som((int)$t['amount']) . ($ok ? '' : ". $why")); Auth::audit($staff, 'topup', "#$id " . ($ok ? 'paid ' : 'rejected ') . $t['amount']);
        });
    }
}
