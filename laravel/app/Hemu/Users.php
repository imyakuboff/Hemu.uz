<?php

namespace App\Hemu;

// Foydalanuvchi ko'rinishi va parollar (src/routes/auth.js dagi yordamchilar)
class Users
{
    const USERNAME = '/^(?=.*[a-z])[a-z0-9._-]{3,32}$/i';
    const ACCOUNT_TYPES = ['client', 'company', 'mechanic', 'driver'];

    // Yangi parollar — bcrypt; eski Node xeshlari (scrypt$salt$hash) ham tekshiriladi
    public static function hashPassword(string $pw): string
    {
        return password_hash($pw, PASSWORD_BCRYPT);
    }

    public static function checkPassword($pw, ?string $stored, ?int $userId = null): bool
    {
        if (!$stored) return false;
        $pw = Util::jsString($pw ?? '');
        if (str_starts_with($stored, 'scrypt$')) {
            $p = explode('$', $stored);
            if (count($p) !== 3) return false;
            $want = base64_decode($p[2]);
            $got = Scrypt::hash($pw, base64_decode($p[1]), strlen($want));
            $ok = hash_equals($want, $got);
            if (Cfg::env('HEMU_DEBUG_LOGIN')) error_log('[login] pw=' . strlen($pw) . ' want=' . bin2hex(substr($want, 0, 8)) . ' got=' . bin2hex(substr($got, 0, 8)) . ' mem=' . ini_get('memory_limit') . ' t=' . ini_get('max_execution_time'));
            if ($ok && $userId) Db::run('UPDATE users SET password_hash = ? WHERE id = ?', self::hashPassword($pw), $userId);
            return $ok;
        }
        return str_starts_with($stored, '$2') && password_verify($pw, $stored);
    }

    public static function assertStrong($pw): void
    {
        if (!is_string($pw) || mb_strlen($pw) < 8 || mb_strlen($pw) > 128 || !preg_match('/\p{L}/u', $pw) || !preg_match('/\d/', $pw)) {
            ApiError::fail(422, 'err.password_weak', ['password' => 'weak']);
        }
    }

    public static function find(int $id): ?array
    {
        return Db::get('SELECT * FROM users WHERE id = ?', $id);
    }

    public static function view(array $u): array
    {
        $company = Company::companyFor((int) $u['id']);
        $spec = Db::get('SELECT id, kind, headline FROM specialists WHERE user_id = ?', $u['id']);
        return [
            'id' => (int) $u['id'],
            'phone' => $u['phone'],
            'username' => $u['username'],
            'name' => $u['name'],
            'email' => $u['email'],
            'email_verified' => (bool) $u['email_verified_at'],
            'role' => $u['role'],
            'account_type' => $u['account_type'] ?: 'client',
            'has_password' => (bool) $u['password_hash'],
            'badge_until' => $u['badge_until'] && $u['badge_until'] > Util::now() ? $u['badge_until'] : null,
            'lang' => $u['lang'],
            'country' => $u['country'],
            'city' => $u['city'],
            'position' => $u['position'],
            'auto_reply' => $u['auto_reply'],
            'auto_reply_on' => (bool) $u['auto_reply_on'],
            'plan' => Payments::activePlan((int) $u['id']),
            'currency' => $u['currency'] ?: (Geo::country($u['country'])['currency'] ?? null),
            'avatar' => Files::url($u['avatar']),
            'company' => $company ? [
                'id' => (int) $company['id'], 'name' => $company['name'], 'verified' => $company['verification'] === 'verified', 'verification' => $company['verification'],
                'role' => $company['member_role'], 'activities' => json_decode($company['activities'] ?: '[]', true),
            ] : null,
            'specialist' => $spec ? ['id' => (int) $spec['id'], 'kind' => $spec['kind'], 'headline' => $spec['headline']] : null,
            'interests' => array_column(Db::all('SELECT c.slug FROM user_interests i JOIN categories c ON c.id = i.category_id WHERE i.user_id = ?', $u['id']), 'slug'),
            'notifications' => [
                'messages' => (bool) $u['notify_messages'],
                'orders' => (bool) $u['notify_orders'],
                'prices' => (bool) $u['notify_prices'],
                'news' => (bool) $u['notify_news'],
            ],
            'created_at' => $u['created_at'],
        ];
    }
}
