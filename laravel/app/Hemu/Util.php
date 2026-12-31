<?php

namespace App\Hemu;

class Util
{
    // JS String(v) kabi: 5.0 -> "5", true -> "true"
    public static function jsString($v): string
    {
        if (is_bool($v)) return $v ? 'true' : 'false';
        if (is_float($v)) {
            if (floor($v) == $v && abs($v) < 1e15) return (string) (int) $v;
            return rtrim(rtrim(sprintf('%.15g', $v), '0'), '.') ?: '0';
        }
        if (is_array($v)) return implode(',', array_map([self::class, 'jsString'], $v));
        return (string) $v;
    }

    // SQLite datetime('now', ...) formati: 'YYYY-MM-DD HH:MM:SS' (UTC)
    public static function now(string $modify = ''): string
    {
        $d = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($modify !== '') $d = $d->modify($modify);
        return $d->format('Y-m-d H:i:s');
    }

    // datetime(MAX(COALESCE(base, ''), datetime('now')), modify) — amaldagi muddat ustiga qo'shish
    public static function extend(?string $base, string $modify, bool $fromNowIfPast = true): string
    {
        $now = self::now();
        $b = $base && (!$fromNowIfPast || $base > $now) ? $base : $now;
        $b = str_replace('T', ' ', substr($b, 0, 19));
        return (new \DateTimeImmutable($b, new \DateTimeZone('UTC')))->modify($modify)->format('Y-m-d H:i:s');
    }

    // SQLite date('now', ...) — 'YYYY-MM-DD'
    public static function today(string $modify = ''): string
    {
        return substr(self::now($modify), 0, 10);
    }

    // JS new Date().toISOString() — '2026-12-31T10:00:00.000Z'
    public static function iso(?int $ms = null): string
    {
        $ms ??= self::ms();
        $sec = intdiv($ms, 1000);
        return gmdate('Y-m-d\TH:i:s', $sec) . sprintf('.%03dZ', $ms % 1000);
    }

    public static function ms(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    // JS Date.parse — ms yoki null
    public static function parseMs(?string $s): ?int
    {
        if (!$s) return null;
        $t = strtotime($s . (preg_match('/(Z|[+-]\d\d:?\d\d)$/', $s) ? '' : (str_contains($s, 'T') ? '' : ' UTC')));
        return $t === false ? null : $t * 1000;
    }

    public static function randomToken(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    // JS raqami kabi: butun bo'lsa int (JSON'da "5", "5.0" emas)
    public static function num($v)
    {
        if ($v === null || is_int($v)) return $v;
        if (is_string($v) && !is_numeric($v)) return $v;
        $f = (float) $v;
        return (floor($f) == $f && abs($f) < 9.0e15) ? (int) $f : $f;
    }

    // Javobdagi barcha butun float qiymatlarni int ga (Node JSON.stringify bilan bir xil)
    public static function jsonify($v)
    {
        if (is_float($v)) return self::num($v);
        if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = self::jsonify($x); return $v; }
        if ($v instanceof \JsonSerializable) return self::jsonify($v->jsonSerialize());
        return $v;
    }

    public static function bool($v): bool
    {
        return (bool) $v;
    }
}
