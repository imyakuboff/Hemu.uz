<?php

namespace App\Hemu;

// src/lib/feeds.js — diler fidi: sotuvchining Excel/CSV havolasi bo'yicha e'lonlarni har kuni sinxronlash.
// Xavfsiz yuklab olish: ichki tarmoq manzillari taqiqlangan, ulanish tekshirilgan IP'ga mahkamlanadi (DNS rebinding'dan himoya).
class Feeds
{
    const MAX_FILE = 10 * 1024 * 1024;
    const MAX_PHOTO = 8 * 1024 * 1024;
    const MAX_ROWS = 1000;
    const MAX_PHOTOS = 6;
    const ID_COLS = ['external_id', 'id', 'sku', 'artikul', 'code', 'kod', 'код', 'артикул'];
    const PHOTO_COLS = ['photos', 'photo', 'images', 'image', 'rasm', 'rasmlar', 'фото'];
    const SYNC_FIELDS = ['title', 'description', 'price', 'currency', 'price_unit', 'condition', 'brand', 'model', 'year', 'hours', 'power_hp', 'part_number', 'manufacturer', 'stock_qty', 'warranty_months', 'compatibility', 'negotiable', 'leasing', 'with_operator', 'region', 'city', 'address'];
    const IMG = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function privateIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            [$a, $b] = array_map('intval', explode('.', $ip));
            return $a === 10 || $a === 127 || $a === 0 || ($a === 169 && $b === 254) || ($a === 172 && $b >= 16 && $b <= 31)
                || ($a === 192 && $b === 168) || ($a === 100 && $b >= 64 && $b <= 127) || $a >= 224;
        }
        $x = strtolower($ip);
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/', $x, $m)) return self::privateIp($m[1]);
        return $x === '::1' || $x === '::' || str_starts_with($x, 'fc') || str_starts_with($x, 'fd') || str_starts_with($x, 'fe80');
    }

    private static function allowLocal(): bool
    {
        return Cfg::get('isTest') && Cfg::env('FEED_ALLOW_PRIVATE') === '1';
    }

    // URL tekshiruvi; natija: [host, port, scheme, ip]
    public static function assertPublic(string $url): array
    {
        $u = parse_url($url);
        if (!$u || empty($u['host']) || empty($u['scheme'])) throw new \RuntimeException("URL noto'g'ri");
        if (!in_array(strtolower($u['scheme']), ['http', 'https'], true)) throw new \RuntimeException('Faqat http/https havola');
        if (!empty($u['user']) || !empty($u['pass'])) throw new \RuntimeException("Havolada login/parol bo'lmasin");
        $host = trim($u['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) $addrs = [$host];
        else {
            $addrs = [];
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) $addrs[] = $r['ip'] ?? $r['ipv6'] ?? null;
            $addrs = array_values(array_filter($addrs));
            if (!$addrs && ($g = gethostbynamel($host))) $addrs = $g;
        }
        if (!$addrs) throw new \RuntimeException("Ichki tarmoq manziliga ruxsat yo'q");
        if (!self::allowLocal()) foreach ($addrs as $a) if (self::privateIp($a)) throw new \RuntimeException("Ichki tarmoq manziliga ruxsat yo'q");
        $scheme = strtolower($u['scheme']);
        return [$host, (int) ($u['port'] ?? ($scheme === 'https' ? 443 : 80)), $scheme, $addrs[0]];
    }

    // Yo'naltirishlar qo'lda kuzatiladi — har qadam qayta tekshiriladi
    public static function safeFetch(string $url, int $maxBytes, ?string $accept = null): array
    {
        $current = $url;
        for ($hop = 0; $hop < 4; $hop++) {
            [$host, $port, , $ip] = self::assertPublic($current);
            $buf = '';
            $tooBig = false;
            $ch = curl_init($current);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE => ["$host:$port:" . (str_contains($ip, ':') ? "[$ip]" : $ip)],
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER => array_filter(['User-Agent: HEMU.UZ feed bot', $accept ? "Accept: $accept" : null]),
                CURLOPT_HEADER => false,
                CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$buf, &$tooBig, $maxBytes) {
                    $buf .= $chunk;
                    if (strlen($buf) > $maxBytes) { $tooBig = true; return 0; }
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $loc = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($tooBig) throw new \RuntimeException('Fayl juda katta');
            if ($code >= 300 && $code < 400 && $loc) { $current = $loc; continue; }
            if ($code === 0) throw new \RuntimeException($err ?: 'Vaqt tugadi');
            if ($code < 200 || $code >= 300) throw new \RuntimeException("HTTP $code");
            return ['buf' => $buf, 'type' => $type];
        }
        throw new \RuntimeException("Juda ko'p yo'naltirish");
    }

    public static function normalizeUrl($url): string
    {
        $s = trim((string) ($url ?? ''));
        if (preg_match('#docs\.google\.com/spreadsheets/d/([\w-]+)#', $s, $m) && !str_contains($s, 'export?')) {
            $gid = preg_match('/[#&?]gid=(\d+)/', $s, $g) ? $g[1] : null;
            return "https://docs.google.com/spreadsheets/d/{$m[1]}/export?format=xlsx" . ($gid ? "&gid=$gid" : '');
        }
        if (preg_match('#drive\.google\.com/file/d/([\w-]+)#', $s, $m)) return "https://drive.google.com/uc?export=download&id={$m[1]}";
        return $s;
    }

    public static function downloadPhotos(array $list): array
    {
        $out = [];
        foreach (array_slice($list, 0, self::MAX_PHOTOS) as $url) {
            try {
                $r = self::safeFetch($url, self::MAX_PHOTO, 'image/*');
                foreach (self::IMG as $mime => $ext) if (str_starts_with($r['type'], $mime)) { $out[] = ['buf' => $r['buf'], 'type' => $mime, 'name' => "photo.$ext"]; break; }
            } catch (\Throwable) { /* bitta rasm yuklanmasa — qolganlari bilan davom */ }
        }
        return $out;
    }

    private static function pickCol(array $o, array $cols): string
    {
        foreach ($cols as $c) if (($o[$c] ?? '') !== '') return trim((string) $o[$c]);
        return '';
    }

    private static function stableKey(array $b): string
    {
        return 'k:' . substr(sha1(implode('|', array_map(fn ($x) => mb_strtolower((string) ($x ?? '')), [$b['title'] ?? null, $b['part_number'] ?? null, $b['model'] ?? null, $b['year'] ?? null]))), 0, 16);
    }

    private static function same($a, $b): bool
    {
        if (is_array($b)) { $x = json_decode($a ?: '[]', true); return json_encode($x) === json_encode($b); }
        if (is_bool($b)) return (bool) $a === $b;
        if ($a === null) return $b === '' || $b === null;
        if (is_int($a) || is_float($a) || preg_match('/^-?\d+(\.\d+)?$/', (string) $b)) return is_numeric($a) && is_numeric($b) && (float) $a === (float) $b;
        return trim((string) $a) === trim((string) $b);
    }

    public static function syncFeed(int $feedId): ?array
    {
        $feed = Db::get('SELECT * FROM listing_feeds WHERE id = ?', $feedId);
        if (!$feed) return null;
        $stats = ['rows' => 0, 'created' => 0, 'updated' => 0, 'archived' => 0, 'restored' => 0, 'errors' => []];
        $token = null;
        $uid = (int) $feed['user_id'];
        try {
            $r = self::safeFetch(self::normalizeUrl($feed['url']), self::MAX_FILE);
            ['head' => $head, 'data' => $data] = Import::readTable($r['buf']);
            if (!in_array('title', $head, true)) throw new \RuntimeException("Faylda 'title' ustuni yo'q — namunaviy shablondan foydalaning");
            $token = Internal::session($uid);
            $call = fn ($m, $p, $b = null, $f = []) => Internal::call($token, $m, $p, $b, $f);
            $seen = [];
            foreach (array_slice($data, 0, self::MAX_ROWS) as $row) {
                $n = $row['n'];
                $stats['rows']++;
                $raw = [];
                foreach ($head as $j => $h) $raw[$h] = trim((string) ($row['cells'][$j] ?? ''));
                $body = Import::rowToBody($head, $row['cells']);
                $photos = array_values(array_filter(preg_split('/[\s,;|]+/u', self::pickCol($raw, self::PHOTO_COLS)), fn ($u) => preg_match('#^https?://#i', $u)));
                foreach ([...self::ID_COLS, ...self::PHOTO_COLS, 'publish'] as $c) unset($body[$c]);
                $ext = mb_substr(self::pickCol($raw, self::ID_COLS) ?: self::stableKey($body), 0, 80);
                if (isset($seen[$ext])) continue;
                $seen[$ext] = true;
                $have = Db::get('SELECT id, status FROM listings WHERE user_id = ? AND external_id = ?', $uid, $ext);
                try {
                    if ($have) {
                        if (in_array($have['status'], ['deleted', 'sold'], true)) continue;
                        $cur = Db::get('SELECT * FROM listings WHERE id = ?', $have['id']);
                        $patch = array_filter($body, fn ($v, $k) => in_array($k, self::SYNC_FIELDS, true) && !self::same($cur[$k] ?? null, $v), ARRAY_FILTER_USE_BOTH);
                        if ($patch) {
                            $pr = $call('PATCH', "/listings/{$have['id']}", $patch);
                            if (!$pr['ok']) { $stats['errors'][] = ['row' => $n, 'error' => $pr['body']['error']['message'] ?? $pr['status']]; continue; }
                        }
                        if ($have['status'] === 'archived' && Db::val('SELECT feed_archived FROM listings WHERE id = ?', $have['id'])) {
                            $p = $call('POST', "/listings/{$have['id']}/publish", []);
                            if ($p['ok']) { $stats['restored']++; Db::run('UPDATE listings SET feed_archived = 0 WHERE id = ?', $have['id']); }
                        } elseif ($have['status'] === 'active') {
                            Db::run('UPDATE listings SET expires_at = ? WHERE id = ?', Util::now('+30 days'), $have['id']);
                        }
                        $stats['updated']++;
                    } else {
                        $cr = $call('POST', '/listings', $body);
                        if (!$cr['ok']) { $stats['errors'][] = ['row' => $n, 'error' => $cr['body']['error']['message'] ?? $cr['status'], 'details' => $cr['body']['error']['details'] ?? null]; continue; }
                        $id = (int) $cr['body']['id'];
                        Db::run('UPDATE listings SET external_id = ?, feed_id = ? WHERE id = ?', $ext, $feed['id'], $id);
                        $files = self::downloadPhotos($photos);
                        if ($files) $call('POST', "/listings/$id/photos", null, $files);
                        $p = $call('POST', "/listings/$id/publish", []);
                        if (!$p['ok']) $stats['errors'][] = ['row' => $n, 'warning' => $p['body']['error']['message'] ?? null, 'details' => $p['body']['error']['details'] ?? null, 'id' => $id];
                        $stats['created']++;
                    }
                } catch (\Throwable $e) {
                    $stats['errors'][] = ['row' => $n, 'error' => $e->getMessage()];
                }
            }
            foreach (Db::all("SELECT id, external_id FROM listings WHERE user_id = ? AND feed_id = ? AND status IN ('active', 'moderation')", $uid, $feed['id']) as $l) {
                if (isset($seen[$l['external_id']])) continue;
                $ar = $call('POST', "/listings/{$l['id']}/archive", []);
                if ($ar['ok']) { Db::run('UPDATE listings SET feed_archived = 1 WHERE id = ?', $l['id']); $stats['archived']++; }
            }
            $stats['errors'] = array_slice($stats['errors'], 0, 50);
            Db::run("UPDATE listing_feeds SET last_run_at = ?, last_status = 'ok', last_error = NULL, stats = ? WHERE id = ?", Util::now(), json_encode($stats, JSON_UNESCAPED_UNICODE), $feed['id']);
            if ($stats['created'] || $stats['archived'] || $stats['restored']) {
                Notify::notify($uid, 'feed_synced', ['created' => $stats['created'], 'updated' => $stats['updated'], 'archived' => $stats['archived']], '/my/import');
            }
        } catch (\Throwable $e) {
            Db::run("UPDATE listing_feeds SET last_run_at = ?, last_status = 'error', last_error = ?, stats = ? WHERE id = ?", Util::now(), mb_substr($e->getMessage(), 0, 300), json_encode($stats, JSON_UNESCAPED_UNICODE), $feed['id']);
        } finally {
            if ($token) Internal::closeSession($token);
        }
        return Db::get('SELECT * FROM listing_feeds WHERE id = ?', $feed['id']);
    }

    // Kuniga bir marta har bir faol fid (soatlik rejadan chaqiriladi)
    public static function runDue(): void
    {
        foreach (Db::all('SELECT id FROM listing_feeds WHERE active = 1 AND (last_run_at IS NULL OR last_run_at < ?) LIMIT 20', Util::now('-23 hours')) as $f) self::syncFeed((int) $f['id']);
    }
}
