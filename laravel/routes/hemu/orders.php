<?php

// src/routes/orders.js — buyurtmalar, xavfsiz bitim, sharhlar
use App\Hemu\{ApiError, Auth, Cfg, Ctx, Db, Files, Http, I18n, Money, Notify, Promos, Util};
use Illuminate\Support\Facades\Route;

final class HemuOrders
{
    const ACTIVE = ['new', 'confirmed', 'shipped', 'delivered'];
    const DONE = ['completed', 'cancelled'];

    public static function load($id): array
    {
        $o = Db::get('SELECT * FROM orders WHERE id = ?', (int) $id);
        if (!$o) ApiError::notFound();
        $me = Ctx::uid();
        if ((int) $o['buyer_id'] !== $me && (int) $o['seller_id'] !== $me && Ctx::$user['role'] !== 'admin') ApiError::forbidden();
        return $o;
    }

    public static function party($userId): array
    {
        $u = Db::get('SELECT id, name, phone FROM users WHERE id = ?', $userId);
        $c = Db::get('SELECT id, name, verification, rating_avg, rating_count FROM companies WHERE owner_id = ?', $userId);
        return [
            'user_id' => (int) $userId, 'name' => $u['name'] ?? null,
            'company' => $c ? ['id' => (int) $c['id'], 'name' => $c['name'], 'verified' => $c['verification'] === 'verified', 'rating' => Util::num(Money::jsRound($c['rating_avg'] * 10) / 10), 'reviews_count' => (int) $c['rating_count']] : null,
        ];
    }

    public static function actions(array $o, int $uid): array
    {
        $s = (int) $o['seller_id'] === $uid;
        $b = (int) $o['buyer_id'] === $uid;
        $a = [];
        if ($o['escrow'] && $o['escrow_status'] === 'unpaid' && $o['status'] !== 'cancelled') {
            if ($b) $a[] = 'pay';
            if ($b || $s) $a[] = 'cancel';
            return $a;
        }
        if ($o['escrow'] && $o['escrow_status'] === 'held' && !in_array($o['status'], self::DONE, true)) $a[] = 'dispute';
        if ($s && $o['status'] === 'new') $a[] = 'confirm';
        if ($s && $o['status'] === 'confirmed') $a[] = 'ship';
        if (($s || $b) && $o['status'] === 'shipped') $a[] = 'deliver';
        if ($b && in_array($o['status'], ['shipped', 'delivered'], true)) $a[] = 'complete';
        if (($b && $o['status'] === 'new') || ($s && in_array($o['status'], ['new', 'confirmed'], true))) $a[] = 'cancel';
        if ($b && $o['status'] === 'completed' && !Db::get('SELECT 1 FROM reviews WHERE order_id = ?', $o['id'])) $a[] = 'review';
        return $a;
    }

