<?php
declare(strict_types=1);
final class Auth {
    private static array|false|null $me = false;
    private const PERMS = [
        'owner' => ['*'],
        'manager' => ['view', 'desk', 'rides', 'drivers', 'prices', 'clients', 'money', 'promo', 'site', 'support', 'features'],
        'support' => ['view', 'rides', 'clients', 'support'],
        'dispatcher' => ['view', 'desk', 'rides'],
    ];
    public static function user(): ?array {
        if (self::$me !== false) return self::$me;
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        $t = str_starts_with($h, 'Bearer ') ? substr($h, 7) : '';
        if ($t === '' && !empty($_COOKIE['yogo'])) {
            // Cookie bilan kelgan yozish so'rovlari maxsus sarlavhasiz qabul qilinmaydi (CSRF himoyasi)
            if ($_SERVER['REQUEST_METHOD'] !== 'GET' && ($_SERVER['HTTP_X_YOGO'] ?? '') !== '1') return self::$me = null;
            $t = (string)$_COOKIE['yogo'];
        }
        return self::$me = $t === '' ? null : Db::one('SELECT u.* FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>? AND u.blocked=0 AND u.deleted_at IS NULL', [hash('sha256', $t), now()]);
    }
    public static function need(): array { return self::user() ?? fail('login', 401); }
    private static function busy(int $id): bool { return (bool)Db::val("SELECT 1 FROM rides WHERE driver_id=? AND status IN ('accepted','arrived','started') LIMIT 1", [$id]); }
    public static function driver(bool $approved = true): array {
        $u = self::need();
        $d = Db::one('SELECT * FROM drivers WHERE user_id=?', [$u['id']]) ?? fail('not_driver', 403);
        if ($d['kind'] === 'courier' && !self::busy((int)$u['id'])) fail('not_driver', 403); // boshlangan yetkazishni tugatib olsin
        if ($approved && $d['status'] !== 'approved') fail('not_approved', 403);
        return $d + ['user' => $u];
    }
    public static function can(array $u, string $p): bool { $a = self::perms($u); return $u['role'] === 'staff' && ($a === ['*'] || in_array($p, $a, true)); }
    public static function staff(string $perm): array { $u = self::need(); if (!self::can($u, $perm)) fail('no_access', 403); return $u; }
    /** Rol bo'yicha, xodimga alohida belgilangan bo'lsa — o'shalar. Egada doim hammasi */
    public static function perms(array $u): array { $r = $u['staff_role'] ?? ''; return $r !== 'owner' && ($u['perms'] ?? null) !== null ? array_values(array_intersect(self::PERMS['manager'], explode(',', $u['perms']))) : (self::PERMS[$r] ?? []); }
    /** Xodim formasidan: ro'yxat berilmasa rolning o'zi */
    public static function permsIn(mixed $l): ?string { return is_array($l) ? implode(',', array_unique(['view', ...array_intersect(self::PERMS['manager'], $l)])) : null; }

