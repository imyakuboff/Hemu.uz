<?php

// src/routes/trust.js — shikoyatlar, texnika tarixi, ko'rik, xavfsiz bitim, ishonch bo'yicha admin
use App\Hemu\{ApiError, Auth, Cfg, Ctx, Db, Files, Geo, Http, I18n, Images, Misc, Money, Notify, Payments as Pay, Upload, Util};
use Illuminate\Support\Facades\Route;

final class HemuTrust
{
    const REASONS = ['fake', 'price', 'sold', 'fraud', 'duplicate', 'other'];

    public static function inspectionView(array $i): array
    {
        $l = Db::get('SELECT id, title FROM listings WHERE id = ?', $i['listing_id']);
        if ($l) $l['id'] = (int) $l['id'];
        return [
            'id' => (int) $i['id'], 'listing' => $l, 'status' => $i['status'], 'status_label' => I18n::t(Ctx::$lang, "is.{$i['status']}"),
            'price' => Util::num($i['price']), 'currency' => $i['currency'], 'price_formatted' => Money::formatAmount(Util::num($i['price']), $i['currency'], Ctx::$lang),
            'note' => $i['note'], 'inspector' => $i['inspector'], 'scheduled_at' => $i['scheduled_at'], 'report' => $i['report'], 'verdict' => $i['verdict'],
            'report_files' => array_map([Files::class, 'url'], Http::parseJson($i['report_files'], []) ?: []), 'payment_id' => $i['payment_id'], 'created_at' => $i['created_at'],
        ];
    }
}