    public static function view(array $o, bool $full = false): array
    {
        $lang = Ctx::$lang;
        $n = fn ($k) => Util::num($o[$k]);
        $fmt = fn ($x) => Money::formatAmount(Util::num($x), $o['currency'], $lang);
        $l = $o['listing_id'] ? Db::get('SELECT id, title, status FROM listings WHERE id = ?', $o['listing_id']) : null;
        $cover = $l ? Db::val('SELECT path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id LIMIT 1', $l['id']) : null;
        $v = [
            'id' => (int) $o['id'], 'number' => $o['number'], 'status' => $o['status'], 'status_label' => I18n::t($lang, "os.{$o['status']}"), 'title' => $o['title'],
            'listing' => $l ? ['id' => (int) $l['id'], 'title' => $l['title'], 'cover' => Files::url($cover), 'available' => $l['status'] === 'active'] : null,
            'qty' => (int) $o['qty'], 'unit_price' => $n('unit_price'), 'unit_price_formatted' => $fmt($o['unit_price']), 'delivery_cost' => $n('delivery_cost'),
            'total' => $n('total'), 'total_formatted' => $fmt($o['total']), 'currency' => $o['currency'],
            'total_display' => $o['currency'] !== Ctx::$currency ? Money::formatAmount(Money::roundNice(Money::convert($n('total'), $o['currency'], Ctx::$currency), Ctx::$currency), Ctx::$currency, $lang) : null,
            'delivery' => ['method' => $o['delivery_method'], 'address' => $o['delivery_address'], 'carrier' => $o['carrier'], 'tracking' => $o['tracking'], 'eta' => $o['eta']],
            'escrow' => $o['escrow'] ? ['status' => $o['escrow_status'], 'label' => I18n::t($lang, "es.{$o['escrow_status']}"), 'fee' => $n('escrow_fee'), 'fee_formatted' => $fmt($o['escrow_fee']), 'to_pay_formatted' => $fmt($o['total'] + $o['escrow_fee'])] : null,
            'role' => (int) $o['buyer_id'] === Ctx::uid() ? 'buyer' : 'seller',
            'seller' => self::party($o['seller_id']), 'buyer' => self::party($o['buyer_id']),
            'actions' => self::actions($o, Ctx::uid()),
            'created_at' => $o['created_at'], 'updated_at' => $o['updated_at'],
        ];
        if ($full) {
            $v['note'] = $o['note'];
            $v['cancel_reason'] = $o['cancel_reason'];
            $v['events'] = array_map(fn ($e) => $e + ['status_label' => I18n::t($lang, "os.{$e['status']}")], Db::all('SELECT status, note, created_at FROM order_events WHERE order_id = ? ORDER BY id', $o['id']));
        }
        return $v;
    }

    public static function setStatus(array $o, string $status, int $actor, array $patch = [], ?string $note = null): void
    {
        Db::update('orders', $o['id'], $patch + ['status' => $status, 'updated_at' => Util::now()]);
        Db::insert('order_events', ['order_id' => $o['id'], 'status' => $status, 'actor_id' => $actor, 'note' => $note]);
        $to = $actor === (int) $o['buyer_id'] ? (int) $o['seller_id'] : (int) $o['buyer_id'];
        Notify::notify($to, 'order_status', ['number' => $o['number'], 'status_key' => "os.$status", 'order_id' => (int) $o['id']], "/orders/{$o['id']}");
    }

    public static function refreshRating($sellerId): void
    {
        $c = Db::get('SELECT id FROM companies WHERE owner_id = ?', $sellerId);
        if (!$c) return;
        $s = Db::get('SELECT AVG(rating) AS avg, COUNT(*) AS n FROM reviews WHERE seller_id = ?', $sellerId);
        Db::run('UPDATE companies SET rating_avg = ?, rating_count = ? WHERE id = ?', $s['avg'] ?: 0, $s['n'], $c['id']);
    }
}

