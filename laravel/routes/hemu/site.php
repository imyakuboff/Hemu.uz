<?php

// src/routes/site.js — matnli sahifalar, murojaatlar, banner statistikasi, narxlar, sotuvchilar reytingi
use App\Hemu\{ApiError, Auth, Banners, Categories, Cfg, Ctx, Db, Files, Geo, Http, Money, Notify, Pages, Util};
use Illuminate\Support\Facades\Route;

Route::get('/pages/{key}', function ($key) {
    $p = Pages::get((string) $key, Ctx::$lang);
    if (!$p) ApiError::notFound();
    return $p;
});

Route::post('/support', function () {
    Auth::rateLimit('support', 600000, 5);
    $u = Ctx::$user;
    $v = Http::validate(Ctx::body(), [
        'name' => ['type' => 'string', 'min' => 2, 'max' => 80, 'required' => !$u], 'phone' => ['type' => 'string', 'max' => 30, 'required' => !$u],
        'topic' => ['type' => 'enum', 'values' => ['question', 'payment', 'listing', 'complaint', 'ads', 'other']], 'message' => ['type' => 'string', 'min' => 10, 'max' => 3000, 'required' => true],
    ]);
    $phone = $u['phone'] ?? null;
    if (!empty($v['phone'])) {
        $n = Geo::normalizePhone($v['phone'], ($u['country'] ?? null) ?: Cfg::get('defaultCountry'));
        if (!$n) ApiError::fail(422, 'err.validation', ['phone' => 'invalid']);
        $phone = $n['e164'];
    }
    $name = ($v['name'] ?? null) ?: ($u['name'] ?? null);
    $id = Db::insert('support_tickets', ['user_id' => $u['id'] ?? null, 'name' => $name, 'phone' => $phone, 'topic' => ($v['topic'] ?? null) ?: 'other', 'message' => $v['message']]);
    foreach (Db::all("SELECT id FROM users WHERE role IN ('admin', 'moderator') AND blocked = 0") as $a) {
        Notify::notify((int) $a['id'], 'support_new', ['name' => $name ?: ($phone ?: ''), 'text' => mb_substr($v['message'], 0, 120)], "/admin/support?id=$id");
    }
    return response()->json(['id' => $id, 'status' => 'new'], 201);
});

Route::get('/me/support', fn () => Db::all('SELECT id, topic, message, status, reply, replied_at, created_at FROM support_tickets WHERE user_id = ? ORDER BY id DESC LIMIT 50', Auth::requireAuth()['id']));

Route::post('/banners/track', function () {
    Auth::rateLimit('bntrack', 60000, 60);
    $known = array_flip(array_column(Banners::all(), 'uid'));
    $day = gmdate('Y-m-d');
    $up = function ($uid, $col) use ($known, $day) {
        if (!isset($known[$uid])) return;
        if (!Db::run("UPDATE banner_stats SET $col = $col + 1 WHERE uid = ? AND day = ?", $uid, $day)) Db::insertOrIgnore('banner_stats', ['uid' => $uid, 'day' => $day, $col => 1]);
    };
    $b = Ctx::body();
    foreach (array_slice(array_values(array_unique(array_map([Util::class, 'jsString'], is_array($b['views'] ?? null) ? $b['views'] : []))), 0, 10) as $uid) $up($uid, 'views');
    if (!empty($b['click'])) $up(Util::jsString($b['click']), 'clicks');
    return ['ok' => true];
});