Route::post('/listings/{id}/report', function ($id) {
    $u = Auth::requireAuth();
    Auth::rateLimit('report', 3600000, 20, (string) $u['id']);
    $v = Http::validate(Ctx::body(), ['reason' => ['type' => 'enum', 'values' => HemuTrust::REASONS, 'required' => true], 'comment' => ['type' => 'string', 'max' => 1000]]);
    $l = Db::get('SELECT id, user_id, title, status FROM listings WHERE id = ?', (int) $id);
    if (!$l) ApiError::notFound();
    if ((int) $l['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    if (Db::get('SELECT 1 FROM reports WHERE listing_id = ? AND reporter_id = ?', $l['id'], $u['id'])) {
        Db::run("UPDATE reports SET reason = ?, comment = ?, status = 'open', created_at = ? WHERE listing_id = ? AND reporter_id = ?", $v['reason'], $v['comment'] ?? null, Util::now(), $l['id'], $u['id']);
    } else {
        Db::insert('reports', ['listing_id' => $l['id'], 'reporter_id' => $u['id'], 'reason' => $v['reason'], 'comment' => $v['comment'] ?? null]);
    }
    foreach (Db::all("SELECT id FROM users WHERE role IN ('admin', 'moderator') AND blocked = 0") as $a) {
        Notify::notify((int) $a['id'], 'report_new', ['title' => $l['title'], 'reason_key' => "rr.{$v['reason']}", 'listing_id' => (int) $l['id']], '/admin/trust');
    }
    $serious = (int) Db::val("SELECT COUNT(DISTINCT reporter_id) FROM reports WHERE listing_id = ? AND status = 'open' AND reason IN ('fraud', 'fake')", $l['id']);
    if ($serious >= 3 && Db::val('SELECT status FROM listings WHERE id = ?', $l['id']) === 'active') {
        Db::run("UPDATE listings SET status = 'moderation' WHERE id = ?", $l['id']);
        Notify::notify((int) $l['user_id'], 'listing_on_review', ['title' => $l['title'], 'listing_id' => (int) $l['id']], "/listing/{$l['id']}");
    }
    return response()->json(['ok' => true], 201);
})->where('id', '[0-9]+');

Route::get('/listings/{id}/serial-check', function ($id) {
    $l = Db::get('SELECT id, serial_number FROM listings WHERE id = ?', (int) $id);
    if (!$l) ApiError::notFound();
    return Misc::serialCheck($l);
})->where('id', '[0-9]+');

Route::get('/machine-history', function () {
    Auth::rateLimit('history', 60000, 30);
    $q = Ctx::query();
    $s = Misc::normSerial($q['serial'] ?? null);
    if (!empty($q['listing'])) $s = Misc::normSerial(Db::val('SELECT serial_number FROM listings WHERE id = ?', (int) $q['listing']));
    if (strlen($s) < 5) ApiError::fail(422, 'err.validation', ['serial' => 'short']);
    $rows = Db::all("SELECT id, title, status, deal_type, price, currency, price_unit, company_id, user_id, country, region, published_at, created_at, updated_at, year, hours
        FROM listings WHERE status NOT IN ('draft', 'deleted') AND UPPER(REPLACE(REPLACE(REPLACE(serial_number, '-', ''), ' ', ''), '/', '')) = ? ORDER BY COALESCE(published_at, created_at), id", $s);
    $fmt = fn ($p, $c) => $p ? Money::formatAmount(Util::num($p), $c, Ctx::$lang) : null;
    $events = [];
    foreach ($rows as $l) {
        $base = ['listing_id' => $l['status'] === 'active' ? (int) $l['id'] : null, 'title' => $l['title'], 'deal_type' => $l['deal_type'], 'seller' => $l['company_id'] ? 'company' : 'private', 'place' => Geo::regionName($l['country'], $l['region'], Ctx::$lang)];
        $events[] = $base + ['type' => $l['deal_type'] === 'rent' ? 'rent' : 'listed', 'at' => $l['published_at'] ?: $l['created_at'], 'price' => $fmt($l['price'], $l['currency']), 'year' => $l['year'], 'hours' => $l['hours']];
        $ph = Db::all('SELECT price, currency, changed_at FROM price_history WHERE listing_id = ? ORDER BY changed_at, id', $l['id']);
        for ($i = 1; $i < count($ph); $i++) {
            if ((float) $ph[$i]['price'] === (float) $ph[$i - 1]['price']) continue;
            $events[] = $base + ['type' => $ph[$i]['price'] < $ph[$i - 1]['price'] ? 'price_down' : 'price_up', 'at' => $ph[$i]['changed_at'], 'price' => $fmt($ph[$i]['price'], $ph[$i]['currency']), 'from' => $fmt($ph[$i - 1]['price'], $ph[$i - 1]['currency'])];
        }
        if ($l['status'] === 'sold') $events[] = $base + ['type' => 'sold', 'at' => $l['updated_at']];
    }
    usort($events, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));
    return [
        'serial_masked' => substr($s, 0, 3) . '***' . substr($s, -3), 'wanted' => (bool) Db::get('SELECT note FROM serial_blacklist WHERE serial = ?', $s),
        'listings' => count($rows), 'sellers' => count(array_unique(array_column($rows, 'user_id'))),
        'active' => count(array_filter($rows, fn ($l) => $l['status'] === 'active')), 'sold' => count(array_filter($rows, fn ($l) => $l['status'] === 'sold')),
        'first_seen' => $rows ? ($rows[0]['published_at'] ?: $rows[0]['created_at']) : null, 'events' => $events,
    ];
});

Route::get('/inspection/price', function () {
    $a = Pay::priceIn(Cfg::get('prices.inspection'), Ctx::$currency);
    return ['amount' => $a, 'currency' => Ctx::$currency, 'formatted' => Money::formatAmount($a, Ctx::$currency, Ctx::$lang), 'providers' => Pay::providers(['manual' => true])];
});

Route::post('/listings/{id}/inspections', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['note' => ['type' => 'string', 'max' => 1000], 'provider' => ['type' => 'enum', 'values' => Pay::PROVIDER_IDS, 'required' => true]]);
    $l = Db::get('SELECT id, user_id, status FROM listings WHERE id = ?', (int) $id);
    if (!$l || $l['status'] !== 'active') ApiError::notFound();
    if ((int) $l['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    $price = Pay::priceIn(Cfg::get('prices.inspection'), Ctx::$currency);
    $iid = Db::insert('inspections', ['listing_id' => $l['id'], 'buyer_id' => $u['id'], 'price' => $price, 'currency' => Ctx::$currency, 'note' => $v['note'] ?? null]);
    $p = Pay::create($u, ['purpose' => 'inspection', 'refId' => $iid, 'usd' => Cfg::get('prices.inspection'), 'provider' => $v['provider'], 'currency' => Ctx::$currency]);
    Db::run('UPDATE inspections SET price = ?, currency = ?, payment_id = ? WHERE id = ?', $p['amount'], $p['currency'], $p['id'], $iid);
    return response()->json(['inspection_id' => $iid] + $p, 201);
})->where('id', '[0-9]+');

Route::get('/my/inspections', function () {
    $u = Auth::requireAuth();
    return array_map([HemuTrust::class, 'inspectionView'], Db::all('SELECT * FROM inspections WHERE buyer_id = ? ORDER BY id DESC', $u['id']));
});

Route::post('/orders/{id}/escrow/pay', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['provider' => ['type' => 'enum', 'values' => Pay::PROVIDER_IDS, 'required' => true]]);
    $o = Db::get('SELECT * FROM orders WHERE id = ?', (int) $id);
    if (!$o) ApiError::notFound();
    if ((int) $o['buyer_id'] !== (int) $u['id']) ApiError::forbidden();
    if (!$o['escrow'] || $o['escrow_status'] !== 'unpaid' || $o['status'] === 'cancelled') ApiError::fail(409, 'err.invalid_status');
    return response()->json(Pay::create($u, ['purpose' => 'escrow', 'refId' => $o['id'], 'amount' => Util::num($o['total'] + $o['escrow_fee']), 'currency' => $o['currency'], 'provider' => $v['provider']]), 201);
})->where('id', '[0-9]+');

