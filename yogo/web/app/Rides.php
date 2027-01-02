<?php
declare(strict_types=1);
final class Rides {
    public const ACTIVE = "('searching','accepted','arrived','started')";
    public static function event(int $id, string $kind, ?int $who = null, string $note = ''): void { Db::insert('ride_events', ['ride_id' => $id, 'kind' => $kind, 'who' => $who, 'note' => mb_substr($note, 0, 300)]); }
    public static function lock(int $id): array { return Db::one('SELECT * FROM rides WHERE id=? FOR UPDATE', [$id]) ?? fail('not_found', 404); }
    /** Holat o'zgargani haqida hammaga xabar */
    public static function changed(int $id): void {
        $r = Db::one('SELECT id,status,client_id,driver_id,company_id,share_token FROM rides WHERE id=?', [$id]);
        $d = ['id' => $r['id'], 'status' => $r['status']];
        Notify::push("user:{$r['client_id']}", 'ride', $d); if ($r['driver_id']) Notify::push("user:{$r['driver_id']}", 'ride', $d);
        Notify::push('staff', 'ride', $d); if ($r['share_token']) Notify::push("share:{$r['share_token']}", 'ride', $d);
        if ($r['company_id']) Business::hook((int)$r['company_id'], $id);
    }

    /** @param array $x quote_id|narx maydonlari, class_id, pay, comment, rider_*, receiver_*, change_from, use_bonus... */
    public static function create(int $client, array $x, string $source = 'app', ?int $operator = null): array {
        if (!empty($x['quote_id'])) {
            $q = Db::one('SELECT * FROM quotes WHERE id=? AND expires_at>?', [(string)$x['quote_id'], now()]) ?? fail('quote_old');
            // Mehmon hisoblagan narx kirgandan keyin ham amal qiladi, birovniki — yo'q
            if ($q['user_id'] && (int)$q['user_id'] !== $client && !$operator) fail('quote_old');
            $q = json_decode($q['data'], true);
            if (!empty($x['promo']) || !empty($x['refresh'])) $q = Fare::quote(array_merge($x, array_intersect_key($q, array_flip(['service', 'from', 'to', 'stops', 'options', 'rental_id', 'parcel_size'])), ['at' => $q['at'] ? $q['at'] . ' UTC' : null]), $client);
        } else $q = Fare::quote($x, $client);
        $c = null; foreach ($q['classes'] as $k) if ($k['class_id'] == ($x['class_id'] ?? 0)) $c = $k;
        $c ?? fail('need_field', 422, ['field' => 'class_id']);
        return Db::tx(function () use ($client, $x, $q, $c, $source, $operator) {
            $u = Db::one('SELECT * FROM users WHERE id=? FOR UPDATE', [$client]); if (!$u || $u['blocked']) fail('blocked', 403);
            if (!$q['at'] && !$operator && $source !== 'api' && (int)Db::val('SELECT COUNT(*) FROM rides WHERE client_id=? AND status IN ' . self::ACTIVE, [$client]) >= 3) fail('too_many_rides');
            // Kelishilgan narx: faqat dispetcher belgilaydi
            if ($operator && !empty($x['fixed_price'])) { if (!is_numeric($x['fixed_price']) || $x['fixed_price'] < 1000 || $x['fixed_price'] > 100000000) fail('bad_field', 422, ['field' => 'fixed_price']); $c = ['price' => (int)$x['fixed_price'], 'discount' => 0, 'promo_id' => null, 'pass_id' => null, 'surge' => 1, 'lines' => [['fixed', (int)$x['fixed_price']]]] + $c; }
            $price = $c['price']; $disc = (int)$c['discount'];
            if ($c['promo_id']) { $p = Db::one('SELECT * FROM promos WHERE id=? AND active=1 FOR UPDATE', [$c['promo_id']]); $disc = $p ? Promo::sum($p, $client, (int)$c['class_id'], $price) : 0; }
            $pay = in_array($x['pay'] ?? 'cash', ['cash', 'wallet', 'company'], true) ? ($x['pay'] ?? 'cash') : 'cash';
            if (in_array($source, ['sms'], true)) $pay = 'cash';
            $bonus = 0;
            if (!empty($x['use_bonus']) && Settings::on('cashback')) $bonus = max(0, min(Ledger::balance('user', $client, 'bonus'), intdiv(($price - $disc) * (int)Settings::get('bonus_pay_pct'), 100)));
            $due = $price - $disc - $bonus; $person = null;
            if ($pay === 'company') $person = Business::check($client, $due, $x['company_person'] ?? null);
            $dlv = $q['service'] === 'delivery'; $leave = $dlv && !empty($x['leave_door']) && Settings::on('leave_door');
            $id = Db::insert('rides', [
                'service' => $q['service'], 'source' => $source, 'status' => $q['at'] ? 'scheduled' : 'searching', 'client_id' => $client, 'class_id' => $c['class_id'], 'tariff_id' => $c['tariff_id'], 'zone_id' => $q['zone_id'],
                'company_id' => $person['company_id'] ?? null, 'company_person' => $person['id'] ?? null, 'point_id' => $x['point_id'] ?? null, 'operator_id' => $operator, 'reference' => ($x['reference'] ?? '') !== '' ? mb_substr((string)$x['reference'], 0, 80) : null,
                'rider_name' => mb_substr((string)($x['rider_name'] ?? ''), 0, 80) ?: null, 'rider_phone' => !empty($x['rider_phone']) ? Http::phone((string)$x['rider_phone']) : null,
                'from_title' => $q['from']['title'], 'from_lat' => $q['from']['lat'], 'from_lng' => $q['from']['lng'], 'to_title' => $q['to']['title'] ?? null, 'to_lat' => $q['to']['lat'] ?? null, 'to_lng' => $q['to']['lng'] ?? null,
                'stops' => json_encode($q['stops'], JSON_UNESCAPED_UNICODE), 'options' => json_encode($q['options']), 'comment' => mb_substr((string)($x['comment'] ?? ''), 0, 400) ?: null, 'rental_id' => $q['rental_id'], 'at' => $q['at'],
                'km' => $q['km'], 'minutes' => $q['min'], 'surge' => $c['surge'], 'price' => $price, 'lines_json' => json_encode($c['lines']), 'promo_id' => $disc ? $c['promo_id'] : null, 'pass_id' => $c['pass_id'], 'discount' => $disc, 'bonus_used' => $bonus, 'pay' => $pay,
                'change_from' => $pay === 'cash' && Settings::on('change') && !empty($x['change_from']) ? max(0, min(10000000, (int)$x['change_from'])) : null, 'pin' => Settings::on('pin') && !$dlv ? sprintf('%04d', random_int(0, 9999)) : null, 'share_token' => token(24),
                'parcel_size' => $q['parcel_size'], 'receiver_name' => $dlv ? mb_substr((string)($x['receiver_name'] ?? ''), 0, 80) : null, 'receiver_phone' => $dlv && !empty($x['receiver_phone']) ? Http::phone((string)$x['receiver_phone']) : null,
                'receiver_code' => $dlv && !$leave && Settings::on('receiver_code') ? sprintf('%04d', random_int(0, 9999)) : null, 'leave_door' => $leave, 'search_at' => $q['at'] ? null : now(), 'is_demo' => $u['is_demo'],
            ]);
            if ($bonus) Ledger::add('user', $client, -$bonus, 'bonus_pay', "bonus:$id", $id, 'bonus', '', 0);
            if ($pay === 'wallet') { Ledger::add('user', $client, -$due, 'hold', "hold:$id", $id, 'money', '', 0); Db::update('rides', ['held' => $due], 'id=?', [$id]); }
            if ($dlv && !empty($x['receiver_phone'])) { $url = env('APP_URL') . '/t/' . Db::val('SELECT share_token FROM rides WHERE id=?', [$id]); $code = Db::val('SELECT receiver_code FROM rides WHERE id=?', [$id]); $ph = Http::phone((string)$x['receiver_phone']); Notify::later(fn() => Notify::sms($ph, "Sizga posilka: $url" . ($code ? " Kod: $code" : ''))); }
            self::event($id, 'created', $operator ?? $client, $source); self::changed($id);
            return self::view(Db::one('SELECT * FROM rides WHERE id=?', [$id]), 'client');
        });
    }

