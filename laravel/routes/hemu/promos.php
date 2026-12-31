<?php

// src/routes/promos.js — mavsumiy aksiyalar, sotuvchi aksiyalari, admin boshqaruvi
use App\Hemu\{ApiError, Auth, Categories, Company, Ctx, Db, Http, Listings as L, Notify, Promos as P, Util};
use App\Http\Middleware\HemuStaff;
use Illuminate\Support\Facades\Route;

final class HemuPromo
{
    const VISIBLE = "l.status = 'active' AND l.deleted_at IS NULL";
    const MY_LIMIT = 3;
    const MAX_DAYS = 90;

    public static function catWhere(array $p): array
    {
        $slugs = Http::parseJson($p['categories'], []) ?: [];
        if (!$slugs) return ['1 = 1', []];
        $ids = array_values(array_filter(array_map(fn ($s) => Categories::bySlug($s)['id'] ?? null, $slugs)));
        if (!$ids) return ['0 = 1', []];
        $q = Db::in($ids);
        return ["(l.category_id IN ($q) OR l.subcategory_id IN ($q))", array_merge($ids, $ids)];
    }

    public static function countOf(array $p): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM promo_listings pl JOIN listings l ON l.id = pl.listing_id WHERE pl.promo_id = ? AND ' . self::VISIBLE, $p['id']);
    }

    public static function sellerInput(bool $partial): array
    {
        $v = Http::validate(Ctx::body(), [
            'name' => ['type' => 'string', 'min' => 4, 'max' => 80, 'required' => true], 'subtitle' => ['type' => 'string', 'max' => 140], 'emoji' => ['type' => 'string', 'max' => 8],
            'theme' => ['type' => 'enum', 'values' => P::THEMES], 'discount_pct' => ['type' => 'int', 'min' => P::MIN_DISCOUNT, 'max' => P::MAX_DISCOUNT, 'required' => true],
            'starts_on' => ['type' => 'string', 'max' => 10], 'ends_on' => ['type' => 'string', 'max' => 10, 'required' => true], 'listing_ids' => ['type' => 'array', 'max' => 200, 'itemMax' => 12],
        ], $partial);
        $today = gmdate('Y-m-d');
        $start = ($v['starts_on'] ?? null) ?: ($partial ? null : $today);
        if ($start !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) ApiError::fail(422, 'err.validation', ['starts_on' => 'YYYY-MM-DD']);
        if (array_key_exists('ends_on', $v)) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v['ends_on'])) ApiError::fail(422, 'err.validation', ['ends_on' => 'YYYY-MM-DD']);
            $s = $start ?: $today;
            if ($v['ends_on'] < $today || $v['ends_on'] < $s) ApiError::fail(422, 'err.validation', ['ends_on' => 'past']);
            if ((strtotime($v['ends_on']) - strtotime($s)) / 86400 > self::MAX_DAYS) ApiError::fail(422, 'err.validation', ['ends_on' => 'max_' . self::MAX_DAYS . '_days']);
        }
        if ($start !== null) $v['starts_on'] = $start;
        return $v;
    }

    public static function setListings(int $pid, int $uid, ?array $ids, $pct): int
    {
        $own = array_values(array_filter(array_map('intval', $ids ?? [])));
        Db::run('DELETE FROM promo_listings WHERE promo_id = ?', $pid);
        if (!$own) return 0;
        $ok = Db::all("SELECT id FROM listings WHERE user_id = ? AND status = 'active' AND deleted_at IS NULL AND price IS NOT NULL AND id IN (" . Db::in($own) . ')', $uid, $own);
        foreach ($ok as $l) Db::insert('promo_listings', ['promo_id' => $pid, 'listing_id' => $l['id'], 'discount_pct' => $pct]);
        return count($ok);
    }

    public static function myView(array $p): array
    {
        return P::view($p, Ctx::$lang, ['count' => self::countOf($p)]) + [
            'name_raw' => P::pickName(Http::parseJson($p['names'], []) ?: [], 'uz'), 'subtitle_raw' => P::pickName(Http::parseJson($p['subtitles'], []) ?: [], 'uz'),
            'reject_reason' => $p['reject_reason'], 'listing_ids' => array_map(fn ($x) => (int) $x['listing_id'], Db::all('SELECT listing_id FROM promo_listings WHERE promo_id = ?', $p['id'])),
            'discount_pct' => $p['max_discount'],
        ];
    }

    public static function clean($body, bool $partial): array
    {
        $v = Http::validate($body, [
            'slug' => ['type' => 'string', 'min' => 2, 'max' => 40, 'pattern' => '/^[a-z0-9-]+$/'], 'names' => ['type' => 'object'], 'subtitles' => ['type' => 'object'],
            'emoji' => ['type' => 'string', 'max' => 8], 'theme' => ['type' => 'enum', 'values' => P::THEMES], 'categories' => ['type' => 'array', 'max' => 20, 'itemMax' => 60],
            'max_discount' => ['type' => 'int', 'min' => 1, 'max' => 90], 'start_md' => ['type' => 'string', 'max' => 5], 'end_md' => ['type' => 'string', 'max' => 5],
            'active' => ['type' => 'bool'], 'sort' => ['type' => 'int', 'min' => 0, 'max' => 999], 'status' => ['type' => 'enum', 'values' => ['active', 'moderation', 'rejected']],
            'reject_reason' => ['type' => 'string', 'max' => 300],
        ], $partial);
        foreach (['names', 'subtitles'] as $k) {
            if (!array_key_exists($k, $v) || $v[$k] === null) continue;
            $o = [];
            foreach (['uz', 'ru', 'en'] as $lg) if (is_string($v[$k][$lg] ?? null) && trim($v[$k][$lg]) !== '') $o[$lg] = mb_substr(trim($v[$k][$lg]), 0, 120);
            if ($k === 'names' && empty($o['uz']) && empty($o['ru'])) ApiError::fail(422, 'err.validation', ['names' => 'required']);
            $v[$k] = json_encode($o ?: (object) [], JSON_UNESCAPED_UNICODE);
        }
        foreach (['start_md', 'end_md'] as $k) if (array_key_exists($k, $v)) { $v[$k] = $v[$k] ?: null; if ($v[$k] && !preg_match(P::MD_RE, $v[$k])) ApiError::fail(422, 'err.validation', [$k => 'MM-DD']); }
        if (!empty($v['categories'])) $v['categories'] = json_encode(array_values(array_filter($v['categories'], fn ($s) => Categories::bySlug($s))));
        return $v;
    }

    public static function log(string $action, int $id): void
    {
        Db::insert('admin_log', ['admin_id' => Ctx::uid(), 'action' => $action, 'target_type' => 'promo', 'target_id' => $id, 'details' => null, 'ip' => Ctx::ip()]);
    }
}

