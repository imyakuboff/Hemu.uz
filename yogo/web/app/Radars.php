<?php
declare(strict_types=1);
/** Tezlik radarlari: joylari OpenStreetMap'dan olinadi, admin xaritada qo'shadi yoki tuzatadi */
final class Radars {
    private const HOSTS = ['https://overpass-api.de/api/interpreter', 'https://overpass.private.coffee/api/interpreter'];
    private const QUERY = '[out:json][timeout:20];area["ISO3166-1"="UZ"][admin_level=2]->.a;node["highway"="speed_camera"](area.a);out body;';

    /** Nuqta atrofidagi (taxminan 60 km) radarlar: [[kenglik, uzunlik, tezlik], ...]. Tezlik 0 bo'lsa noma'lum */
    public static function near(float $lat, float $lng): array {
        if (!Settings::on('radar')) return [];
        return array_map(fn($r) => [(float)$r['lat'], (float)$r['lng'], (int)$r['kmh']], Db::all('SELECT lat,lng,kmh FROM radars WHERE active=1 AND lat BETWEEN ? AND ? AND lng BETWEEN ? AND ? ORDER BY id LIMIT 3000', [$lat - .55, $lat + .55, $lng - .75, $lng + .75]));
    }
    /** Haftada bir marta yangilanadi, xato bo'lsa 6 soatdan keyin qayta uriniladi */
    public static function cron(): int {
        if (!Settings::on('radar') || time() < (int)Settings::get('radar_at')) return 0;
        Settings::set('radar_at', (string)(time() + 21600));
        return self::sync()['all'] ?? 0;
    }
    public static function sync(): ?array {
        foreach (self::HOSTS as $h) {
            $r = Http::fetch($h . '?data=' . rawurlencode(self::QUERY), null, [], 25);
            if (is_array($r['elements'] ?? null) && $r['elements'] && !isset($r['remark'])) { $o = self::save($r['elements']); Settings::set('radar_at', (string)(time() + 7 * 86400)); return $o; }
        }
        return null;
    }
    /** Admin tahrirlagan radarga tegilmaydi. Xaritadan olib tashlangani o'chirib qo'yiladi, yozuvi qoladi */
    public static function save(array $nodes): array {
        return Db::tx(function () use ($nodes) {
            $old = array_column(Db::all('SELECT * FROM radars WHERE osm_id IS NOT NULL'), null, 'osm_id'); $seen = []; $new = 0; $off = 0;
            foreach ($nodes as $n) {
                if (($n['type'] ?? '') !== 'node' || !is_numeric($n['id'] ?? null) || !is_numeric($n['lat'] ?? null) || !is_numeric($n['lon'] ?? null)) continue;
                $id = (string)$n['id']; $v = trim((string)($n['tags']['maxspeed'] ?? '')); $k = preg_match('/^\d{2,3}$/', $v) && $v >= 20 && $v <= 130 ? (int)$v : 0;
                $row = ['lat' => round((float)$n['lat'], 6), 'lng' => round((float)$n['lon'], 6), 'kmh' => $k, 'active' => 1]; $seen[$id] = 1;
                if (!isset($old[$id])) { Db::insert('radars', $row + ['osm_id' => $id, 'name' => mb_substr((string)($n['tags']['name'] ?? ''), 0, 80)]); $new++; }
                elseif (!$old[$id]['edited']) Db::update('radars', $row, 'id=?', [$old[$id]['id']]);
            }
            // Javob chala kelgan bo'lsa (yarmidan kam) hech narsa o'chirilmaydi
            if (count($seen) * 2 >= count($old)) foreach ($old as $id => $x) if (!isset($seen[$id]) && !$x['edited'] && $x['active']) { Db::update('radars', ['active' => 0], 'id=?', [$x['id']]); $off++; }
            return ['new' => $new, 'off' => $off, 'all' => count($seen)];
        });
    }
}
