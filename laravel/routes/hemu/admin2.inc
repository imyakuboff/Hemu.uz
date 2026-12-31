<?php

// admin.php davomi (Route::prefix('admin') guruhi ichida yuklanadi)
use App\Hemu\{ApiError, Banners, Cfg, Ctx, Db, Geo, Http, I18n, Images, Listings as L, Mail, Metrics, Money, Notify, Pages, Payments as Pay, Settings, Sms, Stream, Telegram, Upload, Users, Util, Wallet, WebPush};
use Illuminate\Support\Facades\Route;

Route::post('/payments/{id}/refund', function ($id) {
    $p = HemuAdm::find('payments', $id);
    if ($p['status'] !== 'paid') ApiError::fail(409, 'err.invalid_status');
    $toWallet = (Ctx::body()['to_wallet'] ?? null) !== false;
    Db::tx(function () use ($p, $toWallet) {
        Db::run("UPDATE payments SET status = 'refunded' WHERE id = ?", $p['id']);
        if ($p['purpose'] === 'promo') HemuAdm::revertPromotion($p);
        if ($toWallet) Wallet::change((int) $p['user_id'], Money::toUsd(Util::num($p['amount']), $p['currency']), 'refund', ['paymentId' => (int) $p['id'], 'adminId' => Ctx::uid(), 'note' => "#{$p['id']}", 'amount' => Util::num($p['amount']), 'currency' => $p['currency']]);
    });
    HemuAdm::log('payment.refund', 'payment', (int) $p['id'], ['amount' => Util::num($p['amount']), 'currency' => $p['currency'], 'to_wallet' => $toWallet]);
    return ['ok' => true];
})->where('id', '[0-9]+');