    /** Haydovchi buyurtmani oldi (taklif, doska yoki dispetcher tayinlashi) */
    /** Dispetcher buyurtmani majburlamay, tanlangan haydovchiga taklif qiladi: rad etsa yoki javob bermasa, qidiruv davom etadi */
    public static function offer(int $id, int $driver, int $who): array {
        return Db::tx(function () use ($id, $driver, $who) {
            $r = self::lock($id); if ($r['status'] !== 'searching') fail('bad_step', 409);
            $d = Db::one('SELECT * FROM drivers WHERE user_id=? FOR UPDATE', [$driver]) ?? fail('not_driver'); if ($d['status'] !== 'approved') fail('not_approved');
            if (!(int)$d['online'] || Db::val("SELECT 1 FROM rides WHERE driver_id=? AND status IN ('accepted','arrived','started') LIMIT 1", [$driver]) || Db::val("SELECT 1 FROM offers WHERE driver_id=? AND status='sent' AND ride_id<>? AND expires_at>? LIMIT 1", [$driver, $id, now()])) fail('driver_busy', 409);
            Db::run("UPDATE offers SET status='expired' WHERE ride_id=? AND status='sent'", [$id]); Db::run('DELETE FROM offers WHERE ride_id=? AND driver_id=?', [$id, $driver]);
            $s = max(20, (int)Settings::get('offer_seconds')); $km = round(Geo::km((float)($d['lat'] ?? $r['from_lat']), (float)($d['lng'] ?? $r['from_lng']), (float)$r['from_lat'], (float)$r['from_lng']), 2);
            Db::insert('offers', ['ride_id' => $id, 'driver_id' => $driver, 'km' => $km, 'expires_at' => now($s), 'at' => now()]); Db::run('UPDATE drivers SET offers_cnt=offers_cnt+1 WHERE user_id=?', [$driver]);
            self::event($id, 'offered', $who, "#$driver"); Notify::push("user:$driver", 'offer', ['ride_id' => $id, 'km' => $km, 'left' => $s]); return ['seconds' => $s];
        });
    }
    public static function assign(int $id, int $driver, string $how, ?int $who = null): array {
        return Db::tx(function () use ($id, $driver, $how, $who) {
            $r = self::lock($id);
            $d = Db::one('SELECT * FROM drivers WHERE user_id=? FOR UPDATE', [$driver]) ?? fail('not_driver');
            if ($d['status'] !== 'approved') fail('not_approved');
            if ($how === 'offer') {
                if ($r['status'] !== 'searching') fail('ride_taken', 409);
                if (Db::run("UPDATE offers SET status='accepted' WHERE ride_id=? AND driver_id=? AND status='sent' AND expires_at>?", [$id, $driver, now(-2)])->rowCount() === 0) fail('offer_old', 409);
            } elseif ($how === 'board') { if ($r['status'] !== 'scheduled' || $r['driver_id']) fail('ride_taken', 409); }
            elseif (!in_array($r['status'], ['scheduled', 'searching', 'accepted', 'arrived', 'no_car'], true)) fail('bad_step', 409);
            // 2-liniya: safarni tugatayotgan haydovchi bitta keyingi buyurtmani oldindan oladi
            $cur = Db::all("SELECT status,to_lat,to_lng FROM rides WHERE driver_id=? AND id<>? AND status IN ('accepted','arrived','started')", [$driver, $id]);
            if ($r['status'] !== 'scheduled' && $cur && !(Settings::on('next_order') && count($cur) === 1 && $cur[0]['status'] === 'started' && $cur[0]['to_lat'] !== null)) fail('driver_busy', 409);
            $old = $r['driver_id'];
            if ($r['status'] === 'scheduled') Db::update('rides', ['driver_id' => $driver], 'id=?', [$id]);
            else {
                $via = $cur ? [['lat' => $cur[0]['to_lat'], 'lng' => $cur[0]['to_lng']]] : []; $eta = $d['lat'] ? Geo::route([['lat' => $d['lat'], 'lng' => $d['lng']], ...$via, ['lat' => $r['from_lat'], 'lng' => $r['from_lng']]])['min'] : 10;
                Db::update('rides', ['driver_id' => $driver, 'status' => 'accepted', 'accepted_at' => now(), 'promise_at' => now($eta * 60)], 'id=?', [$id]);
            }
            Db::run("UPDATE offers SET status='expired' WHERE ride_id=? AND status='sent'", [$id]);
            self::event($id, 'assigned', $who ?? $driver, $how); if ($how === 'offer') Work::points($driver, 'accept', $id);
            if ($old && (int)$old !== $driver) Notify::user((int)$old, "Buyurtma №$id boshqa haydovchiga berildi", '', $id);
            Notify::user((int)$r['client_id'], 'Haydovchi topildi', trim("{$d['color']} {$d['car']}, {$d['plate']}"), $id);
            if ($how === 'staff') Notify::user($driver, "Dispetcher sizga buyurtma berdi: №$id", $r['from_title'], $id);
            self::changed($id);
            return self::view(Db::one('SELECT * FROM rides WHERE id=?', [$id]), 'driver');
        });
    }

