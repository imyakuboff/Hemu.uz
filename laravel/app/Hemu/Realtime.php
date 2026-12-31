<?php

namespace App\Hemu;

// Real vaqt (Laravel Reverb, Pusher protokoli): har foydalanuvchining shaxsiy kanali "private-user.{id}".
// Hodisa stream_events ga ham yoziladi (SSE zaxira) va javob yuborilgandan keyin Reverb'ga uzatiladi.
class Realtime
{
    private static array $pending = [];

    public static function enabled(): bool
    {
        return (bool) (Cfg::env('REVERB_APP_KEY') && Cfg::env('REVERB_APP_SECRET') && Cfg::env('REVERB_APP_ID')) && !Cfg::get('isTest');
    }

    // Brauzer uchun ulanish ma'lumoti (meta) — maxfiy kalit berilmaydi
    public static function clientConfig(): ?array
    {
        if (!self::enabled()) return null;
        return ['key' => Cfg::env('REVERB_APP_KEY'), 'path' => '/app'];
    }

    public static function channel(int $uid): string
    {
        return "private-user.$uid";
    }

    // Kanalga obuna imzosi (faqat o'z kanaliga)
    public static function authorize(int $uid, string $socketId, string $channel): ?string
    {
        if ($channel !== self::channel($uid) || !preg_match('/^\d+\.\d+$/', $socketId)) return null;
        return Cfg::env('REVERB_APP_KEY') . ':' . hash_hmac('sha256', "$socketId:$channel", (string) Cfg::env('REVERB_APP_SECRET'));
    }

    public static function publish(int $uid, string $event, $data): void
    {
        if (!self::enabled()) return;
        if (!self::$pending) app()->terminating(fn () => self::flush());
        self::$pending[] = ['name' => $event, 'channel' => self::channel($uid), 'data' => json_encode(Util::jsonify($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    public static function flush(): void
    {
        $batch = self::$pending;
        self::$pending = [];
        if (!$batch) return;
        $id = (string) Cfg::env('REVERB_APP_ID');
        $port = (int) (Cfg::env('REVERB_SERVER_PORT') ?: 8080);
        $path = "/apps/$id/batch_events";
        $body = json_encode(['batch' => $batch], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $q = ['auth_key' => (string) Cfg::env('REVERB_APP_KEY'), 'auth_timestamp' => (string) time(), 'auth_version' => '1.0', 'body_md5' => md5($body)];
        ksort($q);
        $qs = http_build_query($q);
        $q['auth_signature'] = hash_hmac('sha256', "POST\n$path\n" . urldecode($qs), (string) Cfg::env('REVERB_APP_SECRET'));
        try {
            $ch = curl_init("http://127.0.0.1:$port$path?" . http_build_query($q));
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => 1500, CURLOPT_CONNECTTIMEOUT_MS => 300]);
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($code >= 300) logger()->warning("[realtime] Reverb $code: " . substr((string) $res, 0, 200));
        } catch (\Throwable $e) {
            logger()->warning('[realtime] ' . $e->getMessage());
        }
    }
}
