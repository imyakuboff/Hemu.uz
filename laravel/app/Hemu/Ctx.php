<?php

namespace App\Hemu;

use Illuminate\Http\Request;

// Joriy so'rov: foydalanuvchi, til, valyuta, mamlakat (Node'dagi req.user, req.lang ...)
class Ctx
{
    public static ?Request $req = null;
    public static ?array $user = null;
    public static ?int $sessionId = null;
    public static string $lang = 'uz';
    public static string $country = 'UZ';
    public static string $currency = 'UZS';

    public static function ip(): string
    {
        return (string) (self::$req?->ip() ?? '');
    }

    public static function uid(): ?int
    {
        return self::$user ? (int) self::$user['id'] : null;
    }

    public static function body(): array
    {
        $r = self::$req;
        if (!$r) return [];
        $j = $r->json()->all();
        return $j ?: $r->request->all();
    }

    public static function query(): array
    {
        return self::$req?->query->all() ?? [];
    }

    public static function header(string $k): ?string
    {
        return self::$req?->header($k);
    }
}