Route::get('/promos', function () {
    $rows = array_filter(Db::all("SELECT * FROM promos WHERE active = 1 AND status = 'active' ORDER BY (CASE WHEN owner_user_id IS NULL THEN 0 ELSE 1 END), sort, id"), fn ($p) => P::inSeason($p));
    $out = array_values(array_filter(array_map(fn ($p) => P::view($p, Ctx::$lang, ['count' => HemuPromo::countOf($p)]), $rows), fn ($p) => !$p['seller'] || $p['count'] > 0));
    $platform = array_values(array_filter($out, fn ($p) => !$p['seller']));
    $sellers = array_values(array_filter($out, fn ($p) => $p['seller']));
    usort($sellers, fn ($a, $b) => $b['count'] - $a['count']);
    return array_merge($platform, array_slice($sellers, 0, 6));
});

Route::get('/promos/{slug}', function ($slug) {
    $p = Db::get('SELECT * FROM promos WHERE slug = ?', (string) $slug);
    $u = Ctx::$user;
    $so = $u && (in_array($u['role'], ['admin', 'moderator'], true) || ($p && (int) $u['id'] === (int) $p['owner_user_id']));
    if (!$p || ((!$p['active'] || $p['status'] !== 'active') && !$so)) ApiError::notFound();
    $q = Ctx::query();
    $pg = Http::paging($q, 24, 48);
    $c = L::ctx();
    $country = preg_match('/^[A-Z]{2}$/', (string) ($q['country'] ?? '')) ? $q['country'] : null;
    $cw = $country ? ' AND l.country = ?' : '';
    $cp = $country ? [$country] : [];
    $V = HemuPromo::VISIBLE;
    $total = (int) Db::val("SELECT COUNT(*) FROM promo_listings pl JOIN listings l ON l.id = pl.listing_id WHERE pl.promo_id = ? AND $V$cw", $p['id'], $cp);
    $items = L::cardsByIds("SELECT l.* FROM promo_listings pl JOIN listings l ON l.id = pl.listing_id WHERE pl.promo_id = ? AND $V$cw ORDER BY pl.discount_pct DESC, pl.created_at DESC LIMIT ? OFFSET ?", [$p['id'], ...$cp, $pg['perPage'], $pg['offset']], $c);
    [$ws, $wp] = $p['owner_user_id'] ? ['l.user_id = ?', [$p['owner_user_id']]] : HemuPromo::catWhere($p);
    $related = L::cardsByIds("SELECT l.* FROM listings l WHERE $V AND $ws$cw AND l.id NOT IN (SELECT listing_id FROM promo_listings WHERE promo_id = ?) ORDER BY l.bumped_at DESC LIMIT 8", [...$wp, ...$cp, $p['id']], $c);
    return ['promo' => P::view($p, Ctx::$lang, ['count' => $total])] + Http::pageResult($items, $total, $pg) + ['related' => $related];
});

