<?php

namespace App\Hemu;

// Tashqi yuborishlar navbati (Redis "hemu:out") — Go ishchi (go/worker) parallel bajaradi:
// brauzer push va Telegram. So'rov tashqi xizmatlarni kutmaydi. Redis yoki ishchi yo'q bo'lsa — eskicha (shu joyda) yuboriladi.
class Outbox
{
    private static ?\Redis $r = null;
    private static bool $failed = false;

    public static function enabled(): bool
    {
        return !self::$failed && Cfg::env('OUTBOX') === 'redis' && class_exists(\Redis::class) && !Cfg::get('isTest');
    }

    public static function redis(): ?\Redis
    {
        if (self::$r) return self::$r;
        try {
            $r = new \Redis();
            $r->connect((string) (Cfg::env('REDIS_HOST') ?: '127.0.0.1'), (int) (Cfg::env('REDIS_PORT') ?: 6379), 2.0);
            $p = Cfg::env('REDIS_PASSWORD');
            if ($p && $p !== 'null') $r->auth($p);
            return self::$r = $r;
        } catch (\Throwable $e) {
            self::$failed = true;
            logger()->warning('[outbox] redis: ' . $e->getMessage());
            return null;
        }
    }

    public static function push(array $job): bool
    {
        if (!self::enabled() || !($r = self::redis())) return false;
        try {
            $r->lPush('hemu:out', json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return true;
        } catch (\Throwable $e) {
            self::$failed = true;
            logger()->warning('[outbox] ' . $e->getMessage());
            return false;
        }
    }

    // Go ishchi bekor qilingan obunalarni (404/410) shu to'plamga yozadi — bazadan o'chiriladi
    public static function drainGone(): int
    {
        if (!self::enabled() || !($r = self::redis())) return 0;
        $n = 0;
        while (($e = $r->sPop('hemu:push:gone')) !== false && $n < 5000) {
            Db::run('DELETE FROM push_subscriptions WHERE endpoint = ?', $e);
            $n++;
        }
        return $n;
    }
}