Route::get('/market/prices', function () {
    $q = Ctx::query();
    $w = ["l.status = 'active'", 'l.price_usd > 0', "COALESCE(l.brand, '') != ''", "COALESCE(l.model, '') != ''"];
    $p = [];
    $cat = !empty($q['category']) ? Categories::find($q['category']) : null;
    if ($cat) { $w[] = $cat['parent_id'] ? 'l.subcategory_id = ?' : 'l.category_id = ?'; $p[] = $cat['id']; }
    if (!empty($q['country'])) { $w[] = 'l.country = ?'; $p[] = strtoupper((string) $q['country']); }
    if (in_array($q['deal_type'] ?? null, ['sale', 'rent'], true)) { $w[] = 'l.deal_type = ?'; $p[] = $q['deal_type']; } else $w[] = "l.deal_type = 'sale'";
    if (!empty($q['q'])) { $s = '%' . trim((string) $q['q']) . '%'; $w[] = '(l.brand LIKE ? OR l.model LIKE ? OR ' . (Db::driver() === 'mysql' ? "CONCAT(l.brand, ' ', l.model)" : "(l.brand || ' ' || l.model)") . ' LIKE ?)'; array_push($p, $s, $s, $s); }
    $rows = Db::all('SELECT MIN(l.brand) AS brand, MIN(l.model) AS model, MIN(l.subcategory_id) AS sub, COUNT(*) AS n, AVG(l.price_usd) AS avg, MIN(l.price_usd) AS min, MAX(l.price_usd) AS max, MIN(l.year) AS year_min, MAX(l.year) AS year_max
        FROM listings l WHERE ' . implode(' AND ', $w) . ' GROUP BY LOWER(l.brand), LOWER(l.model) ORDER BY n DESC, avg DESC LIMIT 100', $p);
    $cur = Ctx::$currency;
    $fmt = fn ($usd) => Money::formatAmount(Money::roundNice(Money::fromUsd((float) $usd, $cur), $cur), $cur, Ctx::$lang);
    $trend = function ($brand, $model) {
        $d = [];
        foreach (Db::all("SELECT id, price_usd FROM listings WHERE status = 'active' AND price_usd > 0 AND LOWER(brand) = LOWER(?) AND LOWER(model) = LOWER(?)", $brand, $model) as $l) {
            $h = Db::get('SELECT price, currency FROM price_history WHERE listing_id = ? ORDER BY changed_at, id LIMIT 1', $l['id']);
            $first = $h ? Money::toUsd((float) $h['price'], $h['currency']) : 0;
            if ($first > 0) $d[] = ($l['price_usd'] - $first) / $first;
        }
        return $d ? Util::num(Money::jsRound(array_sum($d) / count($d) * 1000) / 10) : null;
    };
    return ['currency' => $cur, 'items' => array_map(fn ($x) => [
        'brand' => $x['brand'], 'model' => $x['model'], 'count' => (int) $x['n'], 'subcategory' => Categories::brief(Categories::byId($x['sub']), Ctx::$lang),
        'avg' => $fmt($x['avg']), 'min' => $fmt($x['min']), 'max' => $fmt($x['max']), 'avg_usd' => (int) Money::jsRound($x['avg']),
        'years' => $x['year_min'] ? ((int) $x['year_min'] === (int) $x['year_max'] ? (string) $x['year_min'] : "{$x['year_min']}–{$x['year_max']}") : null,
        'trend_pct' => $trend($x['brand'], $x['model']),
    ], $rows)];
});

Route::get('/market/sellers', function () {
    $q = Ctx::query();
    $w = ['c.blocked = 0'];
    $p = [];
    if (!empty($q['country'])) { $w[] = 'c.country = ?'; $p[] = strtoupper((string) $q['country']); }
    if (($q['verified'] ?? null) === '1') $w[] = "c.verification = 'verified'";
    $sort = ['rating' => 'c.rating_avg DESC, c.rating_count DESC, active DESC', 'reviews' => 'c.rating_count DESC, c.rating_avg DESC', 'listings' => 'active DESC, c.rating_avg DESC', 'deals' => 'deals DESC, c.rating_avg DESC'][$q['sort'] ?? ''] ?? 'c.rating_avg DESC, c.rating_count DESC, active DESC';
    $rows = Db::all("SELECT c.*, (SELECT COUNT(*) FROM listings WHERE company_id = c.id AND status = 'active') AS active, (SELECT COUNT(*) FROM orders WHERE seller_id = c.owner_id AND status = 'completed') AS deals
        FROM companies c WHERE " . implode(' AND ', $w) . " ORDER BY $sort, c.id ASC LIMIT 100", $p);
    $out = [];
    foreach ($rows as $i => $c) $out[] = [
        'place' => $i + 1, 'id' => (int) $c['id'], 'name' => $c['name'], 'activity' => $c['activity'], 'logo' => Files::url($c['logo']), 'verified' => $c['verification'] === 'verified',
        'rating' => Util::num(Money::jsRound($c['rating_avg'] * 10) / 10), 'reviews' => (int) $c['rating_count'], 'listings' => (int) $c['active'], 'deals' => (int) $c['deals'],
        'city' => $c['city'], 'country' => $c['country'], 'country_name' => Geo::countryName($c['country'], Ctx::$lang), 'since' => substr($c['created_at'], 0, 4),
    ];
    return $out;
});