Route::post('/orders/{id}/dispute', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['reason' => ['type' => 'string', 'min' => 10, 'max' => 2000, 'required' => true]]);
    $o = Db::get('SELECT * FROM orders WHERE id = ?', (int) $id);
    if (!$o) ApiError::notFound();
    $me = (int) $u['id'];
    if ((int) $o['buyer_id'] !== $me && (int) $o['seller_id'] !== $me) ApiError::forbidden();
    if ($o['escrow_status'] !== 'held') ApiError::fail(409, 'err.invalid_status');
    Db::tx(function () use ($o, $me, $v) {
        Db::insert('disputes', ['order_id' => $o['id'], 'opened_by' => $me, 'reason' => $v['reason']]);
        Db::run("UPDATE orders SET escrow_status = 'disputed' WHERE id = ?", $o['id']);
        Db::insert('order_events', ['order_id' => $o['id'], 'status' => $o['status'], 'actor_id' => $me, 'note' => 'escrow:disputed']);
    });
    $other = $me === (int) $o['buyer_id'] ? (int) $o['seller_id'] : (int) $o['buyer_id'];
    $pp = ['number' => $o['number'], 'status_key' => 'es.disputed', 'order_id' => (int) $o['id']];
    Notify::notify($other, 'escrow', $pp, '/my/orders');
    foreach (Db::all("SELECT id FROM users WHERE role = 'admin'") as $a) Notify::notify((int) $a['id'], 'escrow', $pp, '/admin');
    return response()->json(['ok' => true, 'escrow_status' => 'disputed'], 201);
})->where('id', '[0-9]+');