Route::get('/wallet', function () {
    $q = Ctx::query();
    $pg = Http::paging($q, 50);
    $uid = !empty($q['user_id']) ? (int) $q['user_id'] : null;
    $w = $uid ? 'WHERE w.user_id = ?' : '';
    $p = $uid ? [$uid] : [];
    $total = (int) Db::val("SELECT COUNT(*) FROM wallet_tx w $w", $p);
    $rows = Db::all("SELECT w.*, u.name AS user_name, u.phone AS user_phone, a.name AS admin_name FROM wallet_tx w JOIN users u ON u.id = w.user_id LEFT JOIN users a ON a.id = w.admin_id $w ORDER BY w.id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult(array_map(fn ($x) => HemuPlatform::txView($x) + ['user' => ['id' => (int) $x['user_id'], 'name' => $x['user_name'], 'phone' => $x['user_phone']], 'admin' => $x['admin_name']], $rows), $total, $pg);
});

// ---------- Xabar tarqatish ----------
final class HemuBroadcast
{
    public static function rules(): array
    {
        return [
            'role' => ['type' => 'enum', 'values' => ['user', 'admin']], 'account_type' => ['type' => 'enum', 'values' => Users::ACCOUNT_TYPES],
            'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())], 'lang' => ['type' => 'enum', 'values' => I18n::langs()],
            'verified_companies' => ['type' => 'bool'], 'active_days' => ['type' => 'int', 'min' => 1, 'max' => 3650], 'user_ids' => ['type' => 'array', 'max' => 1000], 'with_push' => ['type' => 'bool'],
        ];
    }

    public static function query(array $a): array
    {
        $w = ['u.blocked = 0'];
        $p = [];
        foreach (['role', 'account_type', 'country', 'lang'] as $k) if (!empty($a[$k])) { $w[] = "u.$k = ?"; $p[] = $a[$k]; }
        if (!empty($a['verified_companies'])) $w[] = "EXISTS (SELECT 1 FROM companies c WHERE c.owner_id = u.id AND c.verification = 'verified')";
        if (!empty($a['active_days'])) { $w[] = 'u.last_seen_at > ?'; $p[] = Util::now("-{$a['active_days']} days"); }
        if (!empty($a['with_push'])) $w[] = 'EXISTS (SELECT 1 FROM push_subscriptions s WHERE s.user_id = u.id)';
        $ids = array_values(array_filter(array_map(fn ($x) => is_numeric($x) && floor($x) == $x ? (int) $x : null, $a['user_ids'] ?? []), fn ($x) => $x !== null));
        if ($ids) { $w[] = 'u.id IN (' . Db::in($ids) . ')'; array_push($p, ...$ids); }
        return ['sql' => 'FROM users u WHERE ' . implode(' AND ', $w), 'params' => $p];
    }
}

Route::post('/broadcast/preview', function () {
    $b = Ctx::body();
    $a = Http::validate(is_array($b['audience'] ?? null) ? $b['audience'] : [], HemuBroadcast::rules(), true);
    $q = HemuBroadcast::query($a);
    return [
        'recipients' => (int) Db::val("SELECT COUNT(*) {$q['sql']}", $q['params']),
        'with_push' => (int) Db::val("SELECT COUNT(*) {$q['sql']} AND EXISTS (SELECT 1 FROM push_subscriptions s WHERE s.user_id = u.id)", $q['params']),
        'with_telegram' => (int) Db::val("SELECT COUNT(*) {$q['sql']} AND EXISTS (SELECT 1 FROM telegram_links t WHERE t.user_id = u.id)", $q['params']),
    ];
});

Route::post('/broadcast', function () {
    $b = Ctx::body();
    $v = Http::validate($b, ['title' => ['type' => 'string', 'min' => 2, 'max' => 120, 'required' => true], 'body' => ['type' => 'string', 'min' => 2, 'max' => 1000, 'required' => true], 'link' => ['type' => 'string', 'max' => 300]]);
    $link = ($v['link'] ?? null) ?: null;
    if ($link && !preg_match('#^/(?!/)#', $link) && !preg_match('#^https://#', $link)) ApiError::fail(422, 'err.validation', ['link' => 'invalid']);
    $a = Http::validate(is_array($b['audience'] ?? null) ? $b['audience'] : [], HemuBroadcast::rules(), true);
    $c = is_array($b['channels'] ?? null) ? $b['channels'] : [];
    $ch = ['inapp' => ($c['inapp'] ?? null) !== false, 'push' => ($c['push'] ?? null) !== false, 'telegram' => (bool) ($c['telegram'] ?? false)];
    $q = HemuBroadcast::query($a);
    $users = array_map(fn ($r) => (int) $r['id'], Db::all("SELECT u.id {$q['sql']}", $q['params']));
    if (!$users) ApiError::fail(422, 'err.validation', ['audience' => 'empty']);
    $bid = Db::insert('broadcasts', ['admin_id' => Ctx::uid(), 'title' => $v['title'], 'body' => $v['body'], 'link' => $link, 'audience' => $a ?: (object) [], 'channels' => $ch, 'recipients' => count($users)]);
    $params = ['title' => $v['title'], 'body' => $v['body']];
    if ($ch['inapp']) Db::tx(function () use ($users, $params, $link) {
        foreach ($users as $uid) {
            $nid = Db::insert('notifications', ['user_id' => $uid, 'type' => 'broadcast', 'params' => $params, 'link' => $link]);
            Stream::push($uid, 'notification', ['id' => $nid, 'type' => 'broadcast', 'params' => $params, 'link' => $link]);
        }
    });
    $tg = 0;
    $ps = 0;
    if ($ch['telegram']) foreach ($users as $uid) { try { if (Telegram::sendToUser($uid, "{$v['title']}\n\n{$v['body']}", $link)) $tg++; } catch (\Throwable $e) {} }
    if ($ch['push']) foreach ($users as $uid) $ps += WebPush::sendToUser($uid, ['title' => $v['title'], 'body' => $v['body'], 'link' => $link]);
    Db::run('UPDATE broadcasts SET push_sent = ?, telegram_sent = ? WHERE id = ?', $ps, $tg, $bid);
    HemuAdm::log('broadcast.send', 'broadcast', $bid, ['recipients' => count($users), 'channels' => $ch]);
    return response()->json(['id' => $bid, 'recipients' => count($users), 'push_sent' => $ps, 'telegram_sent' => $tg], 201);
});

Route::get('/broadcasts', fn () => array_map(fn ($b) => array_merge($b, ['audience' => Http::parseJson($b['audience'], []) ?: (object) [], 'channels' => Http::parseJson($b['channels'], []) ?: (object) []]),
    Db::all('SELECT b.*, u.name AS admin_name FROM broadcasts b LEFT JOIN users u ON u.id = b.admin_id ORDER BY b.id DESC LIMIT 100')));

// ---------- Server ----------
Route::get('/system', function () {
    $snap = Metrics::snapshot();
    $driver = Db::driver();
    $names = match ($driver) {
        'sqlite' => array_column(Db::all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"), 'name'),
        'pgsql' => array_column(Db::all("SELECT tablename AS name FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"), 'name'),
        default => array_column(Db::all('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name'), 'name'),
    };
    $q = fn ($n) => $driver === 'mysql' ? "`$n`" : "\"$n\"";
    return $snap + [
        'tables' => array_map(fn ($n) => ['name' => $n, 'rows' => (int) Db::val('SELECT COUNT(*) FROM ' . $q($n))], $names),
        'sse_clients' => null,
        'config' => [
            'env' => Cfg::get('env'), 'site_url' => Cfg::get('siteUrl'), 'payments_dev' => Cfg::get('paymentsDev'), 'otp_dev_echo' => Cfg::get('otpDevEcho'),
            'sms_provider' => Cfg::get('smsProvider'), 'telegram' => (bool) Cfg::get('telegramToken'), 'click' => (bool) Cfg::get('click.serviceId'), 'payme' => (bool) Cfg::get('payme.merchantId'),
            'db' => $driver,
        ],
    ];
});

Route::get('/system/backup', function () {
    HemuAdm::log('system.backup');
    $name = 'hemu-' . gmdate('Y-m-d');
    if (Db::driver() === 'sqlite') {
        $tmp = sys_get_temp_dir() . '/hemu-backup-' . Util::ms() . '.db';
        Db::run("VACUUM INTO '" . str_replace("'", "''", $tmp) . "'");
        return response()->download($tmp, "$name.db")->deleteFileAfterSend();
    }
    // PostgreSQL/MySQL: JSON eksport (pg_dump serverda alohida cron bilan)
    return response()->streamDownload(function () {
        $driver = Db::driver();
        $names = $driver === 'pgsql' ? array_column(Db::all("SELECT tablename AS name FROM pg_tables WHERE schemaname = 'public'"), 'name') : array_column(Db::all('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()'), 'name');
        echo '{';
        foreach (array_values($names) as $i => $n) {
            echo ($i ? ',' : '') . json_encode($n) . ':[';
            $first = true;
            foreach (\Illuminate\Support\Facades\DB::table($n)->cursor() as $row) { echo ($first ? '' : ',') . json_encode($row, JSON_UNESCAPED_UNICODE); $first = false; }
            echo ']';
        }
        echo '}';
    }, "$name.json");
});

Route::post('/system/cleanup', function () {
    $out = [
        'sessions' => Db::run('DELETE FROM sessions WHERE expires_at < ?', Util::iso()),
        'otp' => Db::run('DELETE FROM otp_codes WHERE expires_at < ?', Util::ms()),
        'view_log' => Db::run('DELETE FROM listing_view_log WHERE day < ?', Util::today('-2 days')),
    ];
    if (Db::driver() === 'sqlite') Db::run('PRAGMA wal_checkpoint(TRUNCATE)');
    HemuAdm::log('system.cleanup', null, null, $out);
    return $out;
});

// ---------- Sozlamalar ----------
Route::get('/settings', fn () => Settings::all());
Route::put('/settings', function () {
    $changed = Settings::update(Ctx::body());
    if ($changed) HemuAdm::log('settings.update', null, null, $changed);
    return ['changed' => $changed ?: (object) [], 'items' => Settings::all()];
});

// ---------- VIP / GOLD / PREMIUM ----------
Route::get('/tiers', function () {
    $pc = Cfg::get('prices.promoCurrency');
    $sold = function (string $pkg) {
        $n = 0;
        foreach (Db::all("SELECT meta FROM payments WHERE purpose = 'promo' AND status = 'paid' AND paid_at > ?", Util::now('-30 days')) as $p) if (((Http::parseJson($p['meta'], []) ?: [])['package'] ?? null) === $pkg) $n++;
        return $n;
    };
    $items = array_map(fn ($tr) => [
        'id' => $tr, 'price' => Cfg::get("prices.tier.$tr"), 'price_usd' => Cfg::get("prices.tier.$tr"),
        'price_uzs' => Money::roundNice(Money::convert(Cfg::get("prices.tier.$tr"), $pc, 'UZS'), 'UZS'), 'days' => Cfg::get("prices.tierDays.$tr"),
        'active' => (int) Db::val("SELECT COUNT(*) FROM listings WHERE status = 'active' AND tier = ? AND tier_until > ?", $tr, Util::now()), 'sold_30d' => $sold($tr),
    ], Pay::TIERS);
    $listings = L::cardsByIds("SELECT l.* FROM listings l WHERE l.tier_until > ? AND l.status = 'active' ORDER BY CASE l.tier WHEN 'vip' THEN 1 WHEN 'gold' THEN 2 ELSE 3 END, l.tier_until LIMIT 200", [Util::now()], ['lang' => Ctx::$lang, 'currency' => Ctx::$currency, 'favs' => null]);
    $tops = array_map(fn ($p) => ['id' => $p, 'price' => Cfg::get("prices.promo.$p"), 'price_usd' => Cfg::get("prices.promo.$p"), 'price_uzs' => Money::roundNice(Money::convert(Cfg::get("prices.promo.$p"), $pc, 'UZS'), 'UZS'), 'sold_30d' => $sold($p)], ['top', 'highlight', 'combo']);
    return ['items' => $items, 'tops' => $tops, 'currency' => $pc, 'currencies' => Geo::currencyCodes(), 'promo_days' => Cfg::get('prices.promoDays'), 'listings' => $listings, 'uzs_rate' => Pay::priceIn(1, 'UZS'), 'rates' => Money::getRates()];
});

Route::put('/tiers', function () {
    $b = Ctx::body();
    $body = [];
    foreach (Pay::TIERS as $tr) {
        $x = $b[$tr] ?? null;
        if (!is_array($x)) continue;
        $pr = $x['price'] ?? ($x['price_usd'] ?? null);
        if ($pr !== null) $body["prices.tier.$tr"] = $pr;
        if (array_key_exists('days', $x)) $body["prices.tierDays.$tr"] = $x['days'];
    }
    foreach (['top', 'highlight', 'combo'] as $p) { $pr = $b[$p]['price'] ?? ($b[$p]['price_usd'] ?? null); if ($pr !== null) $body["prices.promo.$p"] = $pr; }
    if (array_key_exists('currency', $b)) $body['prices.promoCurrency'] = $b['currency'];
    if (array_key_exists('promo_days', $b)) $body['prices.promoDays'] = $b['promo_days'];
    $changed = Settings::update($body);
    if ($changed) HemuAdm::log('tiers.update', null, null, $changed);
    return ['changed' => $changed ?: (object) []];
});

// ---------- Matnli sahifalar ----------
Route::get('/pages', fn () => ['pages' => Pages::all(), 'legal' => Settings::all('/^(legalName|legalTin|legalAddress|supportPhone|supportEmail|supportTelegram)$/')]);
Route::put('/pages', function () {
    $v = Http::validate(Ctx::body(), ['key' => ['type' => 'enum', 'values' => Pages::KEYS, 'required' => true], 'lang' => ['type' => 'enum', 'values' => Pages::LANGS, 'required' => true], 'text' => ['type' => 'string', 'max' => 60000]]);
    Pages::save($v['key'], $v['lang'], $v['text'] ?? '');
    HemuAdm::log('pages.update', null, null, ['key' => $v['key'], 'lang' => $v['lang']]);
    return ['ok' => true];
});
Route::put('/pages/legal', function () {
    $b = Ctx::body();
    $body = array_intersect_key($b, array_flip(['legalName', 'legalTin', 'legalAddress', 'supportPhone', 'supportEmail', 'supportTelegram']));
    $changed = Settings::update($body);
    if ($changed) HemuAdm::log('settings.update', null, null, $changed);
    return ['changed' => $changed ?: (object) []];
});

// ---------- Murojaatlar ----------
Route::get('/support', function () {
    $q = Ctx::query();
    $status = in_array($q['status'] ?? null, ['new', 'answered', 'closed', 'all'], true) ? $q['status'] : 'new';
    $pg = Http::paging($q, 30);
    $w = $status === 'all' ? '' : 'WHERE t.status = ?';
    $p = $status === 'all' ? [] : [$status];
    $total = (int) Db::val("SELECT COUNT(*) FROM support_tickets t $w", $p);
    $rows = Db::all("SELECT t.*, u.name AS user_name, u.phone AS user_phone, a.name AS replied_name FROM support_tickets t LEFT JOIN users u ON u.id = t.user_id LEFT JOIN users a ON a.id = t.replied_by $w ORDER BY t.id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult($rows, $total, $pg) + ['counts' => HemuAdm::obj(HemuAdm::kv('SELECT status AS k, COUNT(*) AS n FROM support_tickets GROUP BY status'))];
});
Route::patch('/support/{id}', function ($id) {
    $tk = HemuAdm::find('support_tickets', $id);
    $v = Http::validate(Ctx::body(), ['status' => ['type' => 'enum', 'values' => ['new', 'answered', 'closed']], 'reply' => ['type' => 'string', 'min' => 2, 'max' => 3000], 'sms' => ['type' => 'bool']]);
    $up = [];
    if (!empty($v['reply'])) $up = ['reply' => $v['reply'], 'replied_by' => Ctx::uid(), 'replied_at' => Util::now(), 'status' => ($v['status'] ?? null) ?: 'answered'];
    elseif (!empty($v['status'])) $up['status'] = $v['status'];
    if ($up) Db::update('support_tickets', $tk['id'], $up);
    $sms = null;
    if (!empty($v['reply'])) {
        if ($tk['user_id']) Notify::notify((int) $tk['user_id'], 'support_reply', ['text' => mb_substr($v['reply'], 0, 300)], '/contact');
        if (!empty($v['sms']) && $tk['phone']) { try { Sms::send($tk['phone'], mb_substr("HEMU.UZ: {$v['reply']}", 0, 600)); $sms = true; } catch (\Throwable $e) { $sms = $e->getMessage(); } }
    }
    HemuAdm::log('support.update', 'support', (int) $tk['id'], ['status' => $up['status'] ?? null, 'replied' => !empty($v['reply'])]);
    return ['ok' => true, 'sms' => $sms];
})->where('id', '[0-9]+');

// ---------- Integratsiyalar ----------
final class HemuIntegr
{
    const KEYS = '/^(siteUrl|otpDevEcho|otpTestRegistration|adminTwoFactor|backupTelegram|smsProvider|eskiz\.|mailProvider|smtp\.|paymentsDev|click\.|payme\.|mapProvider|yandexMapsKey|googleVerification|yandexVerification)/';

    public static function view(): array
    {
        $base = Cfg::get('siteUrl') . '/api/v1';
        return [
            'items' => Settings::all(self::KEYS),
            'status' => [
                'sms' => Cfg::get('smsProvider') === 'eskiz' ? (bool) (Cfg::get('eskiz.email') && Cfg::get('eskiz.password')) : false,
                'mail' => Mail::enabled(), 'click' => Pay::clickReady(), 'payme' => Pay::paymeReady(),
                'https' => str_starts_with(Cfg::get('siteUrl'), 'https://'),
                'maps' => Cfg::get('mapProvider') === 'yandex' ? (bool) Cfg::get('yandexMapsKey') : true,
            ],
            'callbacks' => ['click_prepare' => "$base/pay/click/prepare", 'click_complete' => "$base/pay/click/complete", 'payme' => "$base/pay/payme"],
            'sms_log' => Db::all('SELECT * FROM sms_log ORDER BY id DESC LIMIT 15'),
        ];
    }
}
Route::get('/integrations', fn () => HemuIntegr::view());
Route::put('/integrations', function () {
    $body = array_filter(Ctx::body(), fn ($k) => preg_match(HemuIntegr::KEYS, $k), ARRAY_FILTER_USE_KEY);
    foreach (['googleVerification', 'yandexVerification'] as $k) {
        if (is_string($body[$k] ?? null)) $body[$k] = preg_replace('/[^A-Za-z0-9_\-]/', '', trim(preg_match('/content=["\']([^"\']+)["\']/', $body[$k], $m) ? $m[1] : $body[$k]));
    }
    if (array_key_exists('siteUrl', $body)) {
        $body['siteUrl'] = rtrim(trim(Util::jsString($body['siteUrl'])), '/');
        if ($body['siteUrl'] && !preg_match('#^https?://[^\s/]+#', $body['siteUrl'])) ApiError::fail(422, 'err.validation', ['siteUrl' => 'invalid']);
        if (!$body['siteUrl']) unset($body['siteUrl']);
    }
    $changed = Settings::update($body);
    if ($changed) HemuAdm::log('integrations.update', null, null, $changed);
    return ['changed' => $changed ?: (object) []] + HemuIntegr::view();
});
Route::post('/integrations/sms-test', function () {
    $v = Http::validate(Ctx::body(), ['phone' => ['type' => 'string', 'min' => 7, 'max' => 30, 'required' => true], 'text' => ['type' => 'string', 'max' => 300]]);
    $n = Geo::normalizePhone($v['phone'], 'UZ');
    if (!$n) ApiError::fail(422, 'err.validation', ['phone' => 'invalid']);
    try { $r = Sms::send($n['e164'], ($v['text'] ?? null) ?: 'HEMU.UZ: test SMS'); return ['ok' => true, 'provider' => $r['provider']]; } catch (\Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
});
Route::post('/integrations/mail-test', function () {
    $v = Http::validate(Ctx::body(), ['email' => ['type' => 'string', 'min' => 5, 'max' => 120, 'required' => true, 'pattern' => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u']]);
    try { $r = Mail::send(['to' => trim($v['email'])] + Mail::codeEmail(Ctx::$lang, '123456')); return ['ok' => true, 'provider' => $r['provider']]; } catch (\Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
});
Route::get('/integrations/sms-balance', function () {
    try { return ['ok' => true, 'balance' => Sms::balance()]; } catch (\Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
});

// ---------- Bannerlar ----------
Route::get('/banners', function () {
    $stats = [];
    foreach (Db::all('SELECT uid, SUM(views) AS views, SUM(clicks) AS clicks FROM banner_stats WHERE day >= ? GROUP BY uid', Util::today('-30 days')) as $x) $stats[$x['uid']] = ['views' => (int) $x['views'], 'clicks' => (int) $x['clicks']];
    return ['items' => Banners::all(), 'themes' => Banners::THEMES, 'max' => Banners::MAX, 'stats' => $stats ?: (object) []];
});
Route::put('/banners', function () {
    $before = Banners::all();
    $items = Banners::save(Ctx::body()['items'] ?? null);
    foreach ($before as $b) if (str_starts_with((string) ($b['image'] ?? ''), '/uploads/banners/') && !array_filter($items, fn ($x) => $x['image'] === $b['image'])) Upload::remove(substr($b['image'], 9));
    HemuAdm::log('banners.update', null, null, ['count' => count($items), 'active' => count(array_filter($items, fn ($x) => $x['active']))]);
    return ['items' => $items];
});
Route::post('/banners/image', function () {
    $f = Upload::take('image', 'banners', Upload::IMAGE, 1);
    if (!$f) ApiError::fail(422, 'err.validation', ['image' => 'required']);
    $f = Images::optimize($f, 'banners')[0];
    return response()->json(['url' => "/uploads/banners/{$f['filename']}"], 201);
});

// ---------- Jurnal ----------
Route::get('/log', function () {
    $q = Ctx::query();
    $pg = Http::paging($q, 50);
    $w = [];
    $p = [];
    if (!empty($q['action'])) { $w[] = 'l.action LIKE ?'; $p[] = $q['action'] . '%'; }
    if (!empty($q['target_type'])) { $w[] = 'l.target_type = ?'; $p[] = (string) $q['target_type']; }
    if (!empty($q['target_id'])) { $w[] = 'l.target_id = ?'; $p[] = (int) $q['target_id']; }
    $ws = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $total = (int) Db::val("SELECT COUNT(*) FROM admin_log l $ws", $p);
    $rows = Db::all("SELECT l.*, u.name AS admin_name, u.phone AS admin_phone FROM admin_log l LEFT JOIN users u ON u.id = l.admin_id $ws ORDER BY l.id DESC LIMIT ? OFFSET ?", $p, $pg['perPage'], $pg['offset']);
    return Http::pageResult(array_map(fn ($x) => array_merge($x, ['details' => Http::parseJson($x['details'], $x['details'])]), $rows), $total, $pg);
});

// ---------- Valyuta kurslari ----------
Route::put('/rates', function () {
    $b = Ctx::body();
    $bad = [];
    foreach ($b as $k => $v) if (!in_array($k, Geo::currencyCodes(), true) || $k === 'USD' || !(is_numeric($v) && $v > 0)) $bad[$k] = 'invalid';
    if ($bad) ApiError::fail(422, 'err.validation', $bad);
    Db::tx(function () use ($b) { foreach ($b as $k => $v) Money::setRate($k, (float) $v, 'admin'); });
    Money::recomputeUsdPrices();
    HemuAdm::log('rates.update', null, null, $b);
    return Money::getRates();
});
Route::post('/rates/sync', function () {
    try {
        $up = Money::syncFromCbu();
        HemuAdm::log('rates.sync', null, null, ['updated' => $up]);
        return ['updated' => $up];
    } catch (\Throwable $e) {
        ApiError::fail(502, 'err.server', ['source' => Cfg::get('ratesUrl'), 'error' => $e->getMessage()]);
    }
});