Route::post('/orders', function () {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), [
        'listing_id' => ['type' => 'int', 'required' => true],
        'qty' => ['type' => 'int', 'min' => 1, 'max' => 100000, 'required' => true],
        'delivery_method' => ['type' => 'enum', 'values' => ['pickup', 'courier', 'carrier'], 'required' => true],
        'delivery_address' => ['type' => 'string', 'max' => 300],
        'note' => ['type' => 'string', 'max' => 1000],
        'escrow' => ['type' => 'bool'],
    ]);
    if ($v['delivery_method'] !== 'pickup' && empty($v['delivery_address'])) ApiError::fail(422, 'err.validation', ['delivery_address' => 'required']);
    $id = Db::tx(function () use ($v, $u) {
        $l = Db::get('SELECT * FROM listings WHERE id = ?', $v['listing_id']);
        if (!$l || $l['status'] !== 'active') ApiError::notFound();
        if ((int) $l['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
        if ($l['deal_type'] !== 'sale' || $l['price'] === null) ApiError::fail(409, 'err.invalid_status');
        if ($l['stock_qty'] !== null && $v['qty'] > $l['stock_qty']) ApiError::fail(409, 'err.out_of_stock', ['available' => (int) $l['stock_qty']]);
        $disc = Promos::discounts()[$l['id']] ?? null;
        $price = $disc ? Money::jsRound($l['price'] * (100 - $disc['pct'])) / 100 : (float) $l['price'];
        $esc = !empty($v['escrow']);
        $oid = Db::insert('orders', [
            'listing_id' => $l['id'], 'buyer_id' => $u['id'], 'seller_id' => $l['user_id'], 'title' => $l['title'], 'qty' => $v['qty'], 'unit_price' => $price,
            'currency' => $l['currency'], 'delivery_method' => $v['delivery_method'], 'delivery_address' => $v['delivery_address'] ?? null, 'total' => $price * $v['qty'],
            'note' => $v['note'] ?? null, 'escrow' => $esc ? 1 : 0, 'escrow_status' => $esc ? 'unpaid' : null,
            'escrow_fee' => $esc ? Money::jsRound($price * $v['qty'] * Cfg::get('escrowFeePct')) / 100 : 0,
        ]);
        Db::run('UPDATE orders SET number = ? WHERE id = ?', 'MG-' . substr(date('Y'), 2) . str_pad((string) $oid, 4, '0', STR_PAD_LEFT), $oid);
        Db::insert('order_events', ['order_id' => $oid, 'status' => 'new', 'actor_id' => $u['id']]);
        return $oid;
    });
    $o = Db::get('SELECT * FROM orders WHERE id = ?', $id);
    Notify::notify((int) $o['seller_id'], 'order_new', ['number' => $o['number'], 'title' => $o['title'], 'order_id' => (int) $o['id']], "/orders/{$o['id']}");
    return response()->json(HemuOrders::view($o, true), 201);
});

Route::get('/orders', function () {
    $u = Auth::requireAuth();
    $q = Ctx::query();
    $pg = Http::paging($q, 20);
    $col = ($q['role'] ?? null) === 'seller' ? 'seller_id' : 'buyer_id';
    $tab = ($q['tab'] ?? null) === 'completed' ? HemuOrders::DONE : (($q['tab'] ?? null) === 'active' ? HemuOrders::ACTIVE : array_merge(HemuOrders::ACTIVE, HemuOrders::DONE));
    $m = Db::in($tab);
    $total = (int) Db::val("SELECT COUNT(*) FROM orders WHERE $col = ? AND status IN ($m)", $u['id'], $tab);
    $rows = Db::all("SELECT * FROM orders WHERE $col = ? AND status IN ($m) ORDER BY id DESC LIMIT ? OFFSET ?", $u['id'], $tab, $pg['perPage'], $pg['offset']);
    $out = Http::pageResult(array_map(fn ($o) => HemuOrders::view($o), $rows), $total, $pg);
    $out['counts'] = [
        'active' => (int) Db::val("SELECT COUNT(*) FROM orders WHERE $col = ? AND status IN ('new','confirmed','shipped','delivered')", $u['id']),
        'completed' => (int) Db::val("SELECT COUNT(*) FROM orders WHERE $col = ? AND status IN ('completed','cancelled')", $u['id']),
        'requests' => (int) Db::val("SELECT COUNT(*) FROM requests WHERE user_id = ? AND status = 'open'", $u['id']),
    ];
    return $out;
});

Route::get('/orders/{id}', function ($id) {
    Auth::requireAuth();
    return HemuOrders::view(HemuOrders::load($id), true);
})->where('id', '[0-9]+');