// ---------- Admin (admin va moderator) ----------
Route::prefix('admin')->middleware(\App\Http\Middleware\HemuStaff::class)->group(function () {
    Route::get('/reports', function () {
        $rows = Db::all('SELECT r.*, l.title, l.status AS listing_status, u.name AS reporter FROM reports r LEFT JOIN listings l ON l.id = r.listing_id JOIN users u ON u.id = r.reporter_id WHERE r.status = ? ORDER BY r.id DESC LIMIT 200', (string) ((Ctx::query()['status'] ?? null) ?: 'open'));
        $counts = [];
        foreach (Db::all("SELECT listing_id, COUNT(*) AS n FROM reports WHERE status = 'open' GROUP BY listing_id") as $x) $counts[$x['listing_id']] = (int) $x['n'];
        return array_map(fn ($x) => $x + ['same_listing_reports' => $counts[$x['listing_id']] ?? 0], $rows);
    });

    Route::post('/reports/{id}/{action}', function ($id, $action) {
        if (!in_array($action, ['resolve', 'dismiss'], true)) ApiError::notFound();
        $rep = Db::get('SELECT * FROM reports WHERE id = ?', (int) $id);
        if (!$rep) ApiError::notFound();
        $status = $action === 'resolve' ? 'resolved' : 'dismissed';
        $b = Ctx::body();
        Db::run('UPDATE reports SET status = ? WHERE listing_id = ? AND status = ?', $status, $rep['listing_id'], 'open');
        if ($status === 'resolved' && ($b['archive'] ?? null) !== false) {
            $l = Db::get('SELECT * FROM listings WHERE id = ?', $rep['listing_id']);
            if ($l && $l['status'] === 'active') {
                $reason = ($b['reason'] ?? null) ?: $rep['reason'];
                Db::run("UPDATE listings SET status = 'rejected', reject_reason = ? WHERE id = ?", mb_substr(Util::jsString($reason), 0, 300), $l['id']);
                Notify::notify((int) $l['user_id'], 'listing_rejected', ['title' => $l['title'], 'reason' => $reason, 'listing_id' => (int) $l['id']], "/create/{$l['id']}");
            }
        }
        Notify::notify((int) $rep['reporter_id'], 'report_resolved', ['title' => Db::val('SELECT title FROM listings WHERE id = ?', $rep['listing_id']) ?: '']);
        return ['ok' => true, 'status' => $status];
    })->where('id', '[0-9]+');

    Route::get('/disputes', fn () => array_map(fn ($d) => $d + ['total_formatted' => Money::formatAmount(Util::num($d['total']), $d['currency'], Ctx::$lang)],
        Db::all('SELECT d.*, o.number, o.title, o.total, o.currency, o.escrow_fee, o.buyer_id, o.seller_id, u.name AS opened_by_name FROM disputes d JOIN orders o ON o.id = d.order_id JOIN users u ON u.id = d.opened_by WHERE d.status = ? ORDER BY d.id DESC', (string) ((Ctx::query()['status'] ?? null) ?: 'open'))));

    Route::post('/disputes/{id}/resolve', function ($id) {
        $v = Http::validate(Ctx::body(), ['resolution' => ['type' => 'enum', 'values' => ['release', 'refund'], 'required' => true], 'note' => ['type' => 'string', 'max' => 1000]]);
        $d = Db::get('SELECT * FROM disputes WHERE id = ?', (int) $id);
        if (!$d || $d['status'] !== 'open') ApiError::notFound();
        $o = Db::get('SELECT * FROM orders WHERE id = ?', $d['order_id']);
        $es = $v['resolution'] === 'release' ? 'released' : 'refunded';
        $st = $v['resolution'] === 'release' ? 'completed' : 'cancelled';
        Db::tx(function () use ($d, $o, $v, $es, $st) {
            Db::run("UPDATE disputes SET status = 'resolved', resolution = ?, admin_note = ?, resolved_at = ? WHERE id = ?", $v['resolution'], $v['note'] ?? null, Util::now(), $d['id']);
            Db::run('UPDATE orders SET escrow_status = ?, status = ? WHERE id = ?', $es, $st, $o['id']);
            if ($v['resolution'] === 'refund' && $o['listing_id'] && in_array($o['status'], ['confirmed', 'shipped', 'delivered'], true)) Db::run('UPDATE listings SET stock_qty = stock_qty + ? WHERE id = ? AND stock_qty IS NOT NULL', $o['qty'], $o['listing_id']);
            Db::insert('order_events', ['order_id' => $o['id'], 'status' => $st, 'actor_id' => Ctx::uid(), 'note' => "escrow:$es"]);
        });
        foreach ([(int) $o['buyer_id'], (int) $o['seller_id']] as $uid) Notify::notify($uid, 'escrow', ['number' => $o['number'], 'status_key' => "es.$es", 'order_id' => (int) $o['id']], '/my/orders');
        return ['ok' => true, 'escrow_status' => $es];
    })->where('id', '[0-9]+');

    Route::get('/escrow', fn () => array_map(fn ($o) => [
        'id' => (int) $o['id'], 'number' => $o['number'], 'title' => $o['title'], 'status' => $o['status'], 'escrow_status' => $o['escrow_status'],
        'escrow_status_label' => I18n::t(Ctx::$lang, "es.{$o['escrow_status']}"), 'total' => Money::formatAmount(Util::num($o['total']), $o['currency'], Ctx::$lang),
        'fee' => Money::formatAmount(Util::num($o['escrow_fee']), $o['currency'], Ctx::$lang), 'seller' => $o['seller_company'],
    ], Db::all("SELECT o.*, (SELECT name FROM companies WHERE owner_id = o.seller_id) AS seller_company FROM orders o WHERE o.escrow = 1 AND o.escrow_status IN ('held', 'released', 'refunded', 'disputed') ORDER BY o.updated_at DESC LIMIT 200")));

    Route::get('/inspections', fn () => array_map(fn ($i) => HemuTrust::inspectionView($i) + ['buyer' => ['name' => $i['buyer_name'], 'phone' => $i['buyer_phone']]],
        Db::all("SELECT i.*, u.name AS buyer_name, u.phone AS buyer_phone FROM inspections i JOIN users u ON u.id = i.buyer_id WHERE i.status != 'unpaid' ORDER BY i.id DESC LIMIT 200")));

    Route::post('/inspections/{id}', function ($id) {
        $i = Db::get('SELECT * FROM inspections WHERE id = ?', (int) $id);
        if (!$i) ApiError::notFound();
        $files = Images::optimize(Upload::take('files', 'listings', Upload::IMAGE, 15), 'listings');
        $v = Http::validate(Ctx::body(), [
            'status' => ['type' => 'enum', 'values' => ['paid', 'scheduled', 'done', 'cancelled']], 'inspector' => ['type' => 'string', 'max' => 120],
            'scheduled_at' => ['type' => 'string', 'max' => 40], 'report' => ['type' => 'string', 'max' => 10000], 'verdict' => ['type' => 'enum', 'values' => ['good', 'issues', 'bad']],
        ], true);
        if ($files) $v['report_files'] = array_merge(Http::parseJson($i['report_files'], []) ?: [], array_map(fn ($f) => "listings/{$f['filename']}", $files));
        Db::update('inspections', $i['id'], $v);
        if (!empty($v['status']) && $v['status'] !== $i['status']) {
            Notify::notify((int) $i['buyer_id'], 'inspection_status', ['title' => Db::val('SELECT title FROM listings WHERE id = ?', $i['listing_id']), 'status_key' => "is.{$v['status']}"], '/my/orders?tab=inspections');
        }
        return HemuTrust::inspectionView(Db::get('SELECT * FROM inspections WHERE id = ?', $i['id']));
    })->where('id', '[0-9]+');

    Route::get('/payments', function () {
        if (!empty(Ctx::query()['manual'])) {
            $rows = Db::all("SELECT * FROM payments WHERE provider = 'admin' AND status = 'pending' ORDER BY id DESC LIMIT 200");
            usort($rows, fn ($a, $b) => (int) empty((Http::parseJson($a['meta'], []) ?: [])['claimed_at']) - (int) empty((Http::parseJson($b['meta'], []) ?: [])['claimed_at']) ?: $b['id'] - $a['id']);
        } else $rows = Db::all('SELECT * FROM payments ORDER BY id DESC LIMIT 200');
        return array_map(function ($p) {
            $u = Db::get('SELECT name, phone FROM users WHERE id = ?', $p['user_id']);
            return HemuPay::view($p) + ['user_id' => (int) $p['user_id'], 'user_name' => ($u['name'] ?? null) ?: '', 'user_phone' => ($u['phone'] ?? null) ?: ''];
        }, $rows);
    });

    Route::get('/blacklist', fn () => Db::all('SELECT * FROM serial_blacklist ORDER BY created_at DESC'));
    Route::post('/blacklist', function () {
        $v = Http::validate(Ctx::body(), ['serial' => ['type' => 'string', 'min' => 4, 'max' => 40, 'required' => true], 'note' => ['type' => 'string', 'max' => 300]]);
        $s = Misc::normSerial($v['serial']);
        Db::run('DELETE FROM serial_blacklist WHERE serial = ?', $s);
        Db::insert('serial_blacklist', ['serial' => $s, 'note' => $v['note'] ?? null]);
        return response()->json(['ok' => true], 201);
    });
    Route::delete('/blacklist/{serial}', function ($serial) {
        Db::run('DELETE FROM serial_blacklist WHERE serial = ?', Misc::normSerial($serial));
        return ['ok' => true];
    });
});
