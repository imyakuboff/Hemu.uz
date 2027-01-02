<?php
declare(strict_types=1);
final class Geo {
    public static function km(float $a, float $b, float $c, float $d): float {
        $r = M_PI / 180; $x = sin(($c - $a) * $r / 2) ** 2 + cos($a * $r) * cos($c * $r) * sin(($d - $b) * $r / 2) ** 2;
        return 12742 * asin(min(1, sqrt($x)));
    }
    /** Eng yaqin faol shahar (filial) */
    public static function city(float $la, float $ln): ?int { static $c; $c ??= Db::all('SELECT id,lat,lng FROM cities WHERE active=1'); $b = null; $m = INF; foreach ($c as $x) if (($k = self::km($la, $ln, (float)$x['lat'], (float)$x['lng'])) < $m) { $m = $k; $b = (int)$x['id']; } return $b; }
    /** So'rovdagi nuqta: {title, lat, lng} yoki matn (kompaniya API si) */
    public static function point(mixed $p, string $field): array {
        if (is_string($p) && $p !== '') return self::search($p)[0] ?? fail('addr_unknown', 422, ['field' => $field]);
        if (!is_array($p) || !is_numeric($p['lat'] ?? null) || !is_numeric($p['lng'] ?? null) || abs((float)$p['lat']) > 90 || abs((float)$p['lng']) > 180) fail('need_field', 422, ['field' => $field]);
        return ['title' => mb_substr(trim((string)($p['title'] ?? '')), 0, 200) ?: sprintf('%.5f, %.5f', $p['lat'], $p['lng']), 'lat' => (float)$p['lat'], 'lng' => (float)$p['lng']];
    }
    /** Marshrut: OSRM (router_url) bo'lsa — haqiqiy yo'l, bo'lmasa to'g'ri chiziq + tuzatish */
    public static function route(array $pts): array {
        if ($u = Settings::get('router_url')) {
            $r = self::ask(rtrim($u, '/') . '/route/v1/driving/' . implode(';', array_map(fn($p) => round($p['lng'], 5) . ',' . round($p['lat'], 5), $pts)) . '?overview=full&geometries=geojson');
            if (isset($r['routes'][0])) return ['km' => round($r['routes'][0]['distance'] / 1000, 2), 'min' => max(1, (int)ceil($r['routes'][0]['duration'] / 60)), 'line' => array_map(fn($c) => [$c[1], $c[0]], $r['routes'][0]['geometry']['coordinates']), 'exact' => true];
        }
        $km = 0; for ($i = 1; $i < count($pts); $i++) $km += self::km($pts[$i - 1]['lat'], $pts[$i - 1]['lng'], $pts[$i]['lat'], $pts[$i]['lng']);
        $km = round($km * ($km > 40 ? 1.2 : 1.35), 2);
        return ['km' => $km, 'min' => max(1, (int)ceil($km / ($km > 40 ? 70 : 26) * 60)), 'line' => array_map(fn($p) => [$p['lat'], $p['lng']], $pts), 'exact' => false];
    }
    /** O'zbekcha apostrof va kirill/lotin farqlarini yo'qotadi */
    public static function norm(string $s): string { return trim(preg_replace('/\s+/u', ' ', str_replace(["'", '‘', '’', 'ʻ', 'ʼ', '`', 'ё'], ['', '', '', '', '', '', 'е'], mb_strtolower($s)))); }
    public static function search(string $q, ?float $lat = null, ?float $lng = null): array {
        $n = self::norm($q); if (mb_strlen($n) < 2) return [];
        $out = [];
        foreach (Db::all('SELECT title,aliases,lat,lng FROM landmarks') as $l) {
            $hay = self::norm($l['title']) . '|' . self::norm($l['aliases']); $s = 0;
            if (in_array($n, explode('|', $hay), true)) $s = 100; elseif (str_contains($hay, $n)) $s = 60;
            else foreach (explode('|', $hay) as $a) { similar_text($a, $n, $p); if ($p > 78) $s = max($s, $p / 2); }
            if ($s) $out[] = ['title' => $l['title'], 'lat' => $l['lat'], 'lng' => $l['lng'], 's' => $s];
        }
        usort($out, fn($a, $b) => $b['s'] <=> $a['s']);
        $out = array_map(fn($x) => ['title' => $x['title'], 'lat' => (float)$x['lat'], 'lng' => (float)$x['lng']], array_slice($out, 0, 6));
        if (count($out) < 6 && ($u = Settings::get('geocoder_url'))) {
            $lat ??= 41.3111; $lng ??= 69.2797;
            if (self::photon($u)) { foreach (self::ask(rtrim($u, '/') . '/api/?' . http_build_query(['q' => $q, 'lat' => round($lat, 2), 'lon' => round($lng, 2), 'limit' => 6, 'bbox' => '55.9,37.1,73.2,45.7']))['features'] ?? [] as $x) $out[] = self::feature($x); }
            else { $r = self::ask(rtrim($u, '/') . '/search?format=jsonv2&limit=6&countrycodes=uz&q=' . rawurlencode($q) . sprintf('&viewbox=%F,%F,%F,%F', $lng - .4, $lat + .3, $lng + .4, $lat - .3)); foreach (is_array($r) && array_is_list($r) ? $r : [] as $x) $out[] = ['title' => mb_substr($x['display_name'], 0, 200), 'lat' => (float)$x['lat'], 'lng' => (float)$x['lon']]; }
        }
        return array_slice($out, 0, 8);
    }
    /** Bo'sh qidiruv: o'zi oxirgi borgan joylar, keyin mashhur joylar */
    public static function popular(?array $u): array {
        $o = $u ? Db::all("SELECT to_title title,to_lat lat,to_lng lng FROM rides WHERE client_id=? AND to_title IS NOT NULL AND status='done' ORDER BY id DESC LIMIT 20", [$u['id']]) : [];
        $r = []; foreach ([...$o, ...Db::all('SELECT title,lat,lng FROM landmarks ORDER BY id LIMIT 8')] as $x) $r[$x['title']] ??= ['title' => $x['title'], 'lat' => (float)$x['lat'], 'lng' => (float)$x['lng']];
        return array_slice(array_values($r), 0, 8);
    }
    public static function reverse(float $lat, float $lng): array {
        if ($u = Settings::get('geocoder_url')) {
            $a = sprintf('%.4F', $lat); $o = sprintf('%.4F', $lng);
            if (self::photon($u)) { $x = self::ask(rtrim($u, '/') . "/reverse?lat=$a&lon=$o")['features'][0] ?? null; if ($x) return ['title' => self::feature($x)['title'], 'lat' => $lat, 'lng' => $lng]; }
            elseif ($t = self::ask(rtrim($u, '/') . "/reverse?format=jsonv2&lat=$a&lon=$o")['display_name'] ?? null) return ['title' => mb_substr($t, 0, 200), 'lat' => $lat, 'lng' => $lng];
        }
        $b = null; foreach (Db::all('SELECT title,lat,lng FROM landmarks') as $l) { $k = self::km($lat, $lng, $l['lat'], $l['lng']); if ($k < 1.2 && (!$b || $k < $b[0])) $b = [$k, $l['title']]; }
        return ['title' => $b ? ($b[0] < .15 ? $b[1] : $b[1] . ' yaqinida') : sprintf('%.5f, %.5f', $lat, $lng), 'lat' => $lat, 'lng' => $lng];
    }
    private static function photon(string $u): bool { return str_contains($u, 'photon'); }
    private static function feature(array $x): array {
        $p = $x['properties'] ?? []; $st = trim(($p['street'] ?? '') . ' ' . ($p['housenumber'] ?? ''));
        return ['title' => mb_substr(implode(', ', array_slice(array_unique(array_filter([$p['name'] ?? '', $st, $p['district'] ?? '', $p['city'] ?? ''])), 0, 3)), 0, 200) ?: 'Xaritadagi joy', 'lat' => (float)$x['geometry']['coordinates'][1], 'lng' => (float)$x['geometry']['coordinates'][0]];
    }
    /** Tashqi xarita xizmati: javob bir kun keshlanadi, xizmat o'chib qolsa 60 soniya so'ralmaydi (sayt sekinlashmasin) */
    private static function ask(string $url): ?array {
        $d = (env('STORAGE_DIR') ?: dirname(__DIR__) . '/storage') . '/geo'; if (!is_dir($d)) @mkdir($d, 0750, true);
        $f = "$d/" . sha1($url) . '.json'; $down = "$d/down-" . sha1((string)parse_url($url, PHP_URL_HOST));
        if (is_file($f) && filemtime($f) > time() - 86400) return json_decode((string)file_get_contents($f), true);
        if (is_file($down) && filemtime($down) > time() - 60) return null;
        $r = Http::fetch($url, null, [], 4);
        if ($r === null || isset($r['raw'])) { @touch($down); return null; }
        @file_put_contents($f, json_encode($r, JSON_UNESCAPED_UNICODE), LOCK_EX); return $r;
    }
    public static function inside(float $lat, float $lng, array $poly): bool {
        $in = false; $n = count($poly);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) if (($poly[$i][0] > $lat) !== ($poly[$j][0] > $lat) && $lng < ($poly[$j][1] - $poly[$i][1]) * ($lat - $poly[$i][0]) / ($poly[$j][0] - $poly[$i][0]) + $poly[$i][1]) $in = !$in;
        return $in;
    }
    private static ?array $z = null;
    public static function zones(float $lat, float $lng): array {
        self::$z ??= Db::all('SELECT * FROM zones WHERE active=1');
        return array_values(array_filter(self::$z, fn($z) => self::inside($lat, $lng, json_decode($z['polygon'], true))));
    }
    public static function forget(): void { self::$z = null; }
}
