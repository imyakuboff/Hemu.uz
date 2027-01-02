<?php
declare(strict_types=1);
/** Go xizmati har 20 soniyada chaqiradi; oddiy cron ham bo'ladi: php web/cli.php cron */
final class Cron {
    public static function run(): array {
        if (!Db::val("SELECT GET_LOCK('yogo_cron',0)")) return ['busy' => true];
        try {
            $o = [];
            foreach (['scheduled', 'expired', 'regular', 'documents', 'hours', 'subs', 'fleets', 'cleanup', 'radars', 'missed', 'points', 'plans', 'radio', 'trips', 'calls', 'push'] as $j) { try { $o[$j] = self::$j(); } catch (Throwable $e) { error_log("cron $j: $e"); $o[$j] = 'error'; } }
            $o['hooks'] = Business::sendHooks(); return $o;
        } finally { Db::val("SELECT RELEASE_LOCK('yogo_cron')"); }
    }
    /** Oldindan buyurtma vaqti yaqinlashdi */
    private static function scheduled(): int {
        $n = 0;
        foreach (Db::all("SELECT id FROM rides WHERE status='scheduled' AND at<=?", [now(1200)]) as $x) Db::tx(function () use ($x, &$n) {
            $r = Rides::lock((int)$x['id']); if ($r['status'] !== 'scheduled') return;
            $busy = $r['driver_id'] && (Db::val("SELECT 1 FROM rides WHERE driver_id=? AND status IN ('accepted','arrived','started') LIMIT 1", [$r['driver_id']]) || !Db::val("SELECT 1 FROM drivers WHERE user_id=? AND online=1 AND status='approved'", [$r['driver_id']]));
            // Haydovchi hali liniyada bo'lmasa, jo'nashga 10 daqiqagacha kutamiz
            if ($busy && strtotime($r['at'] . ' UTC') > time() + 600) return;
            if ($r['driver_id'] && !$busy) Db::update('rides', ['status' => 'accepted', 'accepted_at' => now(), 'promise_at' => $r['at']], 'id=?', [$r['id']]);
            else Db::update('rides', ['status' => 'searching', 'driver_id' => null, 'search_at' => now()], 'id=?', [$r['id']]);
            Rides::event((int)$r['id'], 'time_came'); Rides::changed((int)$r['id']); $n++;
        });
        return $n;
    }
    private static function expired(): int {
        $n = 0; $min = (int)Settings::get('search_minutes');
        foreach (Db::all("SELECT id FROM rides WHERE status='searching' AND search_at<?", [now(-60 * $min)]) as $x) Db::tx(function () use ($x, $min, &$n) {
            $r = Rides::lock((int)$x['id']); if ($r['status'] !== 'searching' || $r['search_at'] >= now(-60 * $min)) return; $id = (int)$r['id'];
            if ($r['held']) Ledger::add('user', (int)$r['client_id'], (int)$r['held'], 'unhold', "unhold:$id", $id); if ($r['bonus_used']) Ledger::add('user', (int)$r['client_id'], (int)$r['bonus_used'], 'bonus_back', "bback:$id", $id, 'bonus');
            Db::update('rides', ['status' => 'no_car', 'held' => 0], 'id=?', [$id]); Db::run("UPDATE offers SET status='expired' WHERE ride_id=? AND status='sent'", [$id]); Rides::event($id, 'no_car'); Notify::user((int)$r['client_id'], 'Bo\'sh mashina topilmadi', 'Birozdan keyin qayta urinib ko\'ring', $id); Rides::changed($id); $n++;
        });
        return $n;
    }
    /** Jadval: jo'nashga 2 soat qolganda buyurtma yaratiladi */
    private static function regular(): int {
        if (!Settings::on('regular')) return 0;
        $n = 0; $tz = 3600 * (int)Settings::get('tz_offset');
        foreach (Db::all('SELECT * FROM regulars WHERE active=1') as $g) foreach ([0, 1] as $plus) {
            $day = gmdate('Y-m-d', time() + $tz + 86400 * $plus); $at = strtotime("$day {$g['hm']} UTC") - $tz;
            if ($at < time() + 60 || $at > time() + 7200 || ($g['last_day'] && $g['last_day'] >= $day) || !in_array(gmdate('N', $at + $tz), explode(',', $g['days']), true)) continue;
            if (!Db::update('regulars', ['last_day' => $day], 'id=? AND (last_day IS NULL OR last_day<?)', [$g['id'], $day])) continue;
            try { Rides::create((int)$g['user_id'], json_decode($g['route'], true) + ['class_id' => $g['class_id'], 'pay' => $g['pay'], 'at' => gmdate('c', $at)], 'regular'); Notify::user((int)$g['user_id'], "Jadval bo'yicha safar: {$g['hm']}", 'Buyurtma yaratildi'); $n++; }
            catch (Fail $e) { Notify::user((int)$g['user_id'], "Jadval bo'yicha buyurtma yaratilmadi", Lang::err($e->err, 'uz', $e->vars)); }
        }
        return $n;
    }
    private static function documents(): int {
        $n = 0; foreach (Db::all("SELECT * FROM documents WHERE status='ok' AND reminded=0 AND expires_on<=?", [gmdate('Y-m-d', time() + 14 * 86400)]) as $d) { Db::update('documents', ['reminded' => 1], 'id=?', [$d['id']]); Notify::user((int)$d['driver_id'], 'Hujjat muddati tugayapti', "{$d['kind']}: {$d['expires_on']}"); $n++; }
        Db::run("UPDATE drivers SET online=0 WHERE online=1 AND EXISTS (SELECT 1 FROM documents x WHERE x.driver_id=drivers.user_id AND x.expires_on<?)", [gmdate('Y-m-d')]);
        return $n;
    }
    /** Liniyadagi vaqtni hisoblash. online_since har safar yangilanadi, shuning uchun daqiqalar ikki marta qo'shilmaydi */
    private static function hours(): int {
        $n = 0; $day = gmdate('Y-m-d', time() + 3600 * (int)Settings::get('tz_offset')); $max = 60 * (int)Settings::get('hours_max');
        foreach (Db::all('SELECT user_id,line_day,line_minutes,online_since FROM drivers WHERE online=1 AND online_since<=?', [now(-60)]) as $d) {
            $m = intdiv(time() - strtotime($d['online_since'] . ' UTC'), 60); $sum = ($d['line_day'] === $day ? $d['line_minutes'] : 0) + $m;
            Db::update('drivers', ['line_day' => $day, 'line_minutes' => $sum, 'online_since' => gmdate('Y-m-d H:i:s', strtotime($d['online_since'] . ' UTC') + 60 * $m)], 'user_id=?', [$d['user_id']]);
            if (Settings::on('hours_limit') && $sum >= $max && !Db::val("SELECT 1 FROM rides WHERE driver_id=? AND status IN ('accepted','arrived','started') LIMIT 1", [$d['user_id']])) { Db::update('drivers', ['online' => 0], 'user_id=?', [$d['user_id']]); Notify::user((int)$d['user_id'], 'Dam olish vaqti', 'Bugungi liniya limiti tugadi'); $n++; }
        }
        Db::run('UPDATE drivers SET online=0 WHERE online=1 AND (pos_at IS NULL OR pos_at<?) AND online_since<?', [now(-1800), now(-1800)]);
        return $n;
    }
    private static function subs(): int {
        $n = 0; foreach (Db::all('SELECT d.user_id,p.* FROM drivers d JOIN sub_plans p ON p.id=d.sub_plan AND p.active=1 WHERE d.sub_auto=1 AND d.sub_until<?', [now()]) as $d) { try { self::subscribe((int)$d['user_id'], (int)$d['id']); $n++; } catch (Fail) { Db::update('drivers', ['sub_auto' => 0], 'user_id=?', [$d['user_id']]); Notify::user((int)$d['user_id'], 'Obuna uzaytirilmadi', 'Hisobda pul yetarli emas'); } }
        return $n;
    }
    public static function subscribe(int $driver, int $plan): string {
        Settings::need('driver_subs'); $p = Db::one('SELECT * FROM sub_plans WHERE id=? AND active=1', [$plan]) ?? fail('not_found', 404);
        return Db::tx(function () use ($driver, $p) {
            $d = Db::one('SELECT sub_until FROM drivers WHERE user_id=? FOR UPDATE', [$driver]); $from = max(time(), $d['sub_until'] ? strtotime($d['sub_until'] . ' UTC') : 0);
            Ledger::add('user', $driver, -(int)$p['price'], 'subscription', null, null, 'money', $p['name'], 0); $u = gmdate('Y-m-d H:i:s', $from + 86400 * $p['days']);
            Db::update('drivers', ['sub_until' => $u, 'sub_plan' => $p['id']], 'user_id=?', [$driver]); return $u;
        });
    }
    private static function fleets(): int {
        $n = 0; $d = gmdate('Y-m-d'); foreach (Db::all("SELECT * FROM fleets WHERE status='active' AND monthly_fee>0 AND (fee_paid_until IS NULL OR fee_paid_until<=?)", [$d]) as $f) { Db::tx(function () use ($f, $d) { if (Ledger::add('fleet', (int)$f['id'], -(int)$f['monthly_fee'], 'fleet_fee', "ffee:{$f['id']}:$d")) Db::update('fleets', ['fee_paid_until' => gmdate('Y-m-d', time() + 30 * 86400)], 'id=?', [$f['id']]); }); $n++; }
        return $n;
    }
    private static function missed(): int { return Work::missed(); }
    private static function points(): int { return Work::daily(); }
    private static function plans(): int { return Work::settle(); }
    private static function radio(): int { return Radio::clean(); }
    private static function radars(): int { return Radars::cron(); }
    private static function cleanup(): int { Db::run('DELETE FROM rate_hits WHERE at<?', [now(-7200)]); Db::run('DELETE FROM quotes WHERE expires_at<?', [now(-86400)]); Db::run('DELETE FROM auth_codes WHERE expires_at<?', [now(-3600)]); return Db::run('DELETE FROM sessions WHERE expires_at<?', [now()])->rowCount(); }
    private static function trips(): int { return Trips::cron(); }
    private static function calls(): int { return Calls::cron(); }
    private static function push(): int { return Notify::due(); }
}