Route::get('/orders/{id}/invoice', function ($id) {
    Auth::requireAuth();
    $o = HemuOrders::load($id);
    $seller = Db::get('SELECT * FROM companies WHERE owner_id = ?', $o['seller_id']);
    $vat = $o['listing_id'] ? (Util::num(Db::val('SELECT vat_rate FROM listings WHERE id = ?', $o['listing_id'])) ?: 0) : 0;
    $total = Util::num($o['total']);
    return [
        'number' => $o['number'], 'date' => substr($o['created_at'], 0, 10),
        'seller' => $seller ? ['name' => $seller['name'], 'tin' => $seller['tin'], 'address' => implode(', ', array_filter([$seller['city'], $seller['address']])), 'phone' => $seller['phone'], 'email' => $seller['email']] : HemuOrders::party($o['seller_id']),
        'buyer' => HemuOrders::party($o['buyer_id']),
        'items' => [['title' => $o['title'], 'qty' => (int) $o['qty'], 'unit_price' => Util::num($o['unit_price']), 'amount' => Util::num($o['unit_price'] * $o['qty'])]],
        'delivery_cost' => Util::num($o['delivery_cost']), 'vat_rate' => $vat,
        'vat_included' => $vat ? Util::num(Money::jsRound(($total * $vat) / (100 + $vat) * 100) / 100) : 0,
        'total' => $total, 'currency' => $o['currency'], 'total_formatted' => Money::formatAmount($total, $o['currency'], Ctx::$lang),
    ];
})->where('id', '[0-9]+');

Route::post('/orders/{id}/confirm', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['delivery_cost' => ['type' => 'number', 'min' => 0, 'max' => 1e12], 'eta' => ['type' => 'string', 'max' => 40]]);
    Db::tx(function () use ($id, $u, $v) {
        $o = HemuOrders::load($id);
        if ((int) $o['seller_id'] !== (int) $u['id']) ApiError::forbidden();
        if ($o['status'] !== 'new') ApiError::fail(409, 'err.invalid_status');
        if ($o['escrow'] && $o['escrow_status'] !== 'held') ApiError::fail(409, 'err.payment_required');
        if ($o['listing_id']) {
            $l = Db::get('SELECT stock_qty FROM listings WHERE id = ?', $o['listing_id']);
            if ($l && $l['stock_qty'] !== null) {
                if ($l['stock_qty'] < $o['qty']) ApiError::fail(409, 'err.out_of_stock', ['available' => (int) $l['stock_qty']]);
                Db::run('UPDATE listings SET stock_qty = stock_qty - ? WHERE id = ?', $o['qty'], $o['listing_id']);
            }
        }
        $cost = ($v['delivery_cost'] ?? null) ?: 0;
        HemuOrders::setStatus($o, 'confirmed', (int) $u['id'], ['delivery_cost' => $cost, 'total' => $o['unit_price'] * $o['qty'] + $cost, 'eta' => $v['eta'] ?? null]);
    });
    return HemuOrders::view(HemuOrders::load($id), true);
})->where('id', '[0-9]+');

Route::post('/orders/{id}/ship', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['carrier' => ['type' => 'string', 'max' => 80], 'tracking' => ['type' => 'string', 'max' => 80], 'eta' => ['type' => 'string', 'max' => 40]]);
    $o = HemuOrders::load($id);
    if ((int) $o['seller_id'] !== (int) $u['id']) ApiError::forbidden();
    if ($o['status'] !== 'confirmed') ApiError::fail(409, 'err.invalid_status');
    HemuOrders::setStatus($o, 'shipped', (int) $u['id'], ['carrier' => $v['carrier'] ?? null, 'tracking' => $v['tracking'] ?? null, 'eta' => ($v['eta'] ?? null) ?: $o['eta']]);
    return HemuOrders::view(HemuOrders::load($id), true);
})->where('id', '[0-9]+');

Route::post('/orders/{id}/deliver', function ($id) {
    $u = Auth::requireAuth();
    $o = HemuOrders::load($id);
    if ($o['status'] !== 'shipped') ApiError::fail(409, 'err.invalid_status');
    HemuOrders::setStatus($o, 'delivered', (int) $u['id']);
    return HemuOrders::view(HemuOrders::load($id), true);
})->where('id', '[0-9]+');