    public static function step(int $id, string $step, int $who, array $x = [], bool $staff = false): array {
        return Db::tx(function () use ($id, $step, $who, $x, $staff) {
            $r = self::lock($id); if (!$staff && (int)$r['driver_id'] !== $who) fail('not_found', 404);
            $prev = ['arrived' => 'accepted', 'start' => 'arrived', 'done' => 'started'][$step] ?? fail('bad_step');
            if ($r['status'] !== $prev) fail('bad_step', 409);
            if ($step === 'arrived' && Db::val("SELECT 1 FROM rides WHERE driver_id=? AND id<>? AND status='started' LIMIT 1", [$r['driver_id'], $id])) fail('active_ride', 409);
            if ($step === 'arrived') {
                Db::update('rides', ['status' => 'arrived', 'arrived_at' => now()], 'id=?', [$id]);
                if (Settings::on('promise') && $r['promise_at'] && strtotime($r['promise_at'] . ' UTC') + 60 * Settings::num('promise_late_min') < time() && !$r['promise_paid']) {
                    Ledger::add('user', (int)$r['client_id'], (int)Settings::get('promise_bonus'), 'promise', "promise:$id", $id, 'bonus'); Db::update('rides', ['promise_paid' => 1], 'id=?', [$id]);
                    Notify::user((int)$r['client_id'], 'Kechikkanimiz uchun uzr', som((int)Settings::get('promise_bonus')) . ' bonus berildi', $id);
                }
                Notify::user((int)$r['client_id'], 'Mashina keldi', $r['from_title'], $id);
            } elseif ($step === 'start') {
                if ($r['pin'] && !$staff && !hash_equals($r['pin'], (string)($x['pin'] ?? ''))) { Http::limit("pin:$id", 5, 600); fail('pin_bad'); }
                $t = Db::one('SELECT * FROM tariffs WHERE id=?', [$r['tariff_id']]); $w = max(0, (int)floor((time() - strtotime($r['arrived_at'] . ' UTC')) / 60) - (int)$t['free_wait']);
                Db::update('rides', ['status' => 'started', 'started_at' => now(), 'wait_fee' => min($w, 120) * $t['wait_min']], 'id=?', [$id]);
            } else {
                if ($r['service'] === 'delivery' && !$staff) {
                    if ($r['receiver_code'] && !hash_equals($r['receiver_code'], (string)($x['code'] ?? ''))) { Http::limit("rcode:$id", 5, 600); fail('code_bad'); }
                    if (($r['leave_door'] || Settings::on('delivery_photo')) && !$r['photo']) fail('need_photo');
                }
                self::settle($r); if (!$staff) Work::shortTrip($r, Db::one('SELECT * FROM drivers WHERE user_id=?', [$r['driver_id']]));
            }
            self::event($id, $step, $who); self::changed($id);
            return self::view(Db::one('SELECT * FROM rides WHERE id=?', [$id]), 'driver');
        });
    }

