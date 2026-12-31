<?php
declare(strict_types=1);
/** Narx FAQAT shu yerda hisoblanadi */
final class Fare {
    public static function round(float $n): int { return (int)(ceil($n / 500 - 1e-9) * 500); }
    public static function tariff(int $class, array $zones): array {
        foreach ($zones as $z) if ($z['kind'] === 'special' && ($t = Db::one('SELECT * FROM tariffs WHERE class_id=? AND zone_id=?', [$class, $z['id']]))) return $t;
        return Db::one('SELECT * FROM tariffs WHERE class_id=? AND zone_id IS NULL', [$class]) ?? fail('no_tariff');
    }
    public static function surge(array $from): float {
        if (!Settings::on('surge')) return 1.0;
        $near = 'lat BETWEEN ? AND ? AND lng BETWEEN ? AND ?'; $b = [$from['lat'] - .045, $from['lat'] + .045, $from['lng'] - .06, $from['lng'] + .06];
        $need = (int)Db::val("SELECT COUNT(*) FROM rides WHERE status='searching' AND from_lat BETWEEN ? AND ? AND from_lng BETWEEN ? AND ?", $b);
        $free = (int)Db::val("SELECT COUNT(*) FROM drivers d WHERE online=1 AND status='approved' AND pos_at>? AND $near AND NOT EXISTS (SELECT 1 FROM rides r WHERE r.driver_id=d.user_id AND r.status IN ('accepted','arrived','started'))", [now(-90), ...$b]);
        if ($need < 3) return 1.0;
        return round(min(max(1.0, Settings::num('surge_max')), 1 + max(0, $need - $free) * .1), 1);
    }
    /** @return array{price:int, lines:array, surge:float} */
    public static function calc(array $t, float $km, int $min, float $surge = 1.0, array $options = [], int $stops = 0, ?int $at = null, ?int $fixed = null): array {
        $lines = [];
        if ($fixed !== null) { $sum = $fixed; $lines[] = ['fixed', $fixed]; $surge = 1.0; }
        else {
            $lines[] = ['base', (int)$t['base']]; $lines[] = ['km', (int)round($km * $t['per_km'])]; $lines[] = ['min', (int)round($min * $t['per_min'])];
            if ($stops) $lines[] = ['stops', $stops * 3 * $t['wait_min']];
            $sum = array_sum(array_column($lines, 1));
            if ($sum < $t['min_price']) { $lines[] = ['min_price', $t['min_price'] - $sum]; $sum = (int)$t['min_price']; }
            $h = (int)gmdate('G', ($at ?? time()) + 3600 * (int)Settings::get('tz_offset'));
            if (($h >= 23 || $h < 6) && $t['night_pct'] > 0) { $x = (int)round($sum * $t['night_pct'] / 100); $lines[] = ['night', $x]; $sum += $x; }
            if ($surge > 1) { $x = (int)round($sum * ($surge - 1)); $lines[] = ['surge', $x]; $sum += $x; }
        }
        foreach ($options as $o) { $lines[] = ['opt:' . $o['code'], (int)$o['price']]; $sum += (int)$o['price']; }
        $p = self::round($sum); if ($p !== (int)$sum) $lines[] = ['round', $p - (int)$sum];
        return ['price' => $p, 'lines' => $lines, 'surge' => $surge];
    }
    public static function options(array $codes): array {
        $codes = array_values(array_unique(array_filter($codes, 'is_string'))); if (!$codes) return [];
        return Db::all('SELECT code,price FROM options WHERE active=1 AND code IN (' . rtrim(str_repeat('?,', count($codes)), ',') . ')', $codes);
    }
    /** Barcha mos klasslar narxi. $in: from,to,stops,options,service,at,rental_id,parcel_size */
    public static function quote(array $in, ?int $user): array {
        $service = $in['service'] ?? 'taxi';
        if (!in_array($service, ['taxi', 'delivery', 'rental', 'intercity'], true)) fail('bad_field', 422, ['field' => 'service']);
        if ($service !== 'taxi') Settings::need($service);
        $from = Geo::point($in['from'] ?? null, 'from');
        $to = $service === 'rental' ? null : Geo::point($in['to'] ?? null, 'to');
        $stops = array_map(fn($s) => Geo::point($s, 'stops'), array_slice(is_array($in['stops'] ?? null) ? $in['stops'] : [], 0, 4));
        $at = null;
        if (!empty($in['at'])) { $at = strtotime((string)$in['at']); if (!$at || $at < time() - 300 || $at > time() + 86400 * 60) fail('bad_time'); if ($at < time() + 900) $at = null; else Settings::need('scheduled'); }
        $zf = Geo::zones($from['lat'], $from['lng']); $zt = $to ? Geo::zones($to['lat'], $to['lng']) : [];
        if (!array_filter($zf, fn($z) => $z['kind'] === 'work')) fail('out_of_zone');
        if (array_filter([...$zf, ...$zt], fn($z) => $z['kind'] === 'closed')) fail('closed_zone');
        $opts = self::options(is_array($in['options'] ?? null) ? $in['options'] : []);
        $r = $to ? Geo::route([$from, ...$stops, $to]) : ['km' => 0, 'min' => 0, 'line' => [], 'exact' => true];
        if ($to && $r['km'] < .05) fail('same_place');
        $surge = $at || $service !== 'taxi' ? 1.0 : self::surge($from);
        $size = $in['parcel_size'] ?? 'small'; $list = [];
        foreach (Db::all('SELECT * FROM classes WHERE active=1 ORDER BY sort') as $c) {
            if ($c['kind'] === 'courier') {
                if ($service !== 'delivery' || !Settings::on('couriers')) continue;
                if ($r['km'] > (int)Db::val('SELECT MAX(max_km) FROM transports WHERE active=1' . ($size === 'big' ? ' AND big=1' : ''))) continue;
            }
            $fixed = null; $rental = null;
            if ($service === 'rental') { $rental = Db::one('SELECT * FROM rentals WHERE id=? AND active=1', [(int)($in['rental_id'] ?? 0)]) ?? fail('need_field', 422, ['field' => 'rental_id']); if ($rental['class_id'] != $c['id']) continue; $fixed = (int)$rental['price']; $r['km'] = $rental['km']; $r['min'] = $rental['hours'] * 60; }
            if ($service === 'intercity') {
                $fixed = Db::val('SELECT i.price FROM intercity i JOIN cities a ON a.id=i.from_city JOIN cities b ON b.id=i.to_city WHERE i.active=1 AND i.class_id=? AND ((ABS(a.lat-?)<.3 AND ABS(a.lng-?)<.4 AND ABS(b.lat-?)<.3 AND ABS(b.lng-?)<.4) OR (ABS(b.lat-?)<.3 AND ABS(b.lng-?)<.4 AND ABS(a.lat-?)<.3 AND ABS(a.lng-?)<.4)) LIMIT 1',
                    [$c['id'], $from['lat'], $from['lng'], $to['lat'], $to['lng'], $from['lat'], $from['lng'], $to['lat'], $to['lng']]);
                if ($fixed === null) continue; $fixed = (int)$fixed;
            }
            if ($service === 'taxi') foreach ($zf as $a) foreach ($zt as $b) if (($p = Db::val('SELECT price FROM fixed_prices WHERE class_id=? AND ((from_zone=? AND to_zone=?) OR (from_zone=? AND to_zone=?))', [$c['id'], $a['id'], $b['id'], $b['id'], $a['id']])) !== null) $fixed = (int)$p;
            $t = Db::one('SELECT id FROM tariffs WHERE class_id=? LIMIT 1', [$c['id']]) ? self::tariff((int)$c['id'], $zf) : null; if (!$t) continue;
            $x = self::calc($t, (float)$r['km'], (int)$r['min'], $surge, $opts, count($stops), $at, $fixed);
            $row = ['class_id' => $c['id'], 'code' => $c['code'], 'kind' => $c['kind'], 'name' => ['uz' => $c['name_uz'], 'ru' => $c['name_ru'], 'en' => $c['name_en']], 'seats' => $c['seats'], 'bags' => $c['bags'], 'tariff_id' => $t['id']] + $x;
            $row['discount'] = 0; $row['pass_id'] = null; $row['promo_id'] = null;
            if ($user) {
                if ($service === 'taxi' && Settings::on('pass')) foreach (Db::all('SELECT * FROM passes WHERE user_id=? AND class_id=? AND until_at>?', [$user, $c['id'], now()]) as $p) {
                    $same = fn($a, $b, $q, $w) => Geo::km($a['lat'], $a['lng'], $p[$q], $p[$w]) < .4 ;
                    if (!$stops && (($same($from, 0, 'from_lat', 'from_lng') && $same($to, 0, 'to_lat', 'to_lng')) || ($same($from, 0, 'to_lat', 'to_lng') && $same($to, 0, 'from_lat', 'from_lng'))) && $p['price'] < $x['price']) { $row['discount'] = $x['price'] - $p['price']; $row['pass_id'] = $p['id']; }
                }
                if (!$row['discount'] && ($d = Promo::best($user, (int)$c['id'], $x['price'], (string)($in['promo'] ?? '')))) { $row['discount'] = $d['sum']; $row['promo_id'] = $d['id']; }
            }
            $row['total'] = $x['price'] - $row['discount'];
            $list[] = $row;
        }
        if (!$list) fail('no_class');
        $q = ['service' => $service, 'from' => $from, 'to' => $to, 'stops' => $stops, 'options' => array_column($opts, 'code'), 'at' => $at ? gmdate('Y-m-d H:i:s', $at) : null, 'km' => $r['km'], 'min' => $r['min'], 'surge' => $surge, 'zone_id' => $zf[0]['id'] ?? null, 'rental_id' => $service === 'rental' ? (int)$in['rental_id'] : null, 'parcel_size' => $service === 'delivery' ? (in_array($size, ['small', 'medium', 'big'], true) ? $size : 'small') : null, 'classes' => $list];
        $id = token(24);
        Db::insert('quotes', ['id' => $id, 'user_id' => $user, 'data' => json_encode($q, JSON_UNESCAPED_UNICODE), 'expires_at' => now(900)]);
        return ['quote_id' => $id, 'line' => $r['line'], 'exact' => $r['exact']] + $q;
    }
}