Route::get('/listings/{id}/promos', function ($id) {
    $u = Auth::requireAuth();
    $l = Db::get('SELECT * FROM listings WHERE id = ? AND deleted_at IS NULL', (int) $id);
    if (!$l) ApiError::notFound();
    if ((int) $l['user_id'] !== (int) $u['id']) ApiError::forbidden();
    $root = Categories::byId($l['category_id'])['slug'] ?? null;
    $sub = Categories::byId($l['subcategory_id'])['slug'] ?? null;
    $joined = [];
    foreach (Db::all('SELECT promo_id, discount_pct FROM promo_listings WHERE listing_id = ?', $l['id']) as $x) $joined[$x['promo_id']] = (int) $x['discount_pct'];
    $rows = array_filter(Db::all("SELECT * FROM promos WHERE active = 1 AND status = 'active' AND (owner_user_id IS NULL OR owner_user_id = ?) ORDER BY (CASE WHEN owner_user_id IS NULL THEN 1 ELSE 0 END), sort, id", $u['id']),
        fn ($p) => P::inSeason($p) && ($p['owner_user_id'] || P::fits($p, $root, $sub)));
    return ['has_price' => $l['price'] !== null, 'min' => P::MIN_DISCOUNT, 'max' => P::MAX_DISCOUNT, 'items' => array_values(array_map(fn ($p) => P::view($p, Ctx::$lang, ['joined' => isset($joined[$p['id']]), 'discount_pct' => $joined[$p['id']] ?? null]), $rows))];
})->where('id', '[0-9]+');

Route::post('/listings/{id}/promos/{slug}', function ($id, $slug) {
    $u = Auth::requireAuth();
    $l = Db::get('SELECT * FROM listings WHERE id = ? AND deleted_at IS NULL', (int) $id);
    if (!$l) ApiError::notFound();
    if ((int) $l['user_id'] !== (int) $u['id']) ApiError::forbidden();
    $p = Db::get('SELECT * FROM promos WHERE slug = ?', (string) $slug);
    if (!$p || !P::isLive($p)) ApiError::notFound();
    if ($p['owner_user_id'] && (int) $p['owner_user_id'] !== (int) $u['id']) ApiError::forbidden();
    if ($l['price'] === null) ApiError::fail(422, 'err.validation', ['price' => 'required']);
    if (!$p['owner_user_id'] && !P::fits($p, Categories::byId($l['category_id'])['slug'] ?? null, Categories::byId($l['subcategory_id'])['slug'] ?? null)) ApiError::fail(422, 'err.validation', ['category' => 'not_in_promo']);
    $v = Http::validate(Ctx::body(), ['discount_pct' => ['type' => 'int', 'min' => P::MIN_DISCOUNT, 'max' => P::MAX_DISCOUNT, 'required' => true]]);
    Db::upsert('promo_listings', ['promo_id' => $p['id'], 'listing_id' => $l['id'], 'discount_pct' => $v['discount_pct']], ['promo_id', 'listing_id'], ['discount_pct']);
    P::invalidate();
    return ['ok' => true, 'discount_pct' => $v['discount_pct']];
})->where('id', '[0-9]+');

Route::delete('/listings/{id}/promos/{slug}', function ($id, $slug) {
    $u = Auth::requireAuth();
    $l = Db::get('SELECT user_id FROM listings WHERE id = ?', (int) $id);
    if (!$l) ApiError::notFound();
    if ((int) $l['user_id'] !== (int) $u['id']) ApiError::forbidden();
    Db::run('DELETE FROM promo_listings WHERE listing_id = ? AND promo_id = (SELECT id FROM promos WHERE slug = ?)', (int) $id, (string) $slug);
    P::invalidate();
    return ['ok' => true];
})->where('id', '[0-9]+');