    /** Yakuniy hisob-kitob. Haydovchi har doim to'liq narxdan oladi, chegirmani xizmat ko'taradi. */
    private static function settle(array $r): void {
        $id = (int)$r['id']; $client = (int)$r['client_id']; $driver = (int)$r['driver_id'];
        $extra = 0;
        if ($r['rental_id'] && ($n = Db::one('SELECT * FROM rentals WHERE id=?', [$r['rental_id']]))) $extra = max(0, (int)ceil((time() - strtotime($r['started_at'] . ' UTC')) / 60) - $n['hours'] * 60) * $n['extra_min'];
        $price = $r['price'] + $r['raised'] + $r['wait_fee'] + $extra; $due = $price - $r['discount'] - $r['bonus_used'];
        $d = Db::one('SELECT d.*, f.share_pct FROM drivers d LEFT JOIN fleets f ON f.id=d.fleet_id AND f.status=\'active\' WHERE d.user_id=?', [$driver]);
        $pct = (Settings::on('driver_subs') || Settings::on('goals')) && $d['sub_until'] && $d['sub_until'] > now() ? 0 : (float)Db::val('SELECT commission_pct FROM tariffs WHERE id=?', [$r['tariff_id']]);
        if ($d['ad_car']) $pct *= 1 - min(100, max(0, Settings::num('ad_discount'))) / 100; // mashinasida reklama bor
        $com = (int)round($price * $pct / 100);
        if ($r['pay'] === 'wallet') {
            // Bandlangan summadan farqi (kutish, narx oshirish) hisobdan olinadi; yetmasa qarz bo'lib yoziladi
            if ($due !== (int)$r['held']) Ledger::add('user', $client, (int)$r['held'] - $due, 'ride_fix', "fix:$id", $id);
        } elseif ($r['pay'] === 'company') Ledger::add('company', (int)$r['company_id'], -$due, 'ride', "ride:$id", $id);
        $net = $price - $com - ($r['pay'] === 'cash' ? $due : 0);
        if ($d['share_pct'] !== null) {
            Ledger::add('fleet', (int)$d['fleet_id'], $net, 'ride', "drv:$id", $id, 'money', '#' . $driver);
        } else Ledger::add('user', $driver, $net, $r['pay'] === 'cash' ? 'commission' : 'ride', "drv:$id", $id);
        Db::update('rides', ['status' => 'done', 'done_at' => now(), 'price' => $price, 'commission' => $com, 'held' => 0], 'id=?', [$id]); Goals::pay($driver);
        if (Settings::on('cashback') && $r['pay'] !== 'company' && ($b = intdiv(max(0, $due) * (int)Settings::get('cashback_pct'), 100))) Ledger::add('user', $client, $b, 'cashback', "cb:$id", $id, 'bonus');
        $u = Db::one('SELECT ref_by, ref_paid FROM users WHERE id=? FOR UPDATE', [$client]);
        if (Settings::on('referral') && $u['ref_by'] && !$u['ref_paid']) {
            Db::update('users', ['ref_paid' => 1], 'id=?', [$client]);
            foreach ([$client, (int)$u['ref_by']] as $w) { Ledger::add('user', $w, (int)Settings::get('ref_bonus'), 'referral', "ref:$client:$w", null, 'bonus'); Notify::user($w, 'Do\'st uchun sovg\'a', som((int)Settings::get('ref_bonus')) . ' bonus'); }
        }
        Notify::user($client, 'Safar yakunlandi', som($due) . '. Baho bering', $id);
    }