    /** Resend kaliti berilgan bo'lsa kod emailga boradi, aks holda SMS */
    public static function byMail(): bool { return env('RESEND_API_KEY') !== ''; }
    /** auth_codes.phone qisqa (20 belgi): email o'rniga uning izi yoziladi */
    private static function mailKey(string $email): string { return 'e' . substr(hash('sha256', $email), 0, 19); }
    public static function sendMail(string $email): array {
        $k = self::mailKey($email); Http::limit("code:$k", 3, 600); Http::limit('codeip:' . Http::ip(), 20, 3600);
        $code = (string)random_int(10000, 99999); $test = false;
        foreach (preg_split('/\R/', Settings::get('test_phones')) as $l) { [$p, $c] = array_pad(array_map('trim', explode('=', $l, 2)), 2, ''); if ($c !== '' && mb_strtolower($p) === $email) { $code = $c; $test = true; } }
        self::saveCode($k, $code);
        if (!$test && !Notify::mail($email, "Yogo kodi: $code", "Yogo'ga kirish kodi: $code\n\nKod 5 daqiqa amal qiladi. Uni hech kimga aytmang.\nSiz so'ramagan bo'lsangiz, bu xatga e'tibor bermang.")) fail('mail_fail', 502);
        return ['sent' => true] + (is_dev() ? ['dev_code' => $code] : []);
    }
    private static function saveCode(string $k, string $code): void { Db::run('REPLACE INTO auth_codes (phone, code_hash, tries, expires_at) VALUES (?,?,0,?)', [$k, hash_hmac('sha256', $k . $code, env('APP_KEY')), now(300)]); }
    public static function sendCode(string $phone): array {
        Http::limit("code:$phone", 3, 600); Http::limit('codeip:' . Http::ip(), 20, 3600);
        $test = null;
        foreach (preg_split('/\R/', Settings::get('test_phones')) as $l) { [$p, $c] = array_pad(array_map('trim', explode('=', $l, 2)), 2, ''); if ($p !== '' && $c !== '' && !str_contains($p, '@') && Http::phone($p) === $phone) $test = $c; }
        $code = $test ?? (string)random_int(10000, 99999);
        self::saveCode($phone, $code);
        if ($test === null) Notify::sms($phone, "Yogo kodi: $code. Hech kimga aytmang.");
        return ['sent' => true] + (is_dev() ? ['dev_code' => $code] : []);
    }
    public static function verify(string $phone, string $code, string $role = 'client', string $name = '', string $ref = '', string $email = ''): array {
        $k = $email === '' ? $phone : self::mailKey($email);
        $r = Db::one('SELECT * FROM auth_codes WHERE phone=? AND expires_at>?', [$k, now()]) ?? fail('code_old');
        if (Db::run('UPDATE auth_codes SET tries=tries+1 WHERE phone=? AND tries<5', [$k])->rowCount() === 0) fail('too_many', 429);
        if (!hash_equals($r['code_hash'], hash_hmac('sha256', $k . $code, env('APP_KEY')))) fail('code_bad');
        $id = $email === '' ? self::byPhone($phone, $name) : self::byEmail($email, $phone, $name);
        Db::run('DELETE FROM auth_codes WHERE phone=?', [$k]);
        $u = Db::one('SELECT * FROM users WHERE id=?', [$id]);
        if ($u['blocked']) fail('blocked', 403);
        if ($ref !== '' && !$u['ref_by'] && Settings::on('referral') && !Db::val("SELECT 1 FROM rides WHERE client_id=? AND status='done' LIMIT 1", [$id])
            && ($by = Db::val('SELECT id FROM users WHERE ref_code=? AND id<>?', [strtolower($ref), $id]))) Db::update('users', ['ref_by' => $by], 'id=?', [$id]);
        if ($role === 'driver' && $u['role'] !== 'staff') {
            Db::run("INSERT IGNORE INTO drivers (user_id, kind, transport, take_delivery) VALUES (?,'driver','car',1)", [$id]);
            // Kuryerlik yopilgan: sobiq kuryer haydovchi bo'lib yangidan ariza beradi, hisobi va tarixi saqlanadi
            if (!self::busy($id)) Db::update('drivers', ['kind' => 'driver', 'transport' => 'car', 'class_id' => null, 'status' => 'draft', 'online' => 0, 'take_delivery' => 1], "user_id=? AND kind='courier' AND status<>'blocked'", [$id]);
            if (in_array($u['role'], ['client', 'courier'], true)) Db::update('users', ['role' => $role], 'id=?', [$id]);
        }
        return self::open($id);
    }
    /** Email tasdiqlangan, telefon esa yo'q: shuning uchun begona raqamli hisobga kiritilmaydi (unda kompaniya puli yoki safarlar bo'lishi mumkin) */
    private static function byEmail(string $email, string $phone, string $name): int {
        $u = Db::one('SELECT * FROM users WHERE email=? AND deleted_at IS NULL', [$email]); $own = Db::val('SELECT id FROM users WHERE phone=?', [$phone]);
        if ($u && $u['role'] === 'staff') fail('no_access', 403); // xodimlar faqat parol bilan
        if ($own && (!$u || (int)$own !== (int)$u['id'])) fail('phone_taken');
        if (!$u) return Db::insert('users', ['phone' => $phone, 'email' => $email, 'name' => $name, 'ref_code' => short_code()]);
        if ($u['phone'] !== $phone) Db::update('users', ['phone' => $phone], 'id=?', [$u['id']]);
        if ($name !== '') Db::run("UPDATE users SET name=? WHERE id=? AND name=''", [$name, $u['id']]);
        return (int)$u['id'];
    }
    public static function byPhone(string $phone, string $name = ''): int {
        $id = Db::val('SELECT id FROM users WHERE phone=?', [$phone]);
        if ($id) { if ($name !== '') Db::run("UPDATE users SET name=? WHERE id=? AND name=''", [$name, $id]); return (int)$id; }
        return Db::insert('users', ['phone' => $phone, 'name' => $name, 'ref_code' => short_code()]);
    }
    public static function password(string $email, string $pass): array {
        Http::limit("pass:" . mb_strtolower($email), 8, 900); Http::limit('passip:' . Http::ip(), 40, 900);
        $u = Db::one('SELECT * FROM users WHERE email=? AND blocked=0 AND deleted_at IS NULL', [mb_strtolower($email)]);
        // Foydalanuvchi bo'lmasa ham hash tekshiriladi: vaqt farqidan email borligi bilinmaydi
        $ok = password_verify($pass, $u['pass_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if (!$u || !$ok) fail('pass_bad', 401);
        return self::open((int)$u['id']);
    }
    public static function open(int $id): array {
        $t = token(64);
        Db::insert('sessions', ['token_hash' => hash('sha256', $t), 'user_id' => $id, 'agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 160), 'expires_at' => now(86400 * 90)]);
        if (PHP_SAPI !== 'cli') setcookie('yogo', $t, ['expires' => time() + 86400 * 90, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => str_starts_with(env('APP_URL'), 'https')]);
        return ['token' => $t, 'user' => self::view(Db::one('SELECT * FROM users WHERE id=?', [$id]))];
    }
    public static function logout(): void {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ''; $t = str_starts_with($h, 'Bearer ') ? substr($h, 7) : ($_COOKIE['yogo'] ?? '');
        Db::run('DELETE FROM sessions WHERE token_hash=?', [hash('sha256', $t)]);
        setcookie('yogo', '', ['expires' => 1, 'path' => '/']);
    }
    public static function view(array $u): array {
        return ['id' => $u['id'], 'phone' => $u['phone'], 'email' => $u['email'], 'name' => $u['name'], 'role' => $u['role'], 'staff_role' => $u['staff_role'], 'perms' => self::perms($u), 'lang' => $u['lang'], 'simple_mode' => (bool)$u['simple_mode'],
            'ref_code' => $u['ref_code'], 'rating' => self::rating($u), 'money' => Ledger::balance('user', (int)$u['id']), 'bonus' => Ledger::balance('user', (int)$u['id'], 'bonus'), 'unread' => (int)Db::val('SELECT COUNT(*) FROM notices WHERE user_id=? AND seen=0', [$u['id']])];
    }
    public static function rating(array $u): ?float { return $u['rating_cnt'] ? round($u['rating_sum'] / $u['rating_cnt'], 1) : null; }
    public static function audit(int $uid, string $action, string $info = ''): void { Db::insert('audit', ['user_id' => $uid, 'action' => $action, 'info' => mb_substr($info, 0, 500)]); }
}
