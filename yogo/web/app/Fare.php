<?php
declare(strict_types=1);
/** Narx FAQAT shu yerda hisoblanadi */
final class Fare {
    public static function round(float $n): int { return (int)(ceil($n / 500 - 1e-9) * 500); }
    public static function tariff(int $class, array $zones): array {
        foreach ($zones as $z) if ($z['kind'] === 'special' && ($t = Db::one('SELECT * FROM tariffs WHERE class_id=? AND zone_id=?', [$class, $z['id']]))) return $t;
        return Db::one('SELECT * FROM tariffs WHERE class_id=? AND zone_id IS NULL', [$class]) ?? fail('no_tariff');
    }
    /** Talab hisoblanadigan doira, km */
    private const REACH = 5.0;
    private static function gap(float $a, float $b, float $c, float $d): float { return hypot(($a - $c) * 111.2, ($b - $d) * 111.2 * cos(deg2rad($a))); }
    /** To'rtburchakdagi javobsiz buyurtmalar va bo'sh haydovchilar joyi */
    private static function demand(float $lat, float $lng, float $km): array {
        $x = $km / 111.2; $y = $x / cos(deg2rad($lat)); $b = [$lat - $x, $lat + $x, $lng - $y, $lng + $y];
        return [Db::all("SELECT from_lat a,from_lng b FROM rides WHERE status='searching' AND service<>'cargo' AND from_lat BETWEEN ? AND ? AND from_lng BETWEEN ? AND ? LIMIT 2000", $b),
            Db::all("SELECT lat a,lng b FROM drivers d WHERE online=1 AND status='approved' AND pos_at>? AND lat BETWEEN ? AND ? AND lng BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM classes k WHERE k.id=d.class_id AND k.kind='cargo') AND NOT EXISTS (SELECT 1 FROM rides r WHERE r.driver_id=d.user_id AND r.status IN ('accepted','arrived','started')) LIMIT 2000", [now(-90), ...$b])];
    }
    private static function rate(float $lat, float $lng, array $need, array $free): float {
        $n = fn(array $l) => count(array_filter($l, fn($p) => self::gap($lat, $lng, (float)$p['a'], (float)$p['b']) <= self::REACH)); $k = $n($need);
        return $k < 3 ? 1.0 : round(min(max(1.0, Settings::num('surge_max')), 1 + max(0, $k - $n($free)) * .1), 1);
    }
    public static function surge(array $from): float {
        if (!Settings::on('surge')) return 1.0;
        return self::rate((float)$from['lat'], (float)$from['lng'], ...self::demand((float)$from['lat'], (float)$from['lng'], self::REACH));
    }
    /**
     * Haydovchi xaritasidagi talab zonalari: narx oshgan oltiburchaklar, mijoz narxi bilan bitta formulada.
     * cells: [lat, lng, koeffitsiyent, zona raqami]; zones: belgi turadigan joy va o'rtacha qo'shimcha haq.
     */
    public static function heat(float $lat, float $lng): array {
        $r = .75; $dy = $r / 111.2; $k = cos(deg2rad(round($lat))); $dx = $r * sqrt(3) / 2 / 111.2 / $k; $out = ['dy' => $dy, 'dx' => $dx, 'cells' => [], 'zones' => []];
        if (!Settings::on('surge')) return $out;
        [$need, $free] = self::demand($lat, $lng, 22.0); if (count($need) < 3) return $out;
        $la = array_column($need, 'a'); $lo = array_column($need, 'b'); $pad = self::REACH / 111.2; $c = [];
        for ($i = (int)floor((min($la) - $pad) / $dy / 1.5), $n = (int)ceil((max($la) + $pad) / $dy / 1.5); $i <= $n; $i++)
            for ($j = (int)floor((min($lo) - $pad / $k) / $dx / 2), $m = (int)ceil((max($lo) + $pad / $k) / $dx / 2); $j <= $m; $j++) {
                $y = $i * $dy * 1.5; $x = ($j * 2 + ($i & 1)) * $dx; $s = self::rate($y, $x, $need, $free); if ($s > 1) $c["$i:$j"] = [round($y, 5), round($x, 5), $s, -1];
            }
        $avg = (float)Db::val("SELECT AVG(price) FROM (SELECT price FROM rides WHERE status='done' AND service='taxi' ORDER BY id DESC LIMIT 500) q");
        // Yonma-yon va bir xil koeffitsiyentli oltiburchaklar bitta zona
        foreach (array_keys($c) as $key) {
            if ($c[$key][3] !== -1) continue; $z = count($out['zones']); $todo = [$key]; $c[$key][3] = $z; $in = [];
            while ($todo) { $t = array_pop($todo); $in[$t] = $c[$t]; [$i, $j] = array_map('intval', explode(':', $t)); $o = $i & 1;
                foreach ([[$i, $j - 1], [$i, $j + 1], [$i - 1, $j - 1 + $o], [$i - 1, $j + $o], [$i + 1, $j - 1 + $o], [$i + 1, $j + $o]] as $p) { $p = implode(':', $p); if (isset($c[$p]) && $c[$p][3] === -1 && $c[$p][2] === $c[$t][2]) { $c[$p][3] = $z; $todo[] = $p; } } }
            if (count($in) < 3) { foreach ($in as $p => $_) $c[$p][3] = -2; continue; } // mayda bo'lakka belgi qo'yilmaydi
            $y = array_sum(array_column($in, 0)) / count($in); $x = array_sum(array_column($in, 1)) / count($in); usort($in, fn($p, $q) => self::gap($y, $x, $p[0], $p[1]) <=> self::gap($y, $x, $q[0], $q[1]));
            $out['zones'][] = ['lat' => $in[0][0], 'lng' => $in[0][1], 'x' => $in[0][2], 'n' => count($in), 'plus' => (int)(round($avg * ($in[0][2] - 1) / 100) * 100)];
        }
        $out['cells'] = array_values($c); return $out;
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
        if (!in_array($service, ['taxi', 'delivery', 'rental', 'intercity', 'cargo'], true)) fail('bad_field', 422, ['field' => 'service']);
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
            if (($c['kind'] === 'cargo') !== ($service === 'cargo')) continue;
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