    public static function cancel(int $id, string $by, ?int $who, string $reason = ''): array {
        return Db::tx(function () use ($id, $by, $who, $reason) {
            $r = self::lock($id);
            if ($by === 'client' && (int)$r['client_id'] !== $who) fail('not_found', 404);
            if ($by === 'driver') {
                if ((int)$r['driver_id'] !== $who) fail('not_found', 404);
                if (!in_array($r['status'], ['scheduled', 'accepted', 'arrived'], true)) fail('bad_step', 409);
                // Haydovchi voz kechsa buyurtma o'lmaydi: qayta qidiriladi, bu haydovchiga qaytmaydi
                Db::update('rides', ['driver_id' => null, 'status' => $r['status'] === 'scheduled' ? 'scheduled' : 'searching', 'search_at' => now(), 'accepted_at' => null, 'arrived_at' => null, 'promise_at' => null], 'id=?', [$id]);
                Db::run("INSERT INTO offers (ride_id,driver_id,status,km,expires_at) VALUES (?,?,'declined',0,?) ON DUPLICATE KEY UPDATE status='declined'", [$id, $who, now()]);
                self::event($id, 'driver_left', $who, $reason); Work::points((int)$who, 'cancel', $id, null, mb_substr($reason, 0, 160)); Notify::user((int)$r['client_id'], 'Boshqa mashina qidiryapmiz', 'Haydovchi kela olmadi', $id); self::changed($id);
                return ['id' => $id, 'status' => 'searching'];
            }
            if (!in_array($r['status'], $by === 'staff' ? ['scheduled', 'searching', 'accepted', 'arrived', 'started', 'no_car'] : ['scheduled', 'searching', 'accepted', 'arrived'], true)) fail('bad_step', 409);
            if ($r['held']) Ledger::add('user', (int)$r['client_id'], (int)$r['held'], 'unhold', "unhold:$id", $id);
            if ($r['bonus_used']) Ledger::add('user', (int)$r['client_id'], (int)$r['bonus_used'], 'bonus_back', "bback:$id", $id, 'bonus');
            $fee = 0;
            if ($by === 'client' && ($r['status'] === 'arrived' || ($r['status'] === 'accepted' && strtotime($r['accepted_at'] . ' UTC') + 60 * Settings::num('free_cancel_min') < time()))) {
                $fee = (int)Db::val('SELECT cancel_fee FROM tariffs WHERE id=?', [$r['tariff_id']]);
                if ($r['pay'] === 'company') Ledger::add('company', (int)$r['company_id'], -$fee, 'cancel_fee', "cfee:$id", $id); else Ledger::add('user', (int)$r['client_id'], -$fee, 'cancel_fee', "cfee:$id", $id);
                $fl = Db::val("SELECT d.fleet_id FROM drivers d JOIN fleets f ON f.id=d.fleet_id AND f.status='active' WHERE d.user_id=?", [$r['driver_id']]);
                Ledger::add($fl ? 'fleet' : 'user', (int)($fl ?: $r['driver_id']), $fee, 'cancel_fee', "cfeed:$id", $id);
            }
            Db::update('rides', ['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_by' => $by, 'cancel_reason' => mb_substr($reason, 0, 200) ?: null, 'held' => 0], 'id=?', [$id]);
            Db::run("UPDATE offers SET status='expired' WHERE ride_id=? AND status='sent'", [$id]);
            self::event($id, 'cancelled', $who, $reason); if ($r['driver_id']) Notify::user((int)$r['driver_id'], "Buyurtma №$id bekor qilindi", '', $id); if ($by !== 'client') Notify::user((int)$r['client_id'], "Buyurtma №$id bekor qilindi", $reason, $id);
            self::changed($id);
            return ['id' => $id, 'status' => 'cancelled', 'fee' => $fee];
        });
    }

