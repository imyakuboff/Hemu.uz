<?php

namespace App\Hemu;

// Kichik yordamchilar: seriya raqami tekshiruvi (trust), qidiruv jurnali (discover), IndexNow
class Misc
{
    public static function normSerial($s): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(Util::jsString($s ?? '')));
    }

    public static function serialCheck(array $l): array
    {
        $s = self::normSerial($l['serial_number'] ?? null);
        if ($s === '') return ['checked' => false];
        $dup = (int) Db::val("SELECT COUNT(*) FROM listings WHERE id != ? AND status IN ('active', 'moderation') AND UPPER(REPLACE(REPLACE(serial_number, '-', ''), ' ', '')) = ?", $l['id'], $s);
        $black = Db::get('SELECT note FROM serial_blacklist WHERE serial = ?', $s);
        return ['checked' => true, 'serial_masked' => substr($s, 0, 3) . '***' . substr($s, -3), 'duplicates' => $dup, 'wanted' => (bool) $black, 'ok' => !$dup && !$black];
    }

    public static function logSearch($q, int $results): void
    {
        $n = I18n::normalizeSearch($q);
        if (mb_strlen($n) < 2 || mb_strlen($n) > 80) return;
        $ex = Db::get('SELECT n FROM search_log WHERE q = ?', $n);
        if ($ex) Db::run('UPDATE search_log SET n = n + 1, results = ?, last_at = ? WHERE q = ?', $results, Util::now(), $n);
        else Db::insertOrIgnore('search_log', ['q' => $n, 'display' => mb_substr(trim(Util::jsString($q)), 0, 80), 'n' => 1, 'results' => $results, 'last_at' => Util::now()]);
    }

    public static function indexNowKey(): string
    {
        return substr(hash('sha256', 'indexnow:' . Cfg::get('secret')), 0, 32);
    }

    // Yangi e'lon haqida Yandex/Bing'ga (javobdan keyin)
    public static function indexNowListing(int $id): void
    {
        $site = Cfg::get('siteUrl');
        if (Cfg::get('isTest') || !str_starts_with($site, 'https://') || preg_match('/localhost|127\.0\.0\.1/', $site)) return;
        $urls = ["$site/listing/$id", "$site/listing/$id?lang=uz", "$site/listing/$id?lang=ru"];
        app()->terminating(function () use ($urls, $site) {
            $body = ['host' => parse_url($site, PHP_URL_HOST), 'key' => self::indexNowKey(), 'keyLocation' => "$site/" . self::indexNowKey() . '.txt', 'urlList' => $urls];
            foreach (['https://yandex.com/indexnow', 'https://api.indexnow.org/indexnow'] as $ep) {
                try { \Illuminate\Support\Facades\Http::timeout(15)->post($ep, $body); } catch (\Throwable $e) {}
            }
        });
    }
}
