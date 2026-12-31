<?php

namespace App\Hemu;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush as WP;

// src/lib/webpush.js — brauzer push (VAPID). Kalitlar .env yoki settings('vapid') da
class WebPush
{
    private static ?array $keys = null;

    public static function keys(): array
    {
        if (self::$keys) return self::$keys;
        if (Cfg::env('VAPID_PUBLIC_KEY') && Cfg::env('VAPID_PRIVATE_KEY')) return self::$keys = ['publicKey' => Cfg::env('VAPID_PUBLIC_KEY'), 'privateKey' => Cfg::env('VAPID_PRIVATE_KEY')];
        $k = Settings::getRaw('vapid');
        if (!$k) {
            $g = VAPID::createVapidKeys();
            $k = ['publicKey' => $g['publicKey'], 'privateKey' => $g['privateKey']];
            Settings::setRaw('vapid', $k);
        }
        return self::$keys = $k;
    }

    public static function publicKey(): string
    {
        return self::keys()['publicKey'];
    }

    public static function subscribe(int $userId, $sub, ?string $ua): bool
    {
        $endpoint = Util::jsString($sub['endpoint'] ?? '');
        $p = Util::jsString($sub['keys']['p256dh'] ?? '');
        $a = Util::jsString($sub['keys']['auth'] ?? '');
        if (!preg_match('#^https://#', $endpoint) || strlen($endpoint) > 1000 || $p === '' || $a === '') return false;
        if (Db::get('SELECT 1 FROM push_subscriptions WHERE endpoint = ?', $endpoint)) Db::run('UPDATE push_subscriptions SET user_id = ?, p256dh = ?, auth = ? WHERE endpoint = ?', $userId, $p, $a, $endpoint);
        else Db::insert('push_subscriptions', ['user_id' => $userId, 'endpoint' => $endpoint, 'p256dh' => $p, 'auth' => $a, 'user_agent' => mb_substr((string) $ua, 0, 200)]);
        return true;
    }

    public static function unsubscribe(int $userId, $endpoint): void
    {
        Db::run('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?', $userId, Util::jsString($endpoint ?? ''));
    }

    public static function sendToUser(int $userId, array $m): int
    {
        if (Cfg::get('isTest')) return 0;
        $subs = Db::all('SELECT * FROM push_subscriptions WHERE user_id = ?', $userId);
        if (!$subs) return 0;
        $payload = json_encode(array_filter([
            'title' => mb_substr((string) (($m['title'] ?? null) ?: 'HEMU.UZ'), 0, 120), 'body' => mb_substr((string) ($m['body'] ?? ''), 0, 400), 'link' => ($m['link'] ?? null) ?: '/',
            'image' => $m['image'] ?? null, 'tag' => $m['tag'] ?? null, 'count' => $m['count'] ?? null,
        ], fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $site = Cfg::get('siteUrl');
        $k = self::keys();
        $subject = Cfg::env('VAPID_SUBJECT') ?: (str_starts_with($site, 'https') ? $site : 'mailto:admin@hemu.uz');
        if (Outbox::push(['kind' => 'webpush', 'subs' => array_map(fn ($s) => ['endpoint' => $s['endpoint'], 'p256dh' => $s['p256dh'], 'auth' => $s['auth']], $subs), 'payload' => $payload, 'subject' => $subject, 'public' => $k['publicKey'], 'private' => $k['privateKey'], 'ttl' => 86400])) return count($subs);
        try {
            $wp = new WP(['VAPID' => ['subject' => Cfg::env('VAPID_SUBJECT') ?: (str_starts_with($site, 'https') ? $site : 'mailto:admin@hemu.uz'), 'publicKey' => $k['publicKey'], 'privateKey' => $k['privateKey']]], ['TTL' => 86400]);
            foreach ($subs as $s) $wp->queueNotification(Subscription::create(['endpoint' => $s['endpoint'], 'keys' => ['p256dh' => $s['p256dh'], 'auth' => $s['auth']]]), $payload);
            $sent = 0;
            foreach ($wp->flush() as $r) {
                if ($r->isSuccess()) { $sent++; continue; }
                $code = $r->getResponse()?->getStatusCode();
                if ($code === 404 || $code === 410) Db::run('DELETE FROM push_subscriptions WHERE endpoint = ?', $r->getEndpoint());
            }
            return $sent;
        } catch (\Throwable $e) {
            logger()->warning('[webpush] ' . $e->getMessage());
            return 0;
        }
    }
}