Route::post('/orders/{id}/complete', function ($id) {
    $u = Auth::requireAuth();
    $o = HemuOrders::load($id);
    if ((int) $o['buyer_id'] !== (int) $u['id']) ApiError::forbidden();
    if (!in_array($o['status'], ['shipped', 'delivered'], true)) ApiError::fail(409, 'err.invalid_status');
    if ($o['escrow'] && $o['escrow_status'] === 'disputed') ApiError::fail(409, 'err.invalid_status');
    HemuOrders::setStatus($o, 'completed', (int) $u['id']);
    if ($o['escrow'] && $o['escrow_status'] === 'held') {
        Db::run("UPDATE orders SET escrow_status = 'released' WHERE id = ?", $o['id']);
        Notify::notify((int) $o['seller_id'], 'escrow', ['number' => $o['number'], 'status_key' => 'es.released', 'order_id' => (int) $o['id']], '/my/orders?tab=sales');
    }
    return HemuOrders::view(HemuOrders::load($id), true);
})->where('id', '[0-9]+');

Route::post('/orders/{id}/cancel', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['reason' => ['type' => 'string', 'max' => 300]]);
    Db::tx(function () use ($id, $u, $v) {
        $o = HemuOrders::load($id);
        $me = (int) $u['id'];
        $ok = ((int) $o['buyer_id'] === $me && $o['status'] === 'new') || ((int) $o['seller_id'] === $me && in_array($o['status'], ['new', 'confirmed'], true));
        if (!$ok || $o['escrow_status'] === 'disputed') ApiError::fail(409, 'err.invalid_status');
        if ($o['escrow'] && $o['escrow_status'] === 'held') {
            Db::run("UPDATE orders SET escrow_status = 'refunded' WHERE id = ?", $o['id']);
            Notify::notify((int) $o['buyer_id'], 'escrow', ['number' => $o['number'], 'status_key' => 'es.refunded', 'order_id' => (int) $o['id']], '/my/orders');
        }
        if ($o['status'] === 'confirmed' && $o['listing_id']) Db::run('UPDATE listings SET stock_qty = stock_qty + ? WHERE id = ? AND stock_qty IS NOT NULL', $o['qty'], $o['listing_id']);
        HemuOrders::setStatus($o, 'cancelled', $me, ['cancel_reason' => $v['reason'] ?? null], $v['reason'] ?? null);
    });
    return HemuOrders::view(HemuOrders::load($id), true);
})->where('id', '[0-9]+');

Route::post('/orders/{id}/review', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['rating' => ['type' => 'int', 'min' => 1, 'max' => 5, 'required' => true], 'text' => ['type' => 'string', 'max' => 2000]]);
    $o = HemuOrders::load($id);
    if ((int) $o['buyer_id'] !== (int) $u['id'] || $o['status'] !== 'completed') ApiError::fail(409, 'err.review_not_allowed');
    if (Db::get('SELECT 1 FROM reviews WHERE order_id = ?', $o['id'])) ApiError::fail(409, 'err.duplicate');
    $company = Db::get('SELECT id FROM companies WHERE owner_id = ?', $o['seller_id']);
    $rid = Db::insert('reviews', ['seller_id' => $o['seller_id'], 'company_id' => $company['id'] ?? null, 'author_id' => $u['id'], 'order_id' => $o['id'], 'rating' => $v['rating'], 'text' => $v['text'] ?? null]);
    HemuOrders::refreshRating($o['seller_id']);
    Notify::notify((int) $o['seller_id'], 'review', ['rating' => $v['rating'], 'name' => $u['name'] ?: '—', 'review_id' => $rid], '/dashboard');
    return response()->json(['id' => $rid, 'rating' => $v['rating'], 'text' => $v['text'] ?? null], 201);
})->where('id', '[0-9]+');
