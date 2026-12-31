<?php

// src/routes/admin.js — admin panel API (/api/v1/admin/*)
use App\Hemu\{ApiError, Auth, Cfg, Ctx, Db, Geo, Http, I18n, Legal, Listings as L, Mail, Metrics, Money, Notify, Payments as Pay, Upload, Users, Util, Wallet};
use App\Http\Middleware\HemuAdmin;
use Illuminate\Support\Facades\Route;

final class HemuAdm
{
    public static function log(string $action, ?string $type = null, $targetId = null, $details = null): void
    {
        Db::insert('admin_log', ['admin_id' => Ctx::uid(), 'action' => $action, 'target_type' => $type, 'target_id' => $targetId, 'details' => $details, 'ip' => Ctx::ip()]);
    }

    public static function usd($n)
    {
        return Util::num(Money::jsRound($n * 100) / 100);
    }

    public static function kv(string $sql, ...$p): array
    {
        $o = [];
        foreach (Db::all($sql, ...$p) as $x) $o[$x['k']] = (int) $x['n'];
        return $o ?: [];
    }

    public static function obj(array $a)
    {
        return $a ?: (object) [];
    }

    public static function userRules(): array
    {
        return [
            'name' => ['type' => 'string', 'min' => 1, 'max' => 80], 'email' => ['type' => 'string', 'max' => 120], 'phone' => ['type' => 'string', 'max' => 30],
            'username' => ['type' => 'string', 'max' => 32], 'role' => ['type' => 'enum', 'values' => ['user', 'moderator', 'admin']],
            'account_type' => ['type' => 'enum', 'values' => Users::ACCOUNT_TYPES], 'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'lang' => ['type' => 'enum', 'values' => I18n::langs()], 'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes()],
            'city' => ['type' => 'string', 'max' => 80], 'position' => ['type' => 'string', 'max' => 80], 'admin_note' => ['type' => 'string', 'max' => 2000],
        ];
    }

    public static function strongPassword($p): string
    {
        $s = Util::jsString($p ?? '');
        if (mb_strlen($s) < 8 || mb_strlen($s) > 128 || !preg_match('/[A-Za-zА-Яа-яЁё]/u', $s) || !preg_match('/\d/', $s)) ApiError::fail(422, 'err.password_weak');
        return $s;
    }

    public static function phoneFor($raw, ?string $country): string
    {
        $p = Geo::normalizePhone(Util::jsString($raw), $country);
        if (!$p) ApiError::fail(422, 'err.invalid_phone');
        return $p['e164'];
    }

    public static function userRow(array $u): array
    {
        $r = [
            'id' => (int) $u['id'], 'phone' => $u['phone'], 'username' => $u['username'] ?: null, 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'],
            'account_type' => $u['account_type'], 'country' => $u['country'], 'lang' => $u['lang'], 'currency' => $u['currency'], 'blocked' => (bool) $u['blocked'],
            'blocked_reason' => $u['blocked_reason'], 'created_at' => $u['created_at'], 'last_seen_at' => $u['last_seen_at'], 'has_password' => (bool) $u['password_hash'],
            'balance' => Wallet::view((int) $u['id'], Ctx::$currency, Ctx::$lang),
            'company' => !empty($u['company_id']) ? ['id' => (int) $u['company_id'], 'name' => $u['company_name'], 'verification' => $u['company_verification']] : null,
        ];
        if (array_key_exists('listings', $u)) $r['listings'] = (int) $u['listings'];
        return $r;
    }

    public static function companyView(array $c): array
    {
        $owner = Db::get('SELECT id, phone, name, blocked FROM users WHERE id = ?', $c['owner_id']);
        $v = HemuSeller::view($c, true);
        $v['documents'] = array_map(fn ($d) => $d + ['url' => '/api/v1/files/docs/' . basename((string) Db::val('SELECT path FROM company_documents WHERE id = ?', $d['id']))], $v['documents']);
        return array_merge($v, [
            'owner' => $owner, 'members' => (int) Db::val('SELECT COUNT(*) FROM company_members WHERE company_id = ?', $c['id']),
            'branches' => (int) Db::val('SELECT COUNT(*) FROM company_branches WHERE company_id = ?', $c['id']), 'created_at' => $c['created_at'],
            'forms' => Legal::spec($c['country'], Ctx::$lang)['forms'],
        ]);
    }

    public static function find(string $table, $id): array
    {
        $r = Db::get("SELECT * FROM $table WHERE id = ?", (int) $id);
        if (!$r) ApiError::notFound();
        return $r;
    }

    // 30 kunlik qator: [{day, n}]
    public static function series(array $map, int $days = 30): array
    {
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) { $d = gmdate('Y-m-d', time() - $i * 86400); $out[] = ['day' => $d, 'n' => $map[$d] ?? 0]; }
        return $out;
    }

    public static function revertPromotion(array $p): void
    {
        $pkg = (Http::parseJson($p['meta'], []) ?: [])['package'] ?? null;
        $tiers = ['vip', 'gold', 'premium'];
        $days = in_array($pkg, $tiers, true) ? (int) Cfg::get("prices.tierDays.$pkg") : (int) Cfg::get('prices.promoDays');
        $cut = "-$days days";
        $shift = fn ($v) => $v ? (new \DateTimeImmutable(str_replace('T', ' ', substr($v, 0, 19)), new \DateTimeZone('UTC')))->modify($cut)->format('Y-m-d H:i:s') : null;
        Db::run('DELETE FROM promotions WHERE payment_id = ?', $p['id']);
        $l = Db::get('SELECT * FROM listings WHERE id = ?', $p['ref_id']);
        if (!$l) return;
        if (in_array($pkg, $tiers, true)) {
            if ($l['tier'] === $pkg) {
                $t = $shift($l['tier_until']);
                if ($t && $t > Util::now()) Db::run('UPDATE listings SET tier_until = ? WHERE id = ?', $t, $l['id']);
                else Db::run('UPDATE listings SET tier = NULL, tier_until = NULL WHERE id = ?', $l['id']);
            }
            return;
        }
        if (in_array($pkg, ['top', 'combo'], true) && $l['promoted_until']) Db::run('UPDATE listings SET promoted_until = ? WHERE id = ?', $shift($l['promoted_until']), $l['id']);
        if (in_array($pkg, ['highlight', 'combo'], true) && $l['highlighted_until']) Db::run('UPDATE listings SET highlighted_until = ? WHERE id = ?', $shift($l['highlighted_until']), $l['id']);
    }
}

