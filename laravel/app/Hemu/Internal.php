<?php

namespace App\Hemu;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

// Ichki API: import va diler fidi e'lonlarni oddiy API orqali yaratadi (validatsiya, moderatsiya, chegaralar bir xil).
// HTTP emas — shu jarayonning o'zida Laravel yadrosi orqali (tarmoq va qo'shimcha PHP jarayoni kerak emas).
class Internal
{
    private static ?string $key = null;

    public static function key(): string
    {
        return self::$key ??= bin2hex(random_bytes(24));
    }

    public static function isInternal(): bool
    {
        $v = (string) Ctx::$req?->header('x-hemu-internal', '');
        return self::$key !== null && strlen($v) === strlen(self::$key) && hash_equals(self::$key, $v);
    }

    // files: [['buf' => ..., 'type' => 'image/png', 'name' => 'a.png'], ...] -> 'files[]'
    public static function call(string $token, string $method, string $path, ?array $body = null, array $files = [], ?string $lang = null): array
    {
        $saved = [Ctx::$req, Ctx::$user, Ctx::$sessionId, Ctx::$lang, Ctx::$country, Ctx::$currency];
        $prevReq = app()->bound('request') ? app('request') : null;
        $tmp = [];
        try {
            $server = ['HTTP_AUTHORIZATION' => "Bearer $token", 'HTTP_X_HEMU_INTERNAL' => self::key(), 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1'];
            if ($lang) $server['HTTP_X_LANG'] = $lang;
            $up = [];
            foreach ($files as $i => $f) {
                $p = tempnam(sys_get_temp_dir(), 'hemu-int-');
                file_put_contents($p, $f['buf']);
                $tmp[] = $p;
                $up[] = new UploadedFile($p, $f['name'] ?? "file$i", $f['type'] ?? null, null, true);
            }
            if ($up) {
                $req = Request::create("/api/v1$path", $method, [], [], ['files' => $up], $server);
            } else {
                $server['CONTENT_TYPE'] = 'application/json';
                $req = Request::create("/api/v1$path", $method, [], [], [], $server, json_encode($body ?? (object) [], JSON_UNESCAPED_UNICODE));
            }
            $res = app(\Illuminate\Contracts\Http\Kernel::class)->handle($req);
            $json = json_decode((string) $res->getContent(), true);
            return ['ok' => $res->getStatusCode() < 400, 'status' => $res->getStatusCode(), 'body' => is_array($json) ? $json : []];
        } finally {
            foreach ($tmp as $p) @unlink($p);
            [Ctx::$req, Ctx::$user, Ctx::$sessionId, Ctx::$lang, Ctx::$country, Ctx::$currency] = $saved;
            if ($prevReq) app()->instance('request', $prevReq);
        }
    }

    // Foydalanuvchi nomidan vaqtinchalik sessiya
    public static function session(int $userId): string
    {
        return Auth::createSession($userId, 3600 * 1000);
    }

    public static function closeSession(string $token): void
    {
        Db::run('DELETE FROM sessions WHERE token_hash = ?', Auth::sha($token));
    }
}
