<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Cache;

// src/lib/auth.js: sessiyalar, kontekst, huquqlar, rate limit
class Auth
{
    public static function sha($s): string
    {
        return hash_hmac('sha256', (string) $s, Cfg::get('secret'));
    }

    private static function legacySession(string $token): ?array
    {
        $legacy = Cfg::get('legacySecret');
        if (!$legacy || $legacy === Cfg::get('secret')) return null;
        $old = hash_hmac('sha256', $token, $legacy);
        $s = Db::get('SELECT s.id AS sid, s.expires_at, u.* FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.token_hash = ?', $old);
        if ($s) Db::run('UPDATE sessions SET token_hash = ? WHERE id = ?', self::sha($token), $s['sid']);
        return $s;
    }

    public static function createSession(int $userId, ?int $ttlMs = null): string
    {
        $token = Util::randomToken(32);
        $role = Db::val('SELECT role FROM users WHERE id = ?', $userId);
        $days = in_array($role, ['admin', 'moderator'], true)
            ? min(Cfg::get('sessionTtlDays'), Cfg::get('staffSessionTtlDays'))
            : Cfg::get('sessionTtlDays');
        Db::insert('sessions', [
            'user_id' => $userId,
            'token_hash' => self::sha($token),
            'device' => mb_substr((string) Ctx::header('user-agent'), 0, 200),
            'ip' => Ctx::ip(),
            'expires_at' => Util::iso(Util::ms() + ($ttlMs ?: $days * 86400000)),
        ]);
        return $token;
    }

    public static function tokenFrom(): ?string
    {
        $h = Ctx::header('authorization');
        return $h && str_starts_with($h, 'Bearer ') ? trim(substr($h, 7)) : null;
    }

    public static function streamKey(int $sid): string
    {
        return $sid . '.' . substr(self::sha("sse:$sid"), 0, 32);
    }

    private static function sessionFromStreamKey($key): ?array
    {
        $parts = explode('.', (string) $key);
        if (!preg_match('/^\d+$/', $parts[0] ?? '') || empty($parts[1])) return null;
        if (!hash_equals(self::streamKey((int) $parts[0]), (string) $key)) return null;
        return Db::get('SELECT s.id AS sid, s.expires_at, u.* FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.id = ?', (int) $parts[0]);
    }

    // Har so'rov boshida
    public static function context(): void
    {
        $token = self::tokenFrom();
        $q = Ctx::query();
        Ctx::$user = null;
        Ctx::$sessionId = null;
        $nowIso = Util::iso();
        $path = Ctx::$req?->path() ?? '';
        $stream = !$token && str_ends_with($path, '/stream') && !empty($q['key']) ? self::sessionFromStreamKey($q['key']) : null;
        if ($stream) {
            if ($stream['expires_at'] > $nowIso && !$stream['blocked']) { Ctx::$sessionId = (int) $stream['sid']; Ctx::$user = $stream; }
        } elseif ($token) {
            $s = Db::get('SELECT s.id AS sid, s.expires_at, s.created_at AS s_created_at, u.* FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.token_hash = ?', self::sha($token))
                ?? self::legacySession($token);
            $staffOld = $s && in_array($s['role'], ['admin', 'moderator'], true) && !empty($s['s_created_at'])
                && Util::parseMs(str_replace(' ', 'T', $s['s_created_at']) . 'Z') < Util::ms() - Cfg::get('staffSessionTtlDays') * 86400000;
            if ($s && $s['expires_at'] > $nowIso && !$s['blocked'] && !$staffOld) {
                Ctx::$sessionId = (int) $s['sid'];
                Ctx::$user = $s;
                Db::run('UPDATE sessions SET last_used_at = ? WHERE id = ? AND last_used_at < ?', Util::now(), $s['sid'], Util::now('-1 minute'));
            }
        }
        $u = Ctx::$user;
        Ctx::$lang = I18n::normalizeLang($q['lang'] ?? null)
            ?: I18n::normalizeLang(Ctx::header('x-lang'))
            ?: ($u['lang'] ?? null)
            ?: I18n::pickFromAcceptLanguage(Ctx::header('accept-language'))
            ?: Cfg::get('defaultLang');
        $cur = strtoupper((string) (($q['currency'] ?? null) ?: Ctx::header('x-currency') ?: ''));
        $country = strtoupper((string) (($q['country_hint'] ?? null) ?: Ctx::header('x-country') ?: ($u['country'] ?? null) ?: Cfg::get('defaultCountry')));
        Ctx::$country = Geo::country($country) ? $country : Cfg::get('defaultCountry');
        Ctx::$currency = in_array($cur, Geo::currencyCodes(), true) ? $cur : (($u['currency'] ?? null) ?: Geo::country(Ctx::$country)['currency']);
    }

    public static function isStaff(?array $u): bool
    {
        return in_array($u['role'] ?? null, ['admin', 'moderator'], true);
    }

    public static function requireAuth(): array
    {
        if (!Ctx::$user) ApiError::fail(401, 'err.unauthorized');
        return Ctx::$user;
    }

    public static function requireStaff(): array
    {
        $u = self::requireAuth();
        if (!self::isStaff($u)) ApiError::fail(403, 'err.forbidden');
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::requireAuth();
        if ($u['role'] !== 'admin') ApiError::fail(403, 'err.forbidden');
        return $u;
    }

    // Rate limit: jarayonlar orasida umumiy (Laravel kesh)
    public static function rateLimit(string $name, int $windowMs, int $max, ?string $key = null): void
    {
        if (Cfg::get('isTest') && Cfg::env('HEMU_RL') !== '1') {
            // Testlarda Node bilan bir xil: limitlar ishlaydi, lekin kesh har test faylida yangi
        }
        $k = "rl:" . Cfg::get('_rl', 0) . ":$name:" . ($key ?? Ctx::ip());
        $sec = max(1, intdiv($windowMs, 1000));
        Cache::add($k, 0, $sec);
        $n = Cache::increment($k);
        if ($n > $max) ApiError::fail(429, 'err.too_many');
    }
}