    public static function raise(int $id, int $client, int $sum): array {
        Settings::need('raise');
        return Db::tx(function () use ($id, $client, $sum) {
            $r = self::lock($id); if ((int)$r['client_id'] !== $client) fail('not_found', 404); if ($r['status'] !== 'searching') fail('bad_step', 409);
            if ($r['pay'] === 'wallet') Ledger::add('user', $client, -$sum, 'hold', "raise:$id:" . token(8), $id, 'money', '', 0);
            Db::run('UPDATE rides SET raised=raised+?, held=held+?, search_at=? WHERE id=?', [$sum, $r['pay'] === 'wallet' ? $sum : 0, now(), $id]);
            // Rad etganlar yangi narxni qayta ko'radi
            Db::run("DELETE FROM offers WHERE ride_id=? AND status IN ('declined','expired')", [$id]);
            self::event($id, 'raised', $client, (string)$sum); self::changed($id);
            return self::view(Db::one('SELECT * FROM rides WHERE id=?', [$id]), 'client');
        });
    }

    public static function rate(int $id, int $from, int $stars, array $reasons, string $text): void {
        Db::tx(function () use ($id, $from, $stars, $reasons, $text) {
            $r = self::lock($id); $to = (int)$r['client_id'] === $from ? $r['driver_id'] : ((int)$r['driver_id'] === $from ? $r['client_id'] : fail('not_found', 404));
            if ($r['status'] !== 'done') fail('bad_step', 409); if (Db::val('SELECT 1 FROM ratings WHERE ride_id=? AND from_id=?', [$id, $from])) fail('already', 409);
            // Adolatli baho: past bahoga faqat haydovchiga bog'liq bo'lmagan sabablar ko'rsatilsa, reyting o'zgarmaydi
            $reasons = array_values(array_intersect($reasons, ['late', 'dirty', 'rude', 'driving', 'route', 'traffic', 'price', 'app', 'weather']));
            $counted = !($stars <= 3 && $reasons && !array_diff($reasons, ['traffic', 'price', 'app', 'weather']));
            Db::insert('ratings', ['ride_id' => $id, 'from_id' => $from, 'to_id' => $to, 'stars' => $stars, 'reasons' => json_encode($reasons), 'text' => $text ?: null, 'counted' => $counted]);
            if ($counted) Db::run('UPDATE users SET rating_sum=rating_sum+?, rating_cnt=rating_cnt+1 WHERE id=?', [$stars, $to]);
        });
    }
    public static function tip(int $id, int $client, int $sum): void {
        $r = Db::one("SELECT * FROM rides WHERE id=? AND client_id=? AND status='done'", [$id, $client]) ?? fail('not_found', 404);
        Db::tx(function () use ($r, $id, $client, $sum) {
            if (!Ledger::add('user', $client, -$sum, 'tip', "tip:$id", $id, 'money', '', 0)) fail('already', 409);
            Ledger::add('user', (int)$r['driver_id'], $sum, 'tip', "tipd:$id", $id); Db::update('rides', ['tip' => $sum], 'id=?', [$id]); Notify::user((int)$r['driver_id'], 'Choychaqa: ' . som($sum), '', $id);
        });
    }