Route::prefix('admin')->middleware(HemuAdmin::class)->group(function () {
    Route::get('/stats', fn () => [
        'users' => (int) Db::val('SELECT COUNT(*) FROM users'),
        'users_by_country' => HemuAdm::obj(HemuAdm::kv('SELECT country AS k, COUNT(*) AS n FROM users GROUP BY country')),
        'listings' => HemuAdm::obj(HemuAdm::kv('SELECT status AS k, COUNT(*) AS n FROM listings GROUP BY status')),
        'listings_by_country' => HemuAdm::obj(HemuAdm::kv("SELECT country AS k, COUNT(*) AS n FROM listings WHERE status = 'active' GROUP BY country")),
        'companies' => HemuAdm::obj(HemuAdm::kv('SELECT verification AS k, COUNT(*) AS n FROM companies GROUP BY verification')),
        'orders' => HemuAdm::obj(HemuAdm::kv('SELECT status AS k, COUNT(*) AS n FROM orders GROUP BY status')),
        'requests_open' => (int) Db::val("SELECT COUNT(*) FROM requests WHERE status = 'open'"),
    ]);

    Route::get('/overview', function () {
        $n = fn ($sql, ...$p) => (int) Db::val($sql, ...$p);
        $d30 = Util::now('-30 days');
        $revMap = [];
        $revenue = 0;
        $topups = 0;
        foreach (Db::all("SELECT amount, currency, purpose, provider, paid_at FROM payments WHERE status = 'paid' AND paid_at > ?", $d30) as $p) {
            $v = Money::toUsd((float) $p['amount'], $p['currency']);
            if ($p['purpose'] === 'topup') { $topups += $v; continue; }
            if ($p['purpose'] === 'escrow') continue;
            $revenue += $v;
            $d = substr($p['paid_at'], 0, 10);
            $revMap[$d] = ($revMap[$d] ?? 0) + $v;
        }
        $rev = array_map(fn ($x) => ['day' => $x['day'], 'n' => HemuAdm::usd($x['n'])], HemuAdm::series($revMap));
        $byDay = function (string $table) use ($d30) {
            $m = [];
            foreach (Db::all("SELECT created_at FROM $table WHERE created_at > ?", $d30) as $r) { $d = substr($r['created_at'], 0, 10); $m[$d] = ($m[$d] ?? 0) + 1; }
            return HemuAdm::series($m);
        };
        $snap = Metrics::snapshot();
        $out = [
            'users' => [
                'total' => $n('SELECT COUNT(*) FROM users'),
                'new_7d' => $n('SELECT COUNT(*) FROM users WHERE created_at > ?', Util::now('-7 days')),
                'active_24h' => $n('SELECT COUNT(*) FROM users WHERE last_seen_at > ?', Util::now('-1 day')),
                'blocked' => $n('SELECT COUNT(*) FROM users WHERE blocked = 1'),
                'by_type' => HemuAdm::obj(HemuAdm::kv('SELECT account_type AS k, COUNT(*) AS n FROM users GROUP BY account_type')),
                'by_country' => array_map(fn ($x) => ['code' => $x['code'], 'n' => (int) $x['n'], 'name' => Geo::countryName($x['code'], Ctx::$lang)], Db::all('SELECT country AS code, COUNT(*) AS n FROM users GROUP BY country ORDER BY n DESC, country ASC')),
                'online' => $n('SELECT COUNT(DISTINCT user_id) FROM sessions WHERE last_used_at > ?', Util::now('-5 minutes')),
            ],
            'companies' => HemuAdm::obj(HemuAdm::kv('SELECT verification AS k, COUNT(*) AS n FROM companies GROUP BY verification')),
            'listings' => HemuAdm::obj(HemuAdm::kv('SELECT status AS k, COUNT(*) AS n FROM listings GROUP BY status')),
            'orders' => HemuAdm::obj(HemuAdm::kv('SELECT status AS k, COUNT(*) AS n FROM orders GROUP BY status')),
            'queue' => [
                'moderation' => $n("SELECT COUNT(*) FROM listings WHERE status = 'moderation'"),
                'companies' => $n("SELECT COUNT(*) FROM companies WHERE verification = 'pending'"),
                'reports' => $n("SELECT COUNT(*) FROM reports WHERE status = 'open'"),
                'disputes' => $n("SELECT COUNT(*) FROM disputes WHERE status = 'open'"),
                'inspections' => $n("SELECT COUNT(*) FROM inspections WHERE status IN ('paid', 'scheduled')"),
                'support' => $n("SELECT COUNT(*) FROM support_tickets WHERE status = 'new'"),
            ],
            'money' => [
                'revenue_30d_usd' => HemuAdm::usd($revenue), 'topups_30d_usd' => HemuAdm::usd($topups),
                'wallets_total_usd' => HemuAdm::usd((float) Db::val('SELECT COALESCE(SUM(balance_usd), 0) FROM users')),
                'escrow_held' => $n("SELECT COUNT(*) FROM orders WHERE escrow_status = 'held'"),
            ],
            'charts' => ['registrations' => $byDay('users'), 'listings' => $byDay('listings'), 'revenue' => $rev],
            'system' => ['cpu' => $snap['cpu']['now'], 'memory' => $snap['memory'], 'disk' => $snap['disk'], 'uptime_sec' => $snap['process']['uptime_sec'], 'rss' => $snap['process']['rss'], 'req_per_min' => $snap['requests']['per_min_5'], 'errors' => $snap['requests']['totals']['err5']],
        ];
        $out['tiers'] = HemuAdm::obj(HemuAdm::kv("SELECT tier AS k, COUNT(*) AS n FROM listings WHERE status = 'active' AND tier_until > ? GROUP BY tier", Util::now()));
        $out['role'] = Ctx::$user['role'];
        $w = [];
        if (!Cfg::get('manualPay.card') && !array_filter(Pay::providers(['manual' => true]), fn ($p) => in_array($p['id'], ['click', 'payme'], true))) $w[] = 'no_payment';
        if (!Mail::enabled()) $w[] = 'no_mail';
        if (Cfg::get('backupTelegram') && Cfg::get('telegramToken') && !Db::get("SELECT 1 FROM telegram_links tl JOIN users u ON u.id = tl.user_id WHERE u.role = 'admin' AND u.blocked = 0")) $w[] = 'no_tg_backup';
        $out['warnings'] = $w;
        if (Ctx::$user['role'] !== 'admin') { unset($out['money'], $out['system'], $out['charts']['revenue']); }
        return $out;
    });

    // ---------- Foydalanuvchilar ----------
    Route::get('/users', function () {
        $q = Ctx::query();
        $pg = Http::paging($q, 30);
        $where = ['1 = 1'];
        $p = [];
        if (!empty($q['q'])) {
            $s = trim((string) $q['q']);
            $like = "%$s%";
            $where[] = "(u.phone LIKE ? OR COALESCE(u.name, '') LIKE ? OR COALESCE(u.email, '') LIKE ? OR COALESCE(c.name, '') LIKE ?" . (preg_match('/^\d+$/', $s) ? ' OR u.id = ?' : '') . ')';
            array_push($p, $like, $like, $like, $like);
            if (preg_match('/^\d+$/', $s)) $p[] = (int) $s;
        }
        foreach (['role' => 'u.role', 'account_type' => 'u.account_type'] as $k => $col) if (!empty($q[$k])) { $where[] = "$col = ?"; $p[] = (string) $q[$k]; }
        if (!empty($q['country'])) { $where[] = 'u.country = ?'; $p[] = strtoupper((string) $q['country']); }
        if (($q['blocked'] ?? null) === '1') $where[] = 'u.blocked = 1';
        if (($q['blocked'] ?? null) === '0') $where[] = 'u.blocked = 0';
        if (($q['balance'] ?? null) === '1') $where[] = 'u.balance_usd > 0';
        $order = ['new' => 'u.id DESC', 'old' => 'u.id ASC', 'seen' => 'u.last_seen_at DESC', 'balance' => 'u.balance_usd DESC', 'name' => 'u.name ASC'][$q['sort'] ?? ''] ?? 'u.id DESC';
        $from = 'FROM users u LEFT JOIN companies c ON c.owner_id = u.id WHERE ' . implode(' AND ', $where);
        $total = (int) Db::val("SELECT COUNT(*) $from", $p);
        $rows = Db::all("SELECT u.*, c.id AS company_id, c.name AS company_name, c.verification AS company_verification, (SELECT COUNT(*) FROM listings l WHERE l.user_id = u.id AND l.status = 'active') AS listings $from ORDER BY $order LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
        return Http::pageResult(array_map([HemuAdm::class, 'userRow'], $rows), $total, $pg);
    });

    Route::get('/users/{id}', function ($id) {
        $u = Db::get('SELECT u.*, c.id AS company_id, c.name AS company_name, c.verification AS company_verification FROM users u LEFT JOIN companies c ON c.owner_id = u.id WHERE u.id = ?', (int) $id);
        if (!$u) ApiError::notFound();
        $uid = (int) $u['id'];
        return HemuAdm::userRow($u) + [
            'city' => $u['city'], 'position' => $u['position'], 'admin_note' => $u['admin_note'], 'password_set_at' => $u['password_set_at'],
            'specialist' => Db::get('SELECT id, kind, headline, status FROM specialists WHERE user_id = ?', $uid),
            'member_of' => Db::all('SELECT m.role, c.id, c.name FROM company_members m JOIN companies c ON c.id = m.company_id WHERE m.user_id = ?', $uid),
            'plan' => Pay::activePlan($uid),
            'counts' => [
                'listings' => HemuAdm::obj(HemuAdm::kv('SELECT status AS k, COUNT(*) AS n FROM listings WHERE user_id = ? GROUP BY status', $uid)),
                'orders_buyer' => (int) Db::val('SELECT COUNT(*) FROM orders WHERE buyer_id = ?', $uid),
                'orders_seller' => (int) Db::val('SELECT COUNT(*) FROM orders WHERE seller_id = ?', $uid),
                'messages' => (int) Db::val('SELECT COUNT(*) FROM messages WHERE sender_id = ?', $uid),
                'reports_against' => (int) Db::val('SELECT COUNT(*) FROM reports r JOIN listings l ON l.id = r.listing_id WHERE l.user_id = ?', $uid),
                'push_devices' => (int) Db::val('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', $uid),
            ],
            'telegram' => (bool) Db::get('SELECT 1 FROM telegram_links WHERE user_id = ?', $uid),
            'sessions' => Db::all('SELECT id, device, ip, created_at, last_used_at FROM sessions WHERE user_id = ? ORDER BY last_used_at DESC LIMIT 20', $uid),
            'wallet' => array_map(fn ($x) => HemuPlatform::txView($x) + ['admin_id' => $x['admin_id']], Wallet::history($uid, 30)),
            'payments' => array_map([HemuPay::class, 'view'], Db::all('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 20', $uid)),
        ];
    })->where('id', '[0-9]+');

    Route::post('/users', function () {
        $v = Http::validate(Ctx::body(), array_merge(HemuAdm::userRules(), ['phone' => ['type' => 'string', 'max' => 30, 'required' => true], 'password' => ['type' => 'string', 'max' => 128]]));
        $country = ($v['country'] ?? null) ?: 'UZ';
        $phone = HemuAdm::phoneFor($v['phone'], $country);
        if (Db::get('SELECT 1 FROM users WHERE phone = ?', $phone)) ApiError::fail(409, 'err.already_registered');
        if (array_key_exists('username', $v)) {
            $v['username'] = $v['username'] === null ? null : (trim((string) $v['username']) ?: null);
            if ($v['username'] && !preg_match(Users::USERNAME, $v['username'])) ApiError::fail(422, 'err.validation', ['username' => 'invalid']);
            if ($v['username'] && HemuAuth::usernameTaken($v['username'])) ApiError::fail(409, 'err.validation', ['username' => 'taken']);
        }
        $c = Geo::country($country);
        $pw = !empty($v['password']) ? HemuAdm::strongPassword($v['password']) : null;
        $uid = Db::insert('users', [
            'phone' => $phone, 'name' => $v['name'] ?? null, 'email' => $v['email'] ?? null, 'username' => ($v['username'] ?? null) ?: null, 'role' => ($v['role'] ?? null) ?: 'user',
            'account_type' => ($v['account_type'] ?? null) ?: 'client', 'country' => $country, 'lang' => ($v['lang'] ?? null) ?: $c['lang'], 'currency' => ($v['currency'] ?? null) ?: $c['currency'],
            'city' => $v['city'] ?? null, 'password_hash' => $pw ? Users::hashPassword($pw) : null, 'password_set_at' => $pw ? Util::iso() : null,
        ]);
        HemuAdm::log('user.create', 'user', $uid, ['phone' => $phone, 'role' => ($v['role'] ?? null) ?: 'user']);
        return response()->json(['id' => $uid], 201);
    });

    Route::patch('/users/{id}', function ($id) {
        $u = HemuAdm::find('users', $id);
        $v = Http::validate(Ctx::body(), HemuAdm::userRules(), true);
        if (array_key_exists('phone', $v)) {
            $v['phone'] = HemuAdm::phoneFor($v['phone'], ($v['country'] ?? null) ?: $u['country']);
            if ($v['phone'] !== $u['phone'] && Db::get('SELECT 1 FROM users WHERE phone = ? AND id != ?', $v['phone'], $u['id'])) ApiError::fail(409, 'err.already_registered');
        }
        if (!empty($v['email']) && !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $v['email'])) ApiError::fail(422, 'err.validation', ['email' => 'invalid']);
        if (array_key_exists('username', $v)) {
            $v['username'] = $v['username'] === null ? null : (trim((string) $v['username']) ?: null);
            if ($v['username'] && !preg_match(Users::USERNAME, $v['username'])) ApiError::fail(422, 'err.validation', ['username' => 'invalid']);
            if ($v['username'] && HemuAuth::usernameTaken($v['username'], (int) $u['id'])) ApiError::fail(409, 'err.validation', ['username' => 'taken']);
        }
        if (!empty($v['role']) && $v['role'] !== 'admin' && $u['role'] === 'admin' && (int) Db::val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND blocked = 0") <= 1) ApiError::fail(409, 'err.last_admin');
        $changed = array_values(array_filter(array_keys($v), fn ($k) => $v[$k] !== $u[$k]));
        if (!$changed) return ['ok' => true, 'changed' => []];
        Db::update('users', $u['id'], array_intersect_key($v, array_flip($changed)));
        if (in_array('phone', $changed, true)) Db::run('DELETE FROM sessions WHERE user_id = ?', $u['id']);
        $visible = array_values(array_filter($changed, fn ($k) => $k !== 'admin_note'));
        if ($visible && (int) $u['id'] !== Ctx::uid()) Notify::notify((int) $u['id'], 'account_changed', ['what' => implode(', ', $visible)], '/profile');
        $det = [];
        foreach ($changed as $k) $det[$k] = $k === 'admin_note' ? ['to' => $v[$k]] : ['from' => $u[$k], 'to' => $v[$k]];
        HemuAdm::log('user.update', 'user', (int) $u['id'], $det);
        return ['ok' => true, 'changed' => $changed];
    })->where('id', '[0-9]+');

    Route::put('/users/{id}/password', function ($id) {
        $u = HemuAdm::find('users', $id);
        $b = Ctx::body();
        $pw = HemuAdm::strongPassword($b['password'] ?? null);
        Db::run('UPDATE users SET password_hash = ?, password_set_at = ? WHERE id = ?', Users::hashPassword($pw), Util::now(), $u['id']);
        if (($b['logout'] ?? null) !== false) {
            if ((int) $u['id'] === Ctx::uid()) Db::run('DELETE FROM sessions WHERE user_id = ? AND id != ?', $u['id'], Ctx::$sessionId);
            else Db::run('DELETE FROM sessions WHERE user_id = ?', $u['id']);
        }
        if ((int) $u['id'] !== Ctx::uid()) Notify::notify((int) $u['id'], 'account_changed', ['what' => 'password'], '/profile');
        HemuAdm::log('user.password', 'user', (int) $u['id']);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    Route::post('/users/{id}/logout', function ($id) {
        $n = Db::run('DELETE FROM sessions WHERE user_id = ? AND id != ?', (int) $id, Ctx::$sessionId);
        HemuAdm::log('user.logout', 'user', (int) $id, ['sessions' => $n]);
        return ['ok' => true, 'closed' => $n];
    })->where('id', '[0-9]+');

    Route::delete('/users/{id}/sessions/{sid}', function ($id, $sid) {
        Db::run('DELETE FROM sessions WHERE id = ? AND user_id = ?', (int) $sid, (int) $id);
        return ['ok' => true];
    });

    Route::post('/users/{id}/block', function ($id) {
        $uid = (int) $id;
        if ($uid === Ctx::uid()) ApiError::fail(409, 'err.invalid_status');
        $b = Ctx::body();
        $reason = !empty($b['reason']) ? mb_substr(Util::jsString($b['reason']), 0, 300) : null;
        Db::tx(function () use ($uid, $reason) {
            Db::run('UPDATE users SET blocked = 1, blocked_reason = ? WHERE id = ?', $reason, $uid);
            Db::run('DELETE FROM sessions WHERE user_id = ?', $uid);
            Db::run("UPDATE listings SET status = 'archived' WHERE user_id = ? AND status IN ('active', 'moderation')", $uid);
        });
        HemuAdm::log('user.block', 'user', $uid, ['reason' => $reason]);
        return ['id' => $uid, 'blocked' => true];
    })->where('id', '[0-9]+');

    Route::post('/users/{id}/unblock', function ($id) {
        Db::run('UPDATE users SET blocked = 0, blocked_reason = NULL WHERE id = ?', (int) $id);
        HemuAdm::log('user.unblock', 'user', (int) $id);
        return ['id' => (int) $id, 'blocked' => false];
    })->where('id', '[0-9]+');

    Route::post('/users/{id}/balance', function ($id) {
        $u = HemuAdm::find('users', $id);
        $v = Http::validate(Ctx::body(), [
            'amount' => ['type' => 'number', 'min' => 0.01, 'max' => 1e12, 'required' => true], 'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes(), 'required' => true],
            'direction' => ['type' => 'enum', 'values' => ['credit', 'debit'], 'required' => true], 'kind' => ['type' => 'enum', 'values' => ['admin_credit', 'admin_debit', 'bonus', 'refund']],
            'note' => ['type' => 'string', 'max' => 300],
        ]);
        $amt = Money::toUsd($v['amount'], $v['currency']);
        $kind = ($v['kind'] ?? null) ?: ($v['direction'] === 'credit' ? 'admin_credit' : 'admin_debit');
        $r = Wallet::change((int) $u['id'], $v['direction'] === 'credit' ? $amt : -$amt, $kind, ['note' => $v['note'] ?? null, 'adminId' => Ctx::uid(), 'amount' => $v['amount'], 'currency' => $v['currency']]);
        HemuAdm::log("balance.{$v['direction']}", 'user', (int) $u['id'], ['amount' => $v['amount'], 'currency' => $v['currency'], 'usd' => HemuAdm::usd($amt), 'note' => $v['note'] ?? null]);
        return Wallet::view((int) $u['id'], Ctx::$currency, Ctx::$lang) + ['tx_id' => $r['id']];
    })->where('id', '[0-9]+');

    Route::post('/users/{id}/impersonate', function ($id) {
        $u = HemuAdm::find('users', $id);
        if ($u['blocked']) ApiError::fail(409, 'err.invalid_status');
        if ($u['role'] === 'admin' && (int) $u['id'] !== Ctx::uid()) ApiError::fail(403, 'err.forbidden');
        $token = Auth::createSession((int) $u['id'], 3600000);
        HemuAdm::log('user.impersonate', 'user', (int) $u['id']);
        return ['token' => $token];
    })->where('id', '[0-9]+');

    Route::delete('/users/{id}', function ($id) {
        $uid = (int) $id;
        if ($uid === Ctx::uid()) ApiError::fail(409, 'err.invalid_status');
        $u = Db::get('SELECT id, phone, name FROM users WHERE id = ?', $uid);
        if (!$u) ApiError::notFound();
        if (Db::get('SELECT 1 FROM orders WHERE buyer_id = ? OR seller_id = ?', $uid, $uid) || Db::get('SELECT 1 FROM disputes WHERE opened_by = ?', $uid)) ApiError::fail(409, 'err.has_orders');
        $photos = Db::all('SELECT p.path FROM listing_photos p JOIN listings l ON l.id = p.listing_id WHERE l.user_id = ?', $uid);
        Db::run('DELETE FROM users WHERE id = ?', $uid);
        foreach ($photos as $p) Upload::remove($p['path']);
        HemuAdm::log('user.delete', 'user', $uid, ['phone' => $u['phone'], 'name' => $u['name']]);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    // ---------- Kompaniyalar ----------
    Route::get('/companies', function () {
        $q = Ctx::query();
        $where = ['1 = 1'];
        $p = [];
        if (!empty($q['verification']) && $q['verification'] !== 'all') { $where[] = 'c.verification = ?'; $p[] = (string) $q['verification']; }
        if (!empty($q['country'])) { $where[] = 'c.country = ?'; $p[] = strtoupper((string) $q['country']); }
        if (($q['blocked'] ?? null) === '1') $where[] = 'c.blocked = 1';
        if (!empty($q['q'])) { $s = '%' . trim((string) $q['q']) . '%'; $where[] = "(c.name LIKE ? OR COALESCE(c.tin, '') LIKE ? OR u.phone LIKE ?)"; array_push($p, $s, $s, $s); }
        $rows = Db::all("SELECT c.*, u.phone AS owner_phone, u.name AS owner_name, (SELECT COUNT(*) FROM company_documents d WHERE d.company_id = c.id) AS docs,
            (SELECT COUNT(*) FROM listings l WHERE l.company_id = c.id AND l.status = 'active') AS listings
            FROM companies c JOIN users u ON u.id = c.owner_id WHERE " . implode(' AND ', $where) . " ORDER BY (CASE WHEN c.verification = 'pending' THEN 1 ELSE 0 END) DESC, c.id DESC LIMIT 300", $p);
        $forms = [];
        return array_map(function ($c) use (&$forms) {
            $forms[$c['country']] ??= Legal::spec($c['country'], Ctx::$lang)['forms'];
            $fname = null;
            foreach ($forms[$c['country']] as $f) if ($f['code'] === $c['legal_form']) $fname = $f['name'];
            return [
                'id' => (int) $c['id'], 'name' => $c['name'], 'country' => $c['country'], 'city' => $c['city'], 'tin' => $c['tin'], 'reg_number' => $c['reg_number'],
                'legal_form' => $c['legal_form'], 'legal_form_name' => $fname, 'verification' => $c['verification'], 'blocked' => (bool) $c['blocked'],
                'owner' => ['id' => (int) $c['owner_id'], 'phone' => $c['owner_phone'], 'name' => $c['owner_name']], 'docs' => (int) $c['docs'], 'listings' => (int) $c['listings'], 'created_at' => $c['created_at'],
                'documents' => array_map(fn ($d) => ['id' => (int) $d['id'], 'type' => $d['doc_type'], 'type_name' => Legal::docName($d['doc_type'], Ctx::$lang), 'name' => $d['original_name'], 'url' => "/api/v1/files/{$d['path']}"],
                    Db::all('SELECT id, doc_type, path, original_name FROM company_documents WHERE company_id = ?', $c['id'])),
            ];
        }, $rows);
    });

    Route::get('/companies/{id}', fn ($id) => HemuAdm::companyView(HemuAdm::find('companies', $id)))->where('id', '[0-9]+');

    Route::patch('/companies/{id}', function ($id) {
        $c = HemuAdm::find('companies', $id);
        $b = Ctx::body();
        $me = Ctx::$user;
        Ctx::$user = Db::get('SELECT * FROM users WHERE id = ?', $c['owner_id']);
        try { $v = HemuSeller::prepare($b, $c); } finally { Ctx::$user = $me; }
        if (array_key_exists('verification', $b)) {
            if (!in_array($b['verification'], ['none', 'pending', 'verified', 'rejected'], true)) ApiError::fail(422, 'err.validation', ['verification' => 'invalid']);
            $v['verification'] = $b['verification'];
            $v['verified_at'] = $b['verification'] === 'verified' ? Util::now() : null;
        }
        if (!empty($b['owner_phone'])) {
            $nu = Db::get('SELECT id FROM users WHERE phone = ?', HemuAdm::phoneFor($b['owner_phone'], $c['country']));
            if (!$nu) ApiError::fail(404, 'err.no_account');
            if ((int) $nu['id'] !== (int) $c['owner_id']) {
                if (Db::get('SELECT 1 FROM companies WHERE owner_id = ?', $nu['id'])) ApiError::fail(409, 'err.duplicate');
                $v['owner_id'] = (int) $nu['id'];
                Db::run("UPDATE users SET account_type = 'company' WHERE id = ?", $nu['id']);
            }
        }
        Db::update('companies', $c['id'], $v);
        HemuAdm::log('company.update', 'company', (int) $c['id'], array_keys($v));
        return HemuAdm::companyView(HemuAdm::find('companies', $c['id']));
    })->where('id', '[0-9]+');

    Route::post('/companies/{id}/verify', function ($id) {
        $c = HemuAdm::find('companies', $id);
        Db::run("UPDATE companies SET verification = 'verified', verified_at = ?, reject_reason = NULL WHERE id = ?", Util::now(), $c['id']);
        Notify::notify((int) $c['owner_id'], 'company_verified', ['name' => $c['name']], '/profile#p-company');
        HemuAdm::log('company.verify', 'company', (int) $c['id']);
        return ['id' => (int) $c['id'], 'verification' => 'verified'];
    })->where('id', '[0-9]+');

    Route::post('/companies/{id}/reject', function ($id) {
        $c = HemuAdm::find('companies', $id);
        $b = Ctx::body();
        $reason = !empty($b['reason']) ? mb_substr(Util::jsString($b['reason']), 0, 500) : null;
        Db::run("UPDATE companies SET verification = 'rejected', verified_at = NULL, reject_reason = ? WHERE id = ?", $reason, $c['id']);
        Notify::notify((int) $c['owner_id'], 'company_rejected', ['name' => $c['name'], 'reason' => $reason ?: '—'], '/profile#p-company');
        HemuAdm::log('company.reject', 'company', (int) $c['id'], ['reason' => $reason]);
        return ['id' => (int) $c['id'], 'verification' => 'rejected'];
    })->where('id', '[0-9]+');

    Route::post('/companies/{id}/block', function ($id) {
        $c = HemuAdm::find('companies', $id);
        $on = (Ctx::body()['blocked'] ?? null) !== false;
        Db::tx(function () use ($c, $on) {
            Db::run('UPDATE companies SET blocked = ? WHERE id = ?', $on ? 1 : 0, $c['id']);
            if ($on) Db::run("UPDATE listings SET status = 'archived' WHERE company_id = ? AND status IN ('active', 'moderation')", $c['id']);
        });
        HemuAdm::log($on ? 'company.block' : 'company.unblock', 'company', (int) $c['id']);
        return ['id' => (int) $c['id'], 'blocked' => $on];
    })->where('id', '[0-9]+');

    Route::delete('/companies/{id}/documents/{doc}', function ($id, $doc) {
        $d = Db::get('SELECT * FROM company_documents WHERE id = ? AND company_id = ?', (int) $doc, (int) $id);
        if (!$d) ApiError::notFound();
        Db::run('DELETE FROM company_documents WHERE id = ?', $d['id']);
        Upload::remove($d['path']);
        HemuAdm::log('company.doc_delete', 'company', (int) $id, ['doc' => $d['original_name']]);
        return ['ok' => true];
    });

    Route::delete('/companies/{id}', function ($id) {
        $c = HemuAdm::find('companies', $id);
        foreach (Db::all('SELECT path FROM company_documents WHERE company_id = ?', $c['id']) as $d) Upload::remove($d['path']);
        Db::run('DELETE FROM companies WHERE id = ?', $c['id']);
        Db::run("UPDATE users SET account_type = 'client' WHERE id = ? AND account_type = 'company'", $c['owner_id']);
        HemuAdm::log('company.delete', 'company', (int) $c['id'], ['name' => $c['name']]);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    // ---------- E'lonlar ----------
    Route::get('/listings', function () {
        $q = Ctx::query();
        $pg = Http::paging($q, 20);
        $status = (string) (($q['status'] ?? null) ?: 'moderation');
        $where = [];
        $p = [];
        if ($status !== 'all') { $where[] = 'status = ?'; $p[] = $status; }
        if (!empty($q['q'])) { $s = trim((string) $q['q']); if (preg_match('/^\d+$/', $s)) { $where[] = 'id = ?'; $p[] = (int) $s; } else { $where[] = 'title LIKE ?'; $p[] = "%$s%"; } }
        if (!empty($q['user_id'])) { $where[] = 'user_id = ?'; $p[] = (int) $q['user_id']; }
        if (!empty($q['company_id'])) { $where[] = 'company_id = ?'; $p[] = (int) $q['company_id']; }
        if (!empty($q['country'])) { $where[] = 'country = ?'; $p[] = strtoupper((string) $q['country']); }
        if (($q['promoted'] ?? null) === '1') { $where[] = 'promoted_until > ?'; $p[] = Util::now(); }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Db::val("SELECT COUNT(*) FROM listings $w", $p);
        $order = $status === 'moderation' ? "(CASE WHEN tier_until > '" . Util::now() . "' THEN 0 ELSE 1 END), updated_at ASC, id ASC" : 'id DESC';
        $ctx = ['lang' => Ctx::$lang, 'currency' => Ctx::$currency, 'favs' => null];
        $rows = Db::all("SELECT * FROM listings $w ORDER BY $order LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
        return Http::pageResult(array_map(fn ($l) => array_merge(L::detail($l, $ctx), ['status' => $l['status'], 'promoted_until' => $l['promoted_until'], 'user_id' => (int) $l['user_id']]), $rows), $total, $pg);
    });

    Route::post('/listings/{id}/approve', function ($id) {
        $l = HemuAdm::find('listings', $id);
        if (!in_array($l['status'], ['moderation', 'rejected', 'archived'], true)) ApiError::fail(409, 'err.invalid_status');
        HemuListings::activate((int) $l['id']);
        HemuAdm::log('listing.approve', 'listing', (int) $l['id']);
        return ['id' => (int) $l['id'], 'status' => 'active'];
    })->where('id', '[0-9]+');

    Route::post('/listings/{id}/reject', function ($id) {
        $v = Http::validate(Ctx::body(), ['reason' => ['type' => 'string', 'min' => 3, 'max' => 500, 'required' => true]]);
        $l = HemuAdm::find('listings', $id);
        if (!in_array($l['status'], ['moderation', 'active'], true)) ApiError::fail(409, 'err.invalid_status');
        Db::run("UPDATE listings SET status = 'rejected', reject_reason = ? WHERE id = ?", $v['reason'], $l['id']);
        Notify::notify((int) $l['user_id'], 'listing_rejected', ['title' => $l['title'], 'reason' => $v['reason'], 'listing_id' => (int) $l['id']], '/my/listings');
        HemuAdm::log('listing.reject', 'listing', (int) $l['id'], ['reason' => $v['reason']]);
        return ['id' => (int) $l['id'], 'status' => 'rejected'];
    })->where('id', '[0-9]+');

    Route::patch('/listings/{id}', function ($id) {
        $l = HemuAdm::find('listings', $id);
        $v = Http::validate(Ctx::body(), [
            'status' => ['type' => 'enum', 'values' => ['active', 'archived', 'moderation', 'deleted', 'sold', 'draft']], 'title' => ['type' => 'string', 'min' => 3, 'max' => 120],
            'promoted_days' => ['type' => 'int', 'min' => 0, 'max' => 365], 'highlighted_days' => ['type' => 'int', 'min' => 0, 'max' => 365],
            'tier' => ['type' => 'enum', 'values' => ['vip', 'gold', 'premium', 'none']], 'tier_days' => ['type' => 'int', 'min' => 1, 'max' => 365],
        ]);
        $up = [];
        if (!empty($v['title'])) $up['title'] = $v['title'];
        if (array_key_exists('promoted_days', $v)) $up['promoted_until'] = $v['promoted_days'] ? Util::now("+{$v['promoted_days']} days") : null;
        if (array_key_exists('highlighted_days', $v)) $up['highlighted_until'] = $v['highlighted_days'] ? Util::now("+{$v['highlighted_days']} days") : null;
        if (($v['status'] ?? null) === 'active' && $l['status'] !== 'active') HemuListings::activate((int) $l['id']);
        elseif (!empty($v['status'])) { $up['status'] = $v['status']; if ($v['status'] === 'deleted') $up['deleted_at'] = Util::now(); }
        if ($up) Db::update('listings', $l['id'], $up);
        if (($v['tier'] ?? null) === 'none') Db::run('UPDATE listings SET tier = NULL, tier_until = NULL WHERE id = ?', $l['id']);
        elseif (!empty($v['tier'])) Pay::applyTier((int) $l['id'], $v['tier'], (int) (($v['tier_days'] ?? null) ?: Cfg::get("prices.tierDays.{$v['tier']}")));
        HemuAdm::log('listing.update', 'listing', (int) $l['id'], $v);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    Route::delete('/listings/{id}', function ($id) {
        $l = HemuAdm::find('listings', $id);
        if (Db::get('SELECT 1 FROM orders WHERE listing_id = ?', $l['id'])) Db::run("UPDATE listings SET status = 'deleted', deleted_at = ? WHERE id = ?", Util::now(), $l['id']);
        else {
            foreach (Db::all('SELECT path FROM listing_photos WHERE listing_id = ?', $l['id']) as $p) Upload::remove($p['path']);
            Db::run('DELETE FROM listings WHERE id = ?', $l['id']);
        }
        HemuAdm::log('listing.delete', 'listing', (int) $l['id'], ['title' => $l['title']]);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    // ---------- Buyurtmalar ----------
    Route::get('/orders', function () {
        $q = Ctx::query();
        $pg = Http::paging($q, 30);
        $where = ['1 = 1'];
        $p = [];
        if (!empty($q['status'])) { $where[] = 'o.status = ?'; $p[] = (string) $q['status']; }
        if (($q['escrow'] ?? null) === '1') $where[] = 'o.escrow = 1';
        if (!empty($q['q'])) { $s = '%' . trim((string) $q['q']) . '%'; $where[] = '(o.number LIKE ? OR o.title LIKE ? OR b.phone LIKE ? OR s.phone LIKE ?)'; array_push($p, $s, $s, $s, $s); }
        $from = 'FROM orders o JOIN users b ON b.id = o.buyer_id JOIN users s ON s.id = o.seller_id WHERE ' . implode(' AND ', $where);
        $total = (int) Db::val("SELECT COUNT(*) $from", $p);
        $rows = Db::all("SELECT o.*, b.name AS buyer_name, b.phone AS buyer_phone, s.name AS seller_name, s.phone AS seller_phone $from ORDER BY o.id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
        return Http::pageResult(array_map(fn ($o) => [
            'id' => (int) $o['id'], 'number' => $o['number'], 'title' => $o['title'], 'status' => $o['status'], 'total' => Util::num($o['total']), 'currency' => $o['currency'],
            'formatted' => Money::formatAmount(Util::num($o['total']), $o['currency'], Ctx::$lang), 'escrow' => (bool) $o['escrow'], 'escrow_status' => $o['escrow_status'],
            'buyer' => ['id' => (int) $o['buyer_id'], 'name' => $o['buyer_name'], 'phone' => $o['buyer_phone']], 'seller' => ['id' => (int) $o['seller_id'], 'name' => $o['seller_name'], 'phone' => $o['seller_phone']],
            'listing_id' => $o['listing_id'], 'created_at' => $o['created_at'],
        ], $rows), $total, $pg);
    });

    Route::patch('/orders/{id}', function ($id) {
        $o = HemuAdm::find('orders', $id);
        $v = Http::validate(Ctx::body(), ['status' => ['type' => 'enum', 'values' => ['new', 'confirmed', 'shipped', 'delivered', 'completed', 'cancelled'], 'required' => true], 'note' => ['type' => 'string', 'max' => 500]]);
        Db::run('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?', $v['status'], Util::now(), $o['id']);
        Db::insert('order_events', ['order_id' => $o['id'], 'status' => $v['status'], 'actor_id' => Ctx::uid(), 'note' => trim('admin: ' . ($v['note'] ?? ''))]);
        foreach ([(int) $o['buyer_id'], (int) $o['seller_id']] as $uid) Notify::notify($uid, 'order_status', ['number' => $o['number'], 'status_key' => "os.{$v['status']}", 'order_id' => (int) $o['id']], '/my/orders');
        HemuAdm::log('order.status', 'order', (int) $o['id'], ['from' => $o['status'], 'to' => $v['status']]);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    // ---------- To'lovlar ----------
    Route::post('/payments/{id}/mark-paid', function ($id) {
        $p = HemuAdm::find('payments', $id);
        if ($p['status'] === 'paid') ApiError::fail(409, 'err.invalid_status');
        Db::run("UPDATE payments SET status = 'pending' WHERE id = ?", $p['id']);
        Pay::markPaid((int) $p['id'], 'admin-' . Ctx::uid());
        HemuAdm::log('payment.mark_paid', 'payment', (int) $p['id'], ['amount' => Util::num($p['amount']), 'currency' => $p['currency']]);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    Route::post('/payments/{id}/reject', function ($id) {
        $p = HemuAdm::find('payments', $id);
        if ($p['status'] !== 'pending') ApiError::fail(409, 'err.invalid_status');
        $v = Http::validate(Ctx::body(), ['reason' => ['type' => 'string', 'max' => 300]]);
        $meta = Http::parseJson($p['meta'], []) ?: [];
        $meta['reject_reason'] = ($v['reason'] ?? null) ?: '';
        Db::run("UPDATE payments SET status = 'cancelled', meta = ? WHERE id = ?", Db::json($meta), $p['id']);
        Notify::notify((int) $p['user_id'], 'payment_rejected', ['purpose_key' => "pp.{$p['purpose']}", 'reason' => ($v['reason'] ?? null) ?: '—', 'payment_id' => (int) $p['id']], "/payments/{$p['id']}");
        HemuAdm::log('payment.reject', 'payment', (int) $p['id'], ['reason' => $v['reason'] ?? null]);
        return ['ok' => true];
    })->where('id', '[0-9]+');

    require __DIR__ . '/admin2.inc';
});

// ---------- Himoyalangan fayllar (kompaniya hujjatlari, chat ilovalari, so'rov fayllari) ----------
Route::get('/files/docs/{name}', function (string $name) {
    $me = Auth::requireAuth();
    $name = basename($name);
    $rel = "docs/$name";
    $ok = $me['role'] === 'admin'
        || Db::get('SELECT 1 FROM company_documents d JOIN companies c ON c.id = d.company_id WHERE d.path = ? AND c.owner_id = ?', $rel, $me['id'])
        || Db::get('SELECT 1 FROM messages m JOIN conversations c ON c.id = m.conversation_id WHERE m.attachment = ? AND (c.buyer_id = ? OR c.seller_id = ?)', $rel, $me['id'], $me['id'])
        || Db::get("SELECT 1 FROM requests WHERE attachment = ? AND (status = 'open' OR user_id = ?)", $rel, $me['id']);
    if (!$ok) ApiError::forbidden();
    $full = rtrim(Cfg::get('uploadDir'), '/') . "/docs/$name";
    if (!is_file($full)) ApiError::notFound();
    $inline = (Ctx::query()['inline'] ?? null) === '1' && $me['role'] === 'admin';
    return response()->file($full, ['Content-Disposition' => ($inline ? 'inline' : 'attachment')]);
});