Route::get('/my/promos', function () {
    $u = Auth::requireAuth();
    $c = Company::companyFor((int) $u['id']);
    return [
        'items' => array_map([HemuPromo::class, 'myView'], Db::all('SELECT * FROM promos WHERE owner_user_id = ? ORDER BY id DESC', $u['id'])),
        'listings' => array_map(fn ($x) => ['id' => (int) $x['id'], 'title' => $x['title'], 'price' => Util::num($x['price']), 'currency' => $x['currency']], Db::all("SELECT id, title, price, currency FROM listings WHERE user_id = ? AND status = 'active' AND deleted_at IS NULL AND price IS NOT NULL ORDER BY bumped_at DESC LIMIT 200", $u['id'])),
        'limit' => HemuPromo::MY_LIMIT, 'max_days' => HemuPromo::MAX_DAYS, 'instant' => ($c['verification'] ?? null) === 'verified',
    ];
});

Route::post('/my/promos', function () {
    $u = Auth::requireAuth();
    $v = HemuPromo::sellerInput(false);
    $c = Company::companyFor((int) $u['id']);
    $has = (int) Db::val("SELECT COUNT(*) FROM listings WHERE user_id = ? AND status = 'active' AND deleted_at IS NULL", $u['id']);
    if (!$c && !$has) ApiError::forbidden();
    $today = gmdate('Y-m-d');
    $open = count(array_filter(Db::all("SELECT * FROM promos WHERE owner_user_id = ? AND active = 1 AND status IN ('active', 'moderation')", $u['id']), fn ($p) => !$p['ends_on'] || $p['ends_on'] >= $today));
    if ($open >= HemuPromo::MY_LIMIT) ApiError::fail(429, 'err.too_many');
    $status = ($c['verification'] ?? null) === 'verified' ? 'active' : 'moderation';
    $text = fn ($s) => json_encode(['uz' => $s, 'ru' => $s, 'en' => $s], JSON_UNESCAPED_UNICODE);
    $id = Db::tx(function () use ($u, $v, $c, $status, $text) {
        $pid = Db::insert('promos', [
            'slug' => "s{$u['id']}-" . base_convert((string) Util::ms(), 10, 36), 'names' => $text($v['name']), 'subtitles' => $text(($v['subtitle'] ?? null) ?: ''), 'emoji' => ($v['emoji'] ?? null) ?: '🔥',
            'theme' => ($v['theme'] ?? null) ?: 'red', 'categories' => '[]', 'max_discount' => $v['discount_pct'], 'starts_on' => $v['starts_on'], 'ends_on' => $v['ends_on'],
            'owner_user_id' => $u['id'], 'company_id' => $c['id'] ?? null, 'status' => $status, 'sort' => 100,
        ]);
        HemuPromo::setListings($pid, (int) $u['id'], $v['listing_ids'] ?? null, $v['discount_pct']);
        return $pid;
    });
    P::invalidate();
    return response()->json(HemuPromo::myView(Db::get('SELECT * FROM promos WHERE id = ?', $id)), 201);
});

Route::put('/my/promos/{id}', function ($id) {
    $u = Auth::requireAuth();
    $p = Db::get('SELECT * FROM promos WHERE id = ? AND owner_user_id = ?', (int) $id, $u['id']);
    if (!$p) ApiError::notFound();
    $v = HemuPromo::sellerInput(true);
    $c = Company::companyFor((int) $u['id']);
    $ver = ($c['verification'] ?? null) === 'verified';
    $up = [];
    if (array_key_exists('name', $v)) $up['names'] = json_encode(['uz' => $v['name'], 'ru' => $v['name'], 'en' => $v['name']], JSON_UNESCAPED_UNICODE);
    if (array_key_exists('subtitle', $v)) $up['subtitles'] = json_encode(['uz' => $v['subtitle'], 'ru' => $v['subtitle'], 'en' => $v['subtitle']], JSON_UNESCAPED_UNICODE);
    foreach (['emoji', 'theme', 'starts_on', 'ends_on'] as $k) if (array_key_exists($k, $v)) $up[$k] = $v[$k];
    if (array_key_exists('discount_pct', $v)) $up['max_discount'] = $v['discount_pct'];
    if ((isset($up['names']) || isset($up['subtitles'])) && !$ver) { $up['status'] = 'moderation'; $up['reject_reason'] = null; }
    if ($p['status'] === 'rejected' && !isset($up['status'])) $up['status'] = $ver ? 'active' : 'moderation';
    Db::tx(function () use ($p, $up, $v, $u) {
        if ($up) Db::update('promos', $p['id'], $up);
        $pct = $up['max_discount'] ?? $p['max_discount'];
        if (array_key_exists('listing_ids', $v)) HemuPromo::setListings((int) $p['id'], (int) $u['id'], $v['listing_ids'], $pct);
        elseif (isset($up['max_discount'])) Db::run('UPDATE promo_listings SET discount_pct = ? WHERE promo_id = ?', $pct, $p['id']);
    });
    P::invalidate();
    return HemuPromo::myView(Db::get('SELECT * FROM promos WHERE id = ?', $p['id']));
});