    /** @param string $for client | driver | staff | share — kim ko'ryapti, shunga qarab maydonlar yashiriladi */
    public static function view(array $r, string $for): array {
        $c = Db::one('SELECT name,phone,rating_sum,rating_cnt FROM users WHERE id=?', [$r['client_id']]); $live = in_array($r['status'], ['accepted', 'arrived', 'started'], true) || ($r['status'] === 'scheduled' && $r['driver_id']);
        $cl = Db::one('SELECT * FROM classes WHERE id=?', [$r['class_id']]);
        $v = ['id' => $r['id'], 'service' => $r['service'], 'status' => $r['status'], 'class' => ['id' => $cl['id'], 'code' => $cl['code'], 'uz' => $cl['name_uz'], 'ru' => $cl['name_ru'], 'en' => $cl['name_en']],
            'from' => ['title' => $r['from_title'], 'lat' => $r['from_lat'], 'lng' => $r['from_lng']], 'to' => $r['to_title'] !== null ? ['title' => $r['to_title'], 'lat' => $r['to_lat'], 'lng' => $r['to_lng']] : null, 'stops' => json_decode($r['stops'] ?? '[]', true),
            'at' => $r['at'], 'km' => (float)$r['km'], 'minutes' => $r['minutes'], 'promise_at' => $r['promise_at'], 'created_at' => $r['created_at'], 'accepted_at' => $r['accepted_at'], 'arrived_at' => $r['arrived_at'], 'started_at' => $r['started_at'], 'done_at' => $r['done_at']];
        if ($r['driver_id']) {
            $d = Db::one('SELECT d.*,u.name,u.phone,u.rating_sum,u.rating_cnt FROM drivers d JOIN users u ON u.id=d.user_id WHERE d.user_id=?', [$r['driver_id']]);
            $v['driver'] = ['id' => $d['user_id'], 'name' => $d['name'], 'car' => $d['car'], 'color' => $d['color'], 'plate' => $d['plate'], 'transport' => $d['transport'], 'rating' => Auth::rating($d)] + ($live ? ['lat' => $d['lat'], 'lng' => $d['lng'], 'heading' => $d['heading']] : []) + (($live && $for !== 'share') || $for === 'staff' ? ['phone' => $d['phone']] : []);
        }
        if ($for === 'share') return $v;
        $full = in_array($r['status'], ['done'], true) ? $r['price'] : $r['price'] + $r['raised'] + $r['wait_fee'];
        $v += ['price' => $full, 'total' => $full - $r['discount'] - $r['bonus_used'], 'discount' => $r['discount'], 'bonus_used' => $r['bonus_used'], 'raised' => $r['raised'], 'wait_fee' => $r['wait_fee'], 'surge' => (float)$r['surge'], 'lines' => json_decode($r['lines_json'] ?? '[]', true), 'pay' => $r['pay'], 'change_from' => $r['change_from'], 'tip' => $r['tip'],
            'options' => json_decode($r['options'] ?? '[]', true), 'comment' => $r['comment'], 'parcel_size' => $r['parcel_size'], 'leave_door' => (bool)$r['leave_door'], 'has_photo' => (bool)$r['photo'], 'cancel_by' => $r['cancel_by'], 'cancel_reason' => $r['cancel_reason'], 'source' => $r['source']];
        if ($for === 'client' || $for === 'staff') $v += ['pin' => $r['pin'], 'receiver_code' => $r['receiver_code'], 'share_url' => env('APP_URL') . '/t/' . $r['share_token'], 'rated' => (bool)Db::val('SELECT 1 FROM ratings WHERE ride_id=? AND from_id=?', [$r['id'], $r['client_id']])];
        if ($for === 'driver' || $for === 'staff') $v += ['need_pin' => (bool)$r['pin'], 'need_code' => (bool)$r['receiver_code'], 'client' => ['name' => $r['rider_name'] ?: $c['name'], 'rating' => Auth::rating($c)] + ($live || $for === 'staff' ? ['phone' => $r['rider_phone'] ?: $c['phone']] : []), 'receiver' => $live || $for === 'staff' ? ['name' => $r['receiver_name'], 'phone' => $r['receiver_phone']] : null, 'commission' => $r['commission'],
            'net' => $full - ($r['status'] === 'done' ? $r['commission'] : (int)round($full * (float)Db::val('SELECT commission_pct FROM tariffs WHERE id=?', [$r['tariff_id']]) / 100))];
        return $v;
    }
}
