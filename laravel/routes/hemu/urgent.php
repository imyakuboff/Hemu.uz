<?php

// src/routes/urgent.js — "Hozir texnika kerak": tezkor ijara chaqiruvi
use App\Hemu\{ApiError, Auth, Categories, Ctx, Db, Geo, Http, I18n, Listings as L, Notify, Util};
use Illuminate\Support\Facades\Route;

final class HemuUrgent
{
    const RADIUS_KM = 50;
    const MAX_TARGETS = 40;
    const TTL_HOURS = 2;

    public static function words($s): array
    {
        return array_slice(array_values(array_unique(array_filter(explode(' ', I18n::normalizeSearch($s ?? '')), fn ($w) => mb_strlen($w) >= 3 || preg_match('/\d/', $w)))), 0, 8);
    }

    public static function findOwners(array $x): array
    {
        $ws = self::words($x['what']);
        $byCat = (bool) $x['category_id'];
        if (!$byCat && !$ws) return [];
        $cond = $byCat ? '(l.subcategory_id = ? OR l.category_id = ?)' : '(' . implode(' OR ', array_fill(0, count($ws), 'l.search_text LIKE ?')) . ')';
        $p = $byCat ? [$x['subcategory_id'] ?? -1, $x['category_id']] : array_map(fn ($w) => "%$w%", $ws);
        $rows = array_map(function ($l) use ($ws) {
            $l['hits'] = count(array_filter($ws, fn ($w) => str_contains((string) $l['search_text'], $w)));
            return $l;
        }, Db::all("SELECT l.id, l.user_id, l.lat, l.lng, l.region, l.title, l.subcategory_id, l.search_text FROM listings l
            WHERE l.status = 'active' AND l.deal_type = 'rent' AND l.country = ? AND l.user_id != ? AND $cond ORDER BY l.id LIMIT 5000", $x['country'], $x['user_id'], $p));
        $geo = $x['lat'] !== null;
        $exact = fn ($l) => $byCat ? (int) ((int) $l['subcategory_id'] === (int) $x['subcategory_id']) : $l['hits'];
        $scored = [];
        foreach ($rows as $l) {
            $dist = $geo && $l['lat'] !== null ? L::distanceKm(['lat' => (float) $x['lat'], 'lng' => (float) $x['lng']], ['lat' => (float) $l['lat'], 'lng' => (float) $l['lng']]) : null;
            $ok = $dist !== null ? $dist <= self::RADIUS_KM : (!$geo || ($x['region'] && $l['region'] === $x['region']));
            if ($ok) $scored[] = $l + ['dist' => $dist, 'exact' => $exact($l)];
        }
        if ($geo && $x['region']) foreach ($rows as $l) if ($l['lat'] === null && $l['region'] === $x['region']) $scored[] = $l + ['dist' => null, 'exact' => $exact($l)];
        usort($scored, fn ($a, $b) => ($b['exact'] - $a['exact']) ?: (($a['dist'] ?? 999) <=> ($b['dist'] ?? 999)));
        $by = [];
        foreach ($scored as $l) $by[$l['user_id']] ??= $l;
        return array_slice(array_values($by), 0, self::MAX_TARGETS);
    }

    public static function load($id): array
    {
        $x = Db::get('SELECT * FROM urgent_calls WHERE id = ?', (int) $id);
        if (!$x) ApiError::notFound();
        return $x;
    }

    public static function view(array $x): array
    {
        $me = Ctx::uid();
        $isOwner = (int) $x['user_id'] === $me;
        $t = $me ? Db::get('SELECT * FROM urgent_targets WHERE call_id = ? AND user_id = ?', $x['id'], $me) : null;
        if (!$isOwner && !$t && (Ctx::$user['role'] ?? null) !== 'admin') ApiError::forbidden();
        $cat = Categories::byId($x['subcategory_id']) ?? Categories::byId($x['category_id']);
        $won = $x['taken_by'] !== null && (int) $x['taken_by'] === $me;
        $taker = $x['taken_by'] ? Db::get('SELECT id, name, phone FROM users WHERE id = ?', $x['taken_by']) : null;
        $tl = $x['listing_id'] ? Db::get('SELECT id, title FROM listings WHERE id = ?', $x['listing_id']) : null;
        $buyer = Db::get('SELECT name, phone FROM users WHERE id = ?', $x['user_id']);
        $expired = $x['status'] === 'open' && $x['expires_at'] < Util::now();
        $ctx = ['lang' => Ctx::$lang, 'currency' => Ctx::$currency, 'favs' => null];
        return [
            'id' => (int) $x['id'], 'status' => $expired ? 'expired' : $x['status'],
            'category' => $cat ? ['slug' => $cat['slug'], 'name' => I18n::pick($cat['names'], Ctx::$lang)] : null,
            'what' => $x['what'],
            'picked' => array_map(fn ($l) => L::card($l, $ctx), Db::all('SELECT l.* FROM urgent_targets t JOIN listings l ON l.id = t.listing_id WHERE t.call_id = ? AND t.picked = 1', $x['id'])),
            'hours' => (int) $x['hours'], 'start' => $x['start_text'], 'note' => $x['note'], 'address' => $x['address'],
            'region_name' => $x['region'] ? Geo::regionName($x['country'], $x['region'], Ctx::$lang) : null,
            'geo' => $x['lat'] !== null ? ['lat' => Util::num($x['lat']), 'lng' => Util::num($x['lng'])] : null,
            'created_at' => $x['created_at'], 'expires_at' => $x['expires_at'],
            'notified' => (int) Db::val('SELECT COUNT(*) FROM urgent_targets WHERE call_id = ?', $x['id']),
            'is_owner' => $isOwner,
            'taker' => $isOwner && $taker ? ['name' => $taker['name'], 'phone' => $taker['phone'], 'listing' => $tl ? ['id' => (int) $tl['id'], 'title' => $tl['title']] : null] : null,
            'target' => $t ? ['distance_km' => $t['distance_km'] !== null ? (int) $t['distance_km'] : null, 'listing_id' => $t['listing_id'] !== null ? (int) $t['listing_id'] : null, 'won' => $won] : null,
            'customer' => $won || $isOwner ? ['name' => $buyer['name'] ?? null, 'phone' => $buyer['phone'] ?? null] : ['name' => !empty($buyer['name']) ? explode(' ', $buyer['name'])[0] : null],
        ];
    }
}

Route::post('/urgent', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('urgent', 3600000, 10, (string) $u['id']);
    $b = Ctx::body();
    $v = Http::validate($b, [
        'category' => ['type' => 'string', 'max' => 60], 'what' => ['type' => 'string', 'max' => 300], 'hours' => ['type' => 'int', 'min' => 1, 'max' => 240, 'required' => true],
        'start' => ['type' => 'string', 'max' => 60], 'note' => ['type' => 'string', 'max' => 500], 'address' => ['type' => 'string', 'max' => 200], 'region' => ['type' => 'string', 'max' => 40],
    ]);
    $c = !empty($v['category']) ? Categories::find($v['category']) : null;
    if (!empty($v['category']) && !$c) ApiError::fail(422, 'err.validation', ['category' => 'invalid']);
    $ids = array_slice(array_values(array_unique(array_filter(array_map(fn ($x) => is_numeric($x) && floor($x) == $x ? (int) $x : null, is_array($b['listings'] ?? null) ? $b['listings'] : []), fn ($x) => $x !== null))), 0, 10);
    $picked = $ids ? Db::all('SELECT * FROM listings WHERE id IN (' . Db::in($ids) . ") AND status = 'active' AND deal_type = 'rent' AND user_id != ?", $ids, $u['id']) : [];
    if (!$c && !HemuUrgent::words($v['what'] ?? null) && !$picked) ApiError::fail(422, 'err.validation', ['what' => 'required']);
    $country = Geo::country($u['country']) ? $u['country'] : 'UZ';
    if (!empty($v['region']) && !Geo::isValidRegion($country, $v['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
    $lat = is_numeric($b['lat'] ?? null) ? (float) $b['lat'] : null;
    $lng = is_numeric($b['lng'] ?? null) ? (float) $b['lng'] : null;
    $hasGeo = $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180 && !($lat == 0 && $lng == 0);
    if (!$hasGeo && empty($v['region']) && empty($v['address'])) ApiError::fail(422, 'err.validation', ['location' => 'required']);
    if (Db::get("SELECT 1 FROM urgent_calls WHERE user_id = ? AND status = 'open' AND expires_at > ?", $u['id'], Util::now())) ApiError::fail(409, 'err.urgent_open');
    $cc = $c ?? ($picked ? (Categories::byId($picked[0]['subcategory_id']) ?? Categories::byId($picked[0]['category_id'])) : null);
    $id = Db::insert('urgent_calls', [
        'user_id' => $u['id'], 'category_id' => $cc ? ($cc['parent_id'] ?: $cc['id']) : null, 'subcategory_id' => $cc && $cc['parent_id'] ? $cc['id'] : null,
        'what' => ($v['what'] ?? null) ?: null, 'country' => $country, 'region' => ($v['region'] ?? null) ?: null, 'lat' => $hasGeo ? $lat : null, 'lng' => $hasGeo ? $lng : null,
        'address' => ($v['address'] ?? null) ?: null, 'hours' => $v['hours'], 'start_text' => ($v['start'] ?? null) ?: null, 'note' => ($v['note'] ?? null) ?: null,
        'expires_at' => Util::now('+' . HemuUrgent::TTL_HOURS . ' hours'),
    ]);
    $x = HemuUrgent::load($id);
    $targets = [];
    foreach ($picked as $l) {
        if (isset($targets[$l['user_id']])) continue;
        $dist = $hasGeo && $l['lat'] !== null ? L::distanceKm(['lat' => $lat, 'lng' => $lng], ['lat' => (float) $l['lat'], 'lng' => (float) $l['lng']]) : null;
        $targets[$l['user_id']] = ['listing_id' => $l['id'], 'dist' => $dist, 'picked' => 1];
    }
    foreach (HemuUrgent::findOwners($x) as $o) $targets[$o['user_id']] ??= ['listing_id' => $o['id'], 'dist' => $o['dist'], 'picked' => 0];
    $label = ($v['what'] ?? null) ?: ($cc ? I18n::pick($cc['names'], 'ru') : '');
    foreach (array_slice($targets, 0, HemuUrgent::MAX_TARGETS + count($picked), true) as $uid => $o) {
        Db::insert('urgent_targets', ['call_id' => $id, 'user_id' => $uid, 'listing_id' => $o['listing_id'], 'distance_km' => $o['dist'], 'picked' => $o['picked']]);
        $params = (!empty($v['what']) || !$cc) ? ['category' => $label] : ['category_slug' => $cc['slug'], 'category' => $label];
        Notify::notify((int) $uid, 'urgent_call', $params + ['hours' => $v['hours'], 'km_txt' => $o['dist'] !== null ? " · {$o['dist']} km" : '', 'call_id' => $id], "/urgent/$id");
    }
    return response()->json(HemuUrgent::view(HemuUrgent::load($id)), 201);
});

Route::get('/urgent/{id}', function ($id) {
    Auth::requireAuth();
    return HemuUrgent::view(HemuUrgent::load($id));
})->where('id', '[0-9]+');

Route::post('/urgent/{id}/accept', function ($id) {
    $u = Auth::requireAuth();
    $x = HemuUrgent::load($id);
    $t = Db::get('SELECT * FROM urgent_targets WHERE call_id = ? AND user_id = ?', $x['id'], $u['id']);
    if (!$t) ApiError::forbidden();
    $won = Db::run("UPDATE urgent_calls SET status = 'taken', taken_by = ?, listing_id = ?, taken_at = ? WHERE id = ? AND status = 'open' AND expires_at > ?", $u['id'], $t['listing_id'], Util::now(), $x['id'], Util::now());
    if (!$won) ApiError::fail(409, 'err.urgent_taken');
    Notify::notify((int) $x['user_id'], 'urgent_taken', ['name' => $u['name'] ?: '', 'phone' => $u['phone'] ?: '', 'call_id' => (int) $x['id']], "/urgent/{$x['id']}");
    foreach (Db::all('SELECT user_id FROM urgent_targets WHERE call_id = ? AND user_id != ?', $x['id'], $u['id']) as $o) Notify::notify((int) $o['user_id'], 'urgent_closed', ['call_id' => (int) $x['id']], "/urgent/{$x['id']}");
    return HemuUrgent::view(HemuUrgent::load($x['id']));
})->where('id', '[0-9]+');

Route::post('/urgent/{id}/cancel', function ($id) {
    $u = Auth::requireAuth();
    $x = HemuUrgent::load($id);
    if ((int) $x['user_id'] !== (int) $u['id']) ApiError::forbidden();
    if ($x['status'] !== 'open') ApiError::fail(409, 'err.invalid_status');
    Db::run("UPDATE urgent_calls SET status = 'cancelled' WHERE id = ?", $x['id']);
    return HemuUrgent::view(HemuUrgent::load($x['id']));
})->where('id', '[0-9]+');

Route::get('/my/urgent', function () {
    $u = Auth::requireAuth();
    $mine = Db::all('SELECT * FROM urgent_calls WHERE user_id = ? ORDER BY id DESC LIMIT 20', $u['id']);
    $in = Db::all('SELECT c.* FROM urgent_calls c JOIN urgent_targets t ON t.call_id = c.id WHERE t.user_id = ? AND c.created_at > ? ORDER BY c.id DESC LIMIT 30', $u['id'], Util::now('-7 days'));
    return ['mine' => array_map([HemuUrgent::class, 'view'], $mine), 'incoming' => array_map([HemuUrgent::class, 'view'], $in)];
});

Route::get('/urgent-options', function () {
    $counts = [];
    foreach (Db::all("SELECT subcategory_id AS id, COUNT(*) AS n FROM listings WHERE status = 'active' AND deal_type = 'rent' GROUP BY subcategory_id") as $x) $counts[$x['id']] = (int) $x['n'];
    $out = [];
    foreach (Categories::load()['roots'] as $root) {
        if (in_array($root['slug'], ['parts', 'materials'], true)) continue;
        $subs = array_map(fn ($s) => ['slug' => $s['slug'], 'name' => I18n::pick($s['names'], Ctx::$lang), 'count' => $counts[$s['id']] ?? 0], $root['children']);
        if ($subs) $out[] = ['slug' => $root['slug'], 'name' => I18n::pick($root['names'], Ctx::$lang), 'items' => $subs];
    }
    return $out;
});
