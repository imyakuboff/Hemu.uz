<?php

// src/routes/auth.js — kirish, ro'yxatdan o'tish, parol, sessiyalar, profil
use App\Hemu\{ApiError, Auth, Categories, Cfg, Company, Ctx, Db, Geo, Http, I18n, Legal, Mail, People, Sms, StaffGuard, Users, Util, Wallet};
use Illuminate\Support\Facades\Route;

final class HemuAuth
{
    public static function authLimit(): void
    {
        Auth::rateLimit('auth', 10 * 60000, 60);
    }

    public static function loginLimit(): void
    {
        $b = Ctx::body();
        $k = preg_replace('/[^a-z0-9]/', '', strtolower(Util::jsString(($b['login'] ?? '') ?: ($b['phone'] ?? ''))));
        Auth::rateLimit('login', 15 * 60000, 30, Ctx::ip() . ":$k");
    }

    public static function otpHash(string $phone, string $code, ?string $email): string
    {
        return Auth::sha($email ? "$phone:$email:$code" : "$phone:$code");
    }

    public static function emailOf($raw): ?string
    {
        $e = is_string($raw) ? strtolower(trim($raw)) : '';
        if ($e === '') return null;
        if (mb_strlen($e) > 120 || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $e)) ApiError::fail(422, 'err.validation', ['email' => 'invalid']);
        return $e;
    }

    private static function smsLimits(): array
    {
        if (Cfg::get('isTest')) return ['phone' => 1e6, 'ip' => 1e6, 'hour' => 1e6];
        return ['phone' => (int) Cfg::env('SMS_DAILY_PHONE', 5), 'ip' => (int) Cfg::env('SMS_DAILY_IP', 20), 'hour' => (int) Cfg::env('SMS_HOURLY_TOTAL', 300)];
    }

    public static function smsQuota(string $phone): void
    {
        $L = self::smsLimits();
        $ip = Ctx::ip();
        Db::run('DELETE FROM otp_sends WHERE at < ?', Util::ms() - 86400000);
        $c = Db::get('SELECT SUM(CASE WHEN phone = ? THEN 1 ELSE 0 END) AS byPhone, SUM(CASE WHEN ip = ? THEN 1 ELSE 0 END) AS byIp, SUM(CASE WHEN at > ? THEN 1 ELSE 0 END) AS lastHour FROM otp_sends',
            $phone, $ip, Util::ms() - 3600000);
        if (($c['byPhone'] ?? 0) >= $L['phone'] || ($c['byIp'] ?? 0) >= $L['ip']) ApiError::fail(429, 'err.too_many', ['retry_after' => 3600]);
        if (($c['lastHour'] ?? 0) >= $L['hour']) {
            logger()->warning("[sms] soatlik umumiy limit tugadi — SMS hujumi bo'lishi mumkin");
            ApiError::fail(429, 'err.too_many', ['retry_after' => 600]);
        }
        Db::run('INSERT INTO otp_sends (phone, ip, at) VALUES (?, ?, ?)', $phone, $ip, Util::ms());
    }

    public static function sendCode(string $phone, string $smsKey = 'sms.otp', array $o = []): array
    {
        $isNew = $o['isNew'] ?? false;
        $email = $o['email'] ?? null;
        $via = $o['via'] ?? ($email ? 'email' : 'sms');
        $staff = Cfg::get('isProd') && (bool) Db::get("SELECT 1 FROM users WHERE phone = ? AND role IN ('admin', 'moderator')", $phone);
        $echo = !$staff && (Cfg::get('otpDevEcho') || (Cfg::get('otpTestRegistration') && $isNew));
        $now = Util::ms();
        $prev = Db::get('SELECT sent_at, expires_at FROM otp_codes WHERE phone = ?', $phone);
        if ($prev && $now - $prev['sent_at'] < 60000) {
            if ($prev['expires_at'] > $now) return $echo ? ['ok' => true, 'already_sent' => true] : ['already_sent' => true];
            ApiError::fail(429, 'err.too_many', ['retry_after' => (int) ceil((60000 - ($now - $prev['sent_at'])) / 1000)]);
        }
        if ($via !== 'email' && !$echo) self::smsQuota($phone);
        $code = (string) random_int(100000, 999999);
        $bound = $via === 'email' ? $email : null;
        Db::upsert('otp_codes', ['phone' => $phone, 'code_hash' => self::otpHash($phone, $code, $bound), 'expires_at' => $now + Cfg::get('otpTtlSec') * 1000, 'attempts' => 0, 'sent_at' => $now], ['phone']);
        try {
            if ($via === 'email') Mail::send(['to' => $email] + Mail::codeEmail(Ctx::$lang, $code));
            else Sms::send($phone, I18n::t(Ctx::$lang, $smsKey, ['code' => $code]));
        } catch (\Throwable $e) {
            if (!$echo) ApiError::fail(502, $via === 'email' ? 'err.mail_failed' : 'err.sms_failed');
        }
        return $echo ? ['dev_code' => $code] : [];
    }

    public static function consumeCode(string $phone, $code, ?string $email = null): void
    {
        $row = Db::get('SELECT * FROM otp_codes WHERE phone = ?', $phone);
        if (!$row || $row['expires_at'] < Util::ms() || $row['attempts'] >= 5) ApiError::fail(422, 'err.otp_invalid');
        if (!hash_equals((string) $row['code_hash'], self::otpHash($phone, trim(Util::jsString($code ?? '')), $email))) {
            Db::run('UPDATE otp_codes SET attempts = attempts + 1 WHERE phone = ?', $phone);
            ApiError::fail(422, 'err.otp_invalid');
        }
        Db::run('DELETE FROM otp_codes WHERE phone = ?', $phone);
    }

    public static function phoneOf(?array $b = null): array
    {
        $b ??= Ctx::body();
        $p = Geo::normalizePhone($b['phone'] ?? null, ($b['country'] ?? null) ?: Ctx::$country);
        if (!$p) ApiError::fail(422, 'err.invalid_phone');
        return $p;
    }

    public static function maskPhone(?string $p): string
    {
        return preg_replace('/^(\+\d{5})\d+(\d{2})$/', '$1•••••$2', (string) $p);
    }

    public static function signIn(array $user, array $extra = [], int $status = 200)
    {
        if ($user['blocked']) ApiError::fail(403, 'err.account_blocked', $user['blocked_reason'] ? ['reason' => $user['blocked_reason']] : null);
        Company::linkMembership($user);
        Db::run('UPDATE users SET last_seen_at = ? WHERE id = ?', Util::now(), $user['id']);
        $token = Auth::createSession((int) $user['id']);
        return response()->json(['token' => $token] + $extra + ['user' => Users::view(Users::find((int) $user['id']))], $status);
    }

    private static function b64u(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function ticketFor(string $phone, ?string $email = null, bool $ev = false): string
    {
        $d = ['phone' => $phone];
        if ($email) $d['email'] = $email;
        if ($ev) $d['ev'] = true;
        $d['exp'] = Util::ms() + 30 * 60000;
        $body = self::b64u(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return "$body." . Auth::sha("reg:$body");
    }

    public static function readTicket($tk): array
    {
        $parts = explode('.', Util::jsString($tk ?? ''));
        $body = $parts[0] ?? '';
        if ($body === '' || ($parts[1] ?? '') !== Auth::sha("reg:$body")) ApiError::fail(422, 'err.otp_invalid');
        $d = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        if (!$d || $d['exp'] < Util::ms()) ApiError::fail(422, 'err.otp_invalid');
        return ['phone' => $d['phone'], 'email' => $d['email'] ?? null, 'emailVerified' => !empty($d['ev'])];
    }

    public static function regChannel(array $b): string
    {
        if (($b['channel'] ?? null) === 'sms') return 'sms';
        if (($b['channel'] ?? null) === 'email') return 'email';
        if (Mail::enabled()) return 'email';
        if (Cfg::get('otpDevEcho') && Cfg::get('isTest')) return 'email';
        return 'sms';
    }

    public static function emailTaken(?string $email, ?int $exceptId = null): bool
    {
        if (!$email) return false;
        return (bool) Db::get('SELECT 1 FROM users WHERE LOWER(email) = LOWER(?)' . ($exceptId ? ' AND id != ?' : ''), ...array_filter([$email, $exceptId]));
    }

    public static function usernameTaken(string $u, ?int $exceptId = null): bool
    {
        return (bool) ($exceptId
            ? Db::get('SELECT 1 FROM users WHERE LOWER(username) = LOWER(?) AND id != ?', $u, $exceptId)
            : Db::get('SELECT 1 FROM users WHERE LOWER(username) = LOWER(?)', $u));
    }
}

// ---------- SMS orqali tezkor kirish ----------
Route::post('/auth/otp/request', function () {
    HemuAuth::authLimit();
    $p = HemuAuth::phoneOf();
    $exists = (bool) Db::get('SELECT 1 FROM users WHERE phone = ?', $p['e164']);
    $sent = HemuAuth::sendCode($p['e164'], 'sms.otp', ['isNew' => !$exists]);
    return ['phone' => $p['e164'], 'country' => $p['country'], 'expires_in' => Cfg::get('otpTtlSec'), 'exists' => $exists] + $sent;
});

Route::post('/auth/otp/verify', function () {
    HemuAuth::authLimit();
    $b = Ctx::body();
    $p = HemuAuth::phoneOf($b);
    $staff = Db::get('SELECT * FROM users WHERE phone = ?', $p['e164']);
    if ($staff && StaffGuard::isStaff($staff) && $staff['password_hash'] && (Cfg::get('adminTwoFactor') || Cfg::get('isProd'))) ApiError::fail(403, 'err.staff_password_required');
    HemuAuth::consumeCode($p['e164'], $b['code'] ?? null);
    $user = Db::get('SELECT * FROM users WHERE phone = ?', $p['e164']);
    $isNew = !$user;
    if (!$user) {
        $name = is_string($b['name'] ?? null) ? mb_substr(trim($b['name']), 0, 80) : null;
        $id = Db::insert('users', ['phone' => $p['e164'], 'name' => $name, 'country' => $p['country'], 'lang' => Ctx::$lang, 'currency' => Geo::country($p['country'])['currency']]);
        $user = Users::find($id);
    }
    $bonus = $isNew ? Wallet::welcomeBonus((int) $user['id'], Ctx::ip()) : null;
    return HemuAuth::signIn($user, ['is_new' => $isNew, 'welcome_bonus' => $bonus]);
});

// ---------- Ro'yxatdan o'tish ----------
Route::post('/auth/register/start', function () {
    HemuAuth::authLimit();
    if (Cfg::get('registrationOpen') === false) ApiError::fail(403, 'err.registration_closed');
    $b = Ctx::body();
    $p = HemuAuth::phoneOf($b);
    if (Db::get('SELECT 1 FROM users WHERE phone = ?', $p['e164'])) ApiError::fail(409, 'err.already_registered');
    $email = HemuAuth::emailOf($b['email'] ?? null);
    $via = HemuAuth::regChannel($b);
    if ($via === 'email' && !$email) ApiError::fail(422, 'err.validation', ['email' => 'required']);
    if ($email && HemuAuth::emailTaken($email)) ApiError::fail(409, 'err.email_taken', ['email' => 'taken']);
    $sent = HemuAuth::sendCode($p['e164'], 'sms.otp', ['isNew' => true, 'email' => $email, 'via' => $via]);
    return ['phone' => $p['e164'], 'country' => $p['country'], 'channel' => $via, 'email' => $email, 'expires_in' => Cfg::get('otpTtlSec')] + $sent;
});

Route::post('/auth/register/verify', function () {
    HemuAuth::authLimit();
    $b = Ctx::body();
    $p = HemuAuth::phoneOf($b);
    if (Db::get('SELECT 1 FROM users WHERE phone = ?', $p['e164'])) ApiError::fail(409, 'err.already_registered');
    $email = HemuAuth::emailOf($b['email'] ?? null);
    $via = HemuAuth::regChannel($b);
    if ($via === 'email' && !$email) ApiError::fail(422, 'err.validation', ['email' => 'required']);
    HemuAuth::consumeCode($p['e164'], $b['code'] ?? null, $via === 'email' ? $email : null);
    return ['ticket' => HemuAuth::ticketFor($p['e164'], $email, $via === 'email'), 'phone' => $p['e164'], 'country' => $p['country'], 'email' => $email];
});

Route::post('/auth/register', function () {
    HemuAuth::authLimit();
    $b = Ctx::body();
    $t = HemuAuth::readTicket($b['ticket'] ?? null);
    $phone = $t['phone'];
    if (Db::get('SELECT 1 FROM users WHERE phone = ?', $phone)) ApiError::fail(409, 'err.already_registered');
    $country = Geo::normalizePhone($phone)['country'];
    $v = Http::validate($b, [
        'account_type' => ['type' => 'enum', 'values' => Users::ACCOUNT_TYPES, 'required' => true],
        'name' => ['type' => 'string', 'min' => 2, 'max' => 80, 'required' => true],
        'email' => ['type' => 'string', 'max' => 120, 'pattern' => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u'],
        'username' => ['type' => 'string', 'max' => 32],
        'password' => ['type' => 'string', 'max' => 128],
        'lang' => ['type' => 'enum', 'values' => I18n::langs()],
    ]);
    if (array_key_exists('username', $v)) {
        $v['username'] = trim((string) $v['username']) ?: null;
        if ($v['username'] && !preg_match(Users::USERNAME, $v['username'])) ApiError::fail(422, 'err.validation', ['username' => 'invalid']);
        if ($v['username'] && HemuAuth::usernameTaken($v['username'])) ApiError::fail(409, 'err.username_taken', ['username' => 'taken']);
    }
    if (!empty($v['password'])) Users::assertStrong($v['password']);
    if ($t['email']) $v['email'] = $t['email'];
    if (HemuAuth::emailTaken($v['email'] ?? null)) ApiError::fail(409, 'err.email_taken', ['email' => 'taken']);
    $company = null;
    if ($v['account_type'] === 'company') {
        $bc = is_array($b['company'] ?? null) ? $b['company'] : null;
        if ($bc && is_string($bc['tin'] ?? null)) $bc['tin'] = preg_replace('/\s+/', '', $bc['tin']);
        $company = Http::validate($bc, [
            'name' => ['type' => 'string', 'min' => 2, 'max' => 120, 'required' => true],
            'activities' => ['type' => 'array', 'max' => 6],
            'tin' => ['type' => 'string', 'max' => 20, 'pattern' => '/^[0-9A-Za-z-]{5,20}$/'],
            'region' => ['type' => 'string', 'max' => 40],
            'city' => ['type' => 'string', 'max' => 80],
            'address' => ['type' => 'string', 'max' => 200],
        ]);
        $company['activities'] = array_values(array_filter($company['activities'] ?? [], fn ($a) => in_array($a, Company::ACTIVITIES, true)));
        if (!empty($company['region']) && !Geo::isValidRegion($country, $company['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
        $lf = Util::jsString($bc['legal_form'] ?? '');
        if (!Legal::formOf($country, $lf)) ApiError::fail(422, 'err.validation', ['legal_form' => 'required']);
        $rq = Legal::validateRequisites($country, $lf, $bc);
        if ($rq['errors']) ApiError::fail(422, 'err.validation', $rq['errors']);
        unset($company['tin']);
        $company = array_merge($company, $rq['values'], ['legal_form' => $lf]);
    }
    $id = Db::tx(function () use ($v, $t, $phone, $country, $company, $b) {
        $uid = Db::insert('users', [
            'phone' => $phone, 'name' => $v['name'], 'email' => $v['email'] ?? null, 'username' => ($v['username'] ?? null) ?: null,
            'email_verified_at' => $t['email'] && $t['emailVerified'] ? Util::iso() : null, 'country' => $country, 'lang' => ($v['lang'] ?? null) ?: Ctx::$lang,
            'currency' => Geo::country($country)['currency'], 'account_type' => $v['account_type'],
            'password_hash' => !empty($v['password']) ? Users::hashPassword($v['password']) : null,
            'password_set_at' => !empty($v['password']) ? Util::iso() : null,
            'city' => $company['city'] ?? (is_array($b['specialist'] ?? null) ? ($b['specialist']['city'] ?? null) : null),
        ]);
        if ($company) Db::insert('companies', ['owner_id' => $uid] + $company + ['country' => $country, 'phone' => $phone]);
        if (in_array($v['account_type'], ['mechanic', 'driver'], true)) {
            People::upsertSpecialist(Users::find($uid), $v['account_type'], is_array($b['specialist'] ?? null) ? $b['specialist'] : []);
        }
        foreach (array_slice(is_array($b['interests'] ?? null) ? $b['interests'] : [], 0, 30) as $slug) {
            $c = Categories::find(is_scalar($slug) ? $slug : null);
            if ($c) Db::insertOrIgnore('user_interests', ['user_id' => $uid, 'category_id' => $c['id']]);
        }
        return $uid;
    });
    $bonus = Wallet::welcomeBonus($id, Ctx::ip());
    return HemuAuth::signIn(Users::find($id), ['is_new' => true, 'welcome_bonus' => $bonus], 201);
});

// ---------- Parol bilan kirish ----------
Route::post('/auth/login', function () {
    HemuAuth::loginLimit();
    $b = Ctx::body();
    $login = trim(Util::jsString($b['login'] ?? ''));
    if ($login !== '' && preg_match(Users::USERNAME, $login)) {
        $user = Db::get('SELECT * FROM users WHERE LOWER(username) = LOWER(?)', $login);
        $p = ['e164' => $user['phone'] ?? null];
    } else {
        if ($login !== '' && empty($b['phone'])) $b['phone'] = $login;
        $p = HemuAuth::phoneOf($b);
        $user = Db::get('SELECT * FROM users WHERE phone = ?', $p['e164']);
    }
    $locked = $user ? StaffGuard::lockedFor($user) : 0;
    if ($locked) ApiError::fail(429, 'err.too_many', ['retry_after' => $locked]);
    if (!$user || !Users::checkPassword($b['password'] ?? '', $user['password_hash'], (int) $user['id'])) {
        if ($user) StaffGuard::recordFailure($user);
        ApiError::fail(401, 'err.wrong_password');
    }
    if (Cfg::get('adminTwoFactor') && StaffGuard::isStaff($user)) {
        if (empty($b['code'])) return ['two_factor' => true, 'phone' => HemuAuth::maskPhone($p['e164']), 'expires_in' => Cfg::get('otpTtlSec')] + HemuAuth::sendCode($p['e164']);
        try { HemuAuth::consumeCode($p['e164'], $b['code']); } catch (ApiError $e) { StaffGuard::recordFailure($user); throw $e; }
    }
    StaffGuard::loginSucceeded($user, Cfg::get('adminTwoFactor') ? 'parol + SMS' : 'parol');
    return HemuAuth::signIn(Users::find((int) $user['id']));
});

Route::post('/auth/password/forgot', function () {
    HemuAuth::authLimit();
    $p = HemuAuth::phoneOf();
    if (!Db::get('SELECT 1 FROM users WHERE phone = ?', $p['e164'])) return ['phone' => $p['e164'], 'expires_in' => Cfg::get('otpTtlSec')];
    return ['phone' => $p['e164'], 'expires_in' => Cfg::get('otpTtlSec')] + HemuAuth::sendCode($p['e164'], 'sms.reset');
});

Route::post('/auth/password/reset', function () {
    HemuAuth::authLimit();
    $b = Ctx::body();
    $p = HemuAuth::phoneOf($b);
    $user = Db::get('SELECT * FROM users WHERE phone = ?', $p['e164']);
    if (!$user) ApiError::fail(404, 'err.no_account');
    Users::assertStrong($b['password'] ?? null);
    HemuAuth::consumeCode($p['e164'], $b['code'] ?? null);
    Db::run('UPDATE users SET password_hash = ?, password_set_at = ? WHERE id = ?', Users::hashPassword($b['password']), Util::now(), $user['id']);
    Db::run('DELETE FROM sessions WHERE user_id = ?', $user['id']);
    if (StaffGuard::isStaff($user)) {
        StaffGuard::clearFailures($user);
        StaffGuard::alert("reset:{$user['id']}", 'HEMU.UZ: admin paroli SMS orqali tiklandi. IP: ' . Ctx::ip() . ". Agar bu siz bo'lmasangiz, darhol bog'laning.");
    }
    return HemuAuth::signIn($user);
});

Route::put('/me/password', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    if ($u['password_hash'] && !Users::checkPassword($b['current_password'] ?? '', $u['password_hash'])) ApiError::fail(401, 'err.wrong_password');
    Users::assertStrong($b['password'] ?? null);
    Db::run('UPDATE users SET password_hash = ?, password_set_at = ? WHERE id = ?', Users::hashPassword($b['password']), Util::now(), $u['id']);
    Db::run('DELETE FROM sessions WHERE user_id = ? AND id != ?', $u['id'], Ctx::$sessionId);
    return ['ok' => true];
});

// ---------- Sessiyalar ----------
Route::post('/auth/logout', function () {
    Auth::requireAuth();
    Db::run('DELETE FROM sessions WHERE id = ?', Ctx::$sessionId);
    return ['ok' => true];
});

Route::get('/auth/sessions', function () {
    $u = Auth::requireAuth();
    $rows = Db::all('SELECT id, device, ip, created_at, last_used_at FROM sessions WHERE user_id = ? ORDER BY last_used_at DESC', $u['id']);
    return array_map(fn ($s) => $s + ['current' => (int) $s['id'] === Ctx::$sessionId], $rows);
});

Route::delete('/auth/sessions/{id}', function ($id) {
    $u = Auth::requireAuth();
    if (!Db::run('DELETE FROM sessions WHERE id = ? AND user_id = ?', (int) $id, $u['id'])) ApiError::notFound();
    return ['ok' => true];
});

Route::post('/auth/sessions/revoke-others', function () {
    $u = Auth::requireAuth();
    return ['revoked' => Db::run('DELETE FROM sessions WHERE user_id = ? AND id != ?', $u['id'], Ctx::$sessionId)];
});

// ---------- Profil ----------
Route::get('/me', fn () => Users::view(Auth::requireAuth()));

Route::patch('/me', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $v = Http::validate($b, [
        'name' => ['type' => 'string', 'min' => 2, 'max' => 80],
        'email' => ['type' => 'string', 'max' => 120, 'pattern' => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u'],
        'username' => ['type' => 'string', 'max' => 32],
        'lang' => ['type' => 'enum', 'values' => I18n::langs()],
        'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
        'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes()],
        'city' => ['type' => 'string', 'max' => 80],
        'position' => ['type' => 'string', 'max' => 80],
        'auto_reply' => ['type' => 'string', 'max' => 1000],
        'auto_reply_on' => ['type' => 'bool'],
        'account_type' => ['type' => 'enum', 'values' => Users::ACCOUNT_TYPES],
    ], true);
    $n = is_array($b['notifications'] ?? null) ? $b['notifications'] : [];
    if (array_key_exists('username', $v)) {
        $v['username'] = trim((string) $v['username']) ?: null;
        if ($v['username'] && !preg_match(Users::USERNAME, $v['username'])) ApiError::fail(422, 'err.validation', ['username' => 'invalid']);
        if ($v['username'] && HemuAuth::usernameTaken($v['username'], (int) $u['id'])) ApiError::fail(409, 'err.username_taken', ['username' => 'taken']);
    }
    foreach (['messages', 'orders', 'prices', 'news'] as $k) if (array_key_exists($k, $n)) $v["notify_$k"] = $n[$k] ? 1 : 0;
    Db::update('users', $u['id'], $v);
    return Users::view(Users::find((int) $u['id']));
});

Route::put('/me/interests', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $slugs = array_slice(is_array($b['categories'] ?? null) ? $b['categories'] : [], 0, 60);
    Db::tx(function () use ($u, $slugs) {
        Db::run('DELETE FROM user_interests WHERE user_id = ?', $u['id']);
        foreach ($slugs as $s) {
            $c = Categories::find(is_scalar($s) ? $s : null);
            if ($c) Db::insertOrIgnore('user_interests', ['user_id' => $u['id'], 'category_id' => $c['id']]);
        }
    });
    return Users::view(Users::find((int) $u['id']));
});