Route::delete('/my/promos/{id}', function ($id) {
    $u = Auth::requireAuth();
    $p = Db::get('SELECT id FROM promos WHERE id = ? AND owner_user_id = ?', (int) $id, $u['id']);
    if (!$p) ApiError::notFound();
    Db::run('DELETE FROM promo_listings WHERE promo_id = ?', $p['id']);
    Db::run('DELETE FROM promos WHERE id = ?', $p['id']);
    P::invalidate();
    return ['ok' => true];
});

Route::prefix('admin')->middleware(HemuStaff::class)->group(function () {
    Route::get('/promos', fn () => array_map(fn ($p) => P::view($p, Ctx::$lang, ['count' => HemuPromo::countOf($p)]) + [
        'active' => (bool) $p['active'], 'sort' => (int) $p['sort'], 'names' => Http::parseJson($p['names'], []) ?: (object) [], 'subtitles' => Http::parseJson($p['subtitles'], []) ?: (object) [],
        'owner_user_id' => $p['owner_user_id'] !== null ? (int) $p['owner_user_id'] : null, 'reject_reason' => $p['reject_reason'],
    ], Db::all("SELECT * FROM promos ORDER BY (CASE WHEN status = 'moderation' THEN 1 ELSE 0 END) DESC, (CASE WHEN owner_user_id IS NULL THEN 0 ELSE 1 END), sort, id DESC")));

    Route::post('/promos', function () {
        $v = HemuPromo::clean(Ctx::body(), false);
        if (empty($v['slug']) || empty($v['names'])) ApiError::fail(422, 'err.validation', ['slug' => 'required']);
        if (Db::get('SELECT 1 FROM promos WHERE slug = ?', $v['slug'])) ApiError::fail(409, 'err.validation', ['slug' => 'taken']);
        $id = Db::insert('promos', $v + ['theme' => 'orange', 'categories' => '[]', 'subtitles' => '{}']);
        P::invalidate();
        HemuPromo::log('promo.create', $id);
        return response()->json(['id' => $id], 201);
    });

    Route::put('/promos/{id}', function ($id) {
        $pid = (int) $id;
        if (!Db::get('SELECT 1 FROM promos WHERE id = ?', $pid)) ApiError::notFound();
        $v = HemuPromo::clean(Ctx::body(), true);
        if (!empty($v['slug']) && Db::get('SELECT 1 FROM promos WHERE slug = ? AND id <> ?', $v['slug'], $pid)) ApiError::fail(409, 'err.validation', ['slug' => 'taken']);
        if ($v) Db::update('promos', $pid, $v);
        P::invalidate();
        HemuPromo::log(!empty($v['status']) ? "promo.{$v['status']}" : 'promo.update', $pid);
        $row = Db::get('SELECT owner_user_id, names FROM promos WHERE id = ?', $pid);
        if ($row['owner_user_id'] && in_array($v['status'] ?? null, ['active', 'rejected'], true)) {
            Notify::notify((int) $row['owner_user_id'], $v['status'] === 'active' ? 'promo_approved' : 'promo_rejected', ['title' => P::pickName(Http::parseJson($row['names'], []) ?: [], 'ru'), 'reason' => ($v['reject_reason'] ?? null) ?: '—'], '/my/promos');
        }
        return ['ok' => true];
    })->where('id', '[0-9]+');

    Route::delete('/promos/{id}', function ($id) {
        Db::run('DELETE FROM promo_listings WHERE promo_id = ?', (int) $id);
        Db::run('DELETE FROM promos WHERE id = ?', (int) $id);
        P::invalidate();
        HemuPromo::log('promo.delete', (int) $id);
        return ['ok' => true];
    })->where('id', '[0-9]+');
});
