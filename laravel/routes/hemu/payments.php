<?php

// src/routes/payments.js — e'lonni ko'tarish, tariflar, galochka, do'kon tarifi, to'lovlar, Click/Payme
use App\Hemu\{ApiError, Auth, Cfg, Ctx, Db, Files, Http, I18n, Money, Notify, Payments as Pay, Store, Util};
use Illuminate\Support\Facades\Route;

final class HemuPay
{
    const TOPS = ['top', 'highlight', 'combo'];

    public static function isCompany(?int $uid): bool
    {
        return (bool) ($uid && Db::get('SELECT 1 FROM companies WHERE owner_id = ? AND blocked = 0', $uid));
    }

    public static function priceOf(string $pkg)
    {
        return in_array($pkg, Pay::TIERS, true) ? Cfg::get("prices.tier.$pkg") : Cfg::get("prices.promo.$pkg");
    }

    public static function pc(): string
    {
        return Cfg::get('prices.promoCurrency') ?: 'USD';
    }

    public static function promoPrice($amount): array
    {
        $cur = Ctx::$currency;
        $v = Money::roundNice(Money::convert($amount, self::pc(), $cur), $cur);
        return ['amount' => $v, 'currency' => $cur, 'formatted' => Money::formatAmount($v, $cur, Ctx::$lang), 'uzs' => Money::roundNice(Money::convert($amount, self::pc(), 'UZS'), 'UZS')];
    }

    public static function priceView($usd): array
    {
        $cur = Ctx::$currency;
        $a = Pay::priceIn($usd, $cur);
        return ['amount' => $a, 'currency' => $cur, 'formatted' => Money::formatAmount($a, $cur, Ctx::$lang), 'uzs' => Pay::priceIn($usd, 'UZS')];
    }

    public static function createManual(string $purpose, $usd, int $months): array
    {
        $u = Ctx::$user;
        $cur = Ctx::$currency ?: 'USD';
        $amount = Pay::priceIn($usd, $cur);
        foreach (Db::all("SELECT id, meta FROM payments WHERE user_id = ? AND purpose = ? AND provider = 'admin' AND status = 'pending'", $u['id'], $purpose) as $p) {
            if (empty((Http::parseJson($p['meta'], []) ?: [])['claimed_at'])) Db::run("UPDATE payments SET status = 'cancelled' WHERE id = ?", $p['id']);
        }
        $id = Db::insert('payments', ['user_id' => $u['id'], 'purpose' => $purpose, 'meta' => ['months' => $months, 'usd' => $usd], 'amount' => $amount, 'currency' => $cur, 'provider' => 'admin']);
        return ['id' => $id, 'amount' => $amount, 'currency' => $cur, 'provider' => 'admin', 'status' => 'pending', 'pay_url' => Cfg::get('siteUrl') . "/payments/$id"];
    }

    public static function pendingManual(?int $uid, string $purpose): ?int
    {
        if (!$uid) return null;
        $id = Db::val("SELECT id FROM payments WHERE user_id = ? AND purpose = ? AND provider = 'admin' AND status = 'pending' ORDER BY id DESC LIMIT 1", $uid, $purpose);
        return $id ? (int) $id : null;
    }

    public static function view(array $p): array
    {
        $lang = Ctx::$lang;
        $meta = Http::parseJson($p['meta'], []) ?: [];
        $title = I18n::t($lang, "pp.{$p['purpose']}");
        if ($p['purpose'] === 'promo') $title .= ' · ' . I18n::t($lang, 'promo.' . ($meta['package'] ?? ''));
        if ($p['purpose'] === 'plan') $title .= ' · ' . I18n::t($lang, 'plan.' . ($meta['plan'] ?? '')) . ' × ' . (($meta['months'] ?? null) ?: 1);
        if (in_array($p['purpose'], ['badge', 'store'], true)) $title .= ' × ' . (($meta['months'] ?? null) ?: 1);
        $ref = null;
        if (in_array($p['purpose'], ['promo', 'inspection'], true)) {
            $lid = $p['purpose'] === 'promo' ? $p['ref_id'] : Db::val('SELECT listing_id FROM inspections WHERE id = ?', $p['ref_id']);
            $l = $lid ? Db::get('SELECT id, title FROM listings WHERE id = ?', $lid) : null;
            $ref = $l ? ['type' => 'listing', 'id' => (int) $l['id'], 'title' => $l['title']] : null;
        }
        if ($p['purpose'] === 'escrow') {
            $o = Db::get('SELECT id, number, title FROM orders WHERE id = ?', $p['ref_id']);
            $ref = $o ? ['type' => 'order', 'id' => (int) $o['id'], 'title' => "{$o['number']} · {$o['title']}"] : null;
        }
        $v = [
            'id' => (int) $p['id'], 'purpose' => $p['purpose'], 'title' => $title, 'ref' => $ref, 'amount' => Util::num($p['amount']), 'currency' => $p['currency'],
            'formatted' => Money::formatAmount(Util::num($p['amount']), $p['currency'], $lang), 'provider' => $p['provider'], 'status' => $p['status'],
            'created_at' => $p['created_at'], 'paid_at' => $p['paid_at'], 'dev' => $p['provider'] === 'dev' && Cfg::get('paymentsDev'),
        ];
        if ($p['provider'] === 'admin') {
            $v['manual'] = [
                'note' => ($meta['note'] ?? null) ?: '', 'claimed_at' => ($meta['claimed_at'] ?? null) ?: null, 'reject_reason' => $meta['reject_reason'] ?? null,
                'usd' => ($meta['usd'] ?? null) ?: null, 'card' => Cfg::get('manualPay.card') ?: '', 'holder' => Cfg::get('manualPay.holder') ?: '', 'info' => Cfg::get('manualPay.info') ?: '',
                'phone' => Cfg::get('supportPhone') ?: '', 'telegram' => Cfg::get('supportTelegram') ?: '',
            ];
        }
        return $v;
    }

    public static function load($id): array
    {
        $p = Db::get('SELECT * FROM payments WHERE id = ?', (int) $id);
        if (!$p) ApiError::notFound();
        return $p;
    }
}

Route::get('/payment-providers', fn () => Pay::providers());

Route::get('/promo/packages', function () {
    $uid = Ctx::uid();
    $co = HemuPay::isCompany($uid);
    $lang = Ctx::$lang;
    $items = [];
    foreach (($co || !$uid) ? Pay::TIERS : [] as $p) $items[] = ['id' => $p, 'group' => 'business', 'name' => I18n::t($lang, "promo.$p"), 'place' => I18n::t($lang, "promo.{$p}_place"), 'days' => Cfg::get("prices.tierDays.$p"), 'price' => HemuPay::promoPrice(Cfg::get("prices.tier.$p"))];
    foreach (Cfg::get('promoTop') ? HemuPay::TOPS : [] as $p) $items[] = ['id' => $p, 'group' => 'top', 'name' => I18n::t($lang, "promo.$p"), 'place' => I18n::t($lang, "promo.{$p}_place"), 'days' => Cfg::get('prices.promoDays'), 'price' => HemuPay::promoPrice(Cfg::get("prices.promo.$p"))];
    return [
        'days' => Cfg::get('prices.promoDays'), 'is_company' => $co, 'items' => $items,
        'credits' => $uid && (Cfg::get('promoTop') || $co) ? Pay::activePlan($uid)['top_credits'] : 0,
        'providers' => Pay::providers(),
    ];
});

Route::post('/listings/{id}/promote', function ($id) {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['package' => ['type' => 'enum', 'values' => array_merge(Pay::TIERS, HemuPay::TOPS), 'required' => true], 'provider' => ['type' => 'enum', 'values' => array_merge(Pay::PROVIDER_IDS, ['credit']), 'required' => true]]);
    $l = Db::get('SELECT * FROM listings WHERE id = ?', (int) $id);
    if (!$l) ApiError::notFound();
    if ((int) $l['user_id'] !== (int) $u['id']) ApiError::forbidden();
    if (!in_array($l['status'], ['active', 'moderation'], true)) ApiError::fail(409, 'err.invalid_status');
    $isTier = in_array($v['package'], Pay::TIERS, true);
    if ($isTier && !HemuPay::isCompany((int) $u['id'])) ApiError::fail(403, 'err.company_only');
    if (in_array($v['package'], HemuPay::TOPS, true) && !Cfg::get('promoTop')) ApiError::fail(403, 'err.company_only');
    $rank = ['vip' => 3, 'gold' => 2, 'premium' => 1];
    if ($isTier && $l['tier'] && ($l['tier_until'] ?? '') > Util::now() && ($rank[$l['tier']] ?? 0) > $rank[$v['package']]) ApiError::fail(409, 'err.tier_higher', ['tier' => $l['tier'], 'until' => $l['tier_until']]);
    // Tugma ikki marta bosilsa: bir vaqtdagi so'rovlar navbat bilan (pul bir marta yechiladi)
    $lock = \Illuminate\Support\Facades\Cache::lock("promote:{$u['id']}:{$l['id']}", 15);
    $lock->block(10);
    app()->terminating(fn () => $lock->release());
    foreach (Db::all("SELECT * FROM payments WHERE purpose = 'promo' AND user_id = ? AND ref_id = ? AND status = 'paid' AND created_at > ? ORDER BY id DESC", $u['id'], $l['id'], Util::now('-60 seconds')) as $dup) {
        if (((Http::parseJson($dup['meta'], []) ?: [])['package'] ?? null) !== $v['package']) continue;
        return ['id' => (int) $dup['id'], 'amount' => Util::num($dup['amount']), 'currency' => $dup['currency'], 'provider' => $dup['provider'], 'status' => 'paid', 'duplicate' => true];
    }
    if ($v['provider'] === 'credit') {
        $plan = Pay::activePlan((int) $u['id']);
        $creditPkg = HemuPay::isCompany((int) $u['id']) ? 'premium' : 'top';
        if ($v['package'] !== $creditPkg || $plan['top_credits'] < 1) ApiError::fail(402, 'err.plan_limit');
        Db::tx(function () use ($u, $l, $creditPkg) {
            Db::run('UPDATE user_plans SET top_credits = top_credits - 1 WHERE user_id = ?', $u['id']);
            Pay::applyPromotion((int) $l['id'], $creditPkg);
        });
        return ['status' => 'paid', 'listing_id' => (int) $l['id']];
    }
    $p = Pay::create($u, ['purpose' => 'promo', 'refId' => $l['id'], 'meta' => ['package' => $v['package']], 'amount' => HemuPay::priceOf($v['package']), 'currency' => HemuPay::pc(), 'provider' => $v['provider']]);
    return response()->json($p, 201);
})->where('id', '[0-9]+');

Route::get('/plans', function () {
    $uid = Ctx::uid();
    $cur = $uid ? Pay::activePlan($uid) : ['plan' => 'free'];
    $used = $uid ? (int) Db::val("SELECT COUNT(*) FROM listings WHERE user_id = ? AND status IN ('active', 'moderation')", $uid) : 0;
    $lang = Ctx::$lang;
    return [
        'current' => $cur + ['name' => I18n::t($lang, "plan.{$cur['plan']}"), 'listings_used' => $used, 'listings_limit' => null],
        'items' => [
            ['id' => 'free', 'name' => I18n::t($lang, 'plan.free'), 'price' => null, 'listings_limit' => null, 'top_credits' => 0],
            ['id' => 'business', 'name' => I18n::t($lang, 'plan.business'), 'price' => HemuPay::priceView(Cfg::get('prices.plan.business')), 'listings_limit' => null, 'top_credits' => Cfg::get('businessTopCredits')],
        ],
        'providers' => Pay::providers(),
    ];
});

Route::post('/plans/subscribe', function () {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['plan' => ['type' => 'enum', 'values' => ['business'], 'required' => true], 'months' => ['type' => 'int', 'min' => 1, 'max' => 12], 'provider' => ['type' => 'enum', 'values' => Pay::PROVIDER_IDS, 'required' => true]]);
    $m = ($v['months'] ?? null) ?: 1;
    return response()->json(Pay::create($u, ['purpose' => 'plan', 'meta' => ['plan' => $v['plan'], 'months' => $m], 'usd' => Cfg::get("prices.plan.{$v['plan']}") * $m, 'provider' => $v['provider'], 'currency' => Ctx::$currency]), 201);
});

Route::get('/badge', function () {
    $uid = Ctx::uid();
    $u = $uid ? Db::get('SELECT badge_until FROM users WHERE id = ?', $uid) : null;
    $active = $u && ($u['badge_until'] ?? '') > Util::now();
    $c = $uid ? Db::get('SELECT * FROM companies WHERE owner_id = ?', $uid) : null;
    $pending = HemuPay::pendingManual($uid, 'badge');
    return [
        'price' => HemuPay::priceView(Cfg::get('prices.badge')),
        'status' => ['active' => $active, 'until' => $active ? $u['badge_until'] : null, 'by_docs' => ($c['verification'] ?? null) === 'verified', 'docs_pending' => ($c['verification'] ?? null) === 'pending', 'pending_payment' => $pending],
        'providers' => [['id' => 'admin', 'name' => 'Admin', 'currencies' => ['*']]],
    ];
});

Route::post('/badge/subscribe', function () {
    Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['months' => ['type' => 'int', 'min' => 1, 'max' => 12], 'provider' => ['type' => 'enum', 'values' => array_merge(Pay::PROVIDER_IDS, ['admin'])]]);
    $m = ($v['months'] ?? null) ?: 1;
    return response()->json(HemuPay::createManual('badge', Cfg::get('prices.badge') * $m, $m), 201);
});

Route::get('/store-plan', function () {
    $uid = Ctx::uid();
    $c = $uid ? Db::get('SELECT * FROM companies WHERE owner_id = ?', $uid) : null;
    $site = Cfg::get('siteUrl');
    return [
        'price' => HemuPay::priceView(Cfg::get('prices.store')),
        'has_company' => (bool) $c,
        'status' => ['active' => Store::isActive($c), 'until' => Store::isActive($c) ? $c['store_until'] : null, 'pending_payment' => HemuPay::pendingManual($uid, 'store')],
        'settings' => $c ? [
            'slug' => ($c['store_slug'] ?? null) ?: '', 'tagline' => ($c['store_tagline'] ?? null) ?: '', 'color' => ($c['store_color'] ?? null) ?: '', 'cover' => Files::url($c['cover'] ?? null),
            'pinned' => Store::pinnedIds($c), 'url' => !empty($c['store_slug']) ? "$site/s/{$c['store_slug']}" : "$site/company/{$c['id']}",
        ] : null,
        'colors' => Store::COLORS,
    ];
});

Route::post('/store-plan/subscribe', function () {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['months' => ['type' => 'int', 'min' => 1, 'max' => 12]]);
    if (!Db::get('SELECT 1 FROM companies WHERE owner_id = ?', $u['id'])) ApiError::fail(403, 'err.store_company');
    $m = ($v['months'] ?? null) ?: 1;
    return response()->json(HemuPay::createManual('store', Cfg::get('prices.store') * $m, $m), 201);
});

Route::post('/payments/{id}/claim', function ($id) {
    $u = Auth::requireAuth();
    $p = HemuPay::load($id);
    if ((int) $p['user_id'] !== (int) $u['id']) ApiError::forbidden();
    if ($p['provider'] !== 'admin' || $p['status'] !== 'pending') ApiError::fail(409, 'err.invalid_status');
    $v = Http::validate(Ctx::body(), ['note' => ['type' => 'string', 'max' => 300]]);
    $meta = Http::parseJson($p['meta'], []) ?: [];
    $again = !empty($meta['claimed_at']) && Util::ms() - Util::parseMs($meta['claimed_at'] . 'Z') < 600000;
    $meta['note'] = ($v['note'] ?? null) ?: (($meta['note'] ?? null) ?: '');
    $meta['claimed_at'] = Util::now();
    Db::run('UPDATE payments SET meta = ? WHERE id = ?', Db::json($meta), $p['id']);
    if (!$again) {
        foreach (Db::all("SELECT id FROM users WHERE role = 'admin'") as $a) {
            Notify::notify((int) $a['id'], 'badge_request', ['name' => $u['name'] ?: $u['phone'], 'purpose_key' => "pp.{$p['purpose']}", 'price_amount' => Util::num($p['amount']), 'price_currency' => $p['currency'], 'payment_id' => (int) $p['id']], '/admin/finance?tab=manual');
        }
    }
    return HemuPay::view(HemuPay::load($p['id']));
})->where('id', '[0-9]+');

Route::get('/payments', function () {
    $u = Auth::requireAuth();
    return array_map([HemuPay::class, 'view'], Db::all('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 100', $u['id']));
});

Route::get('/payments/{id}', function ($id) {
    $u = Auth::requireAuth();
    $p = HemuPay::load($id);
    if ((int) $p['user_id'] !== (int) $u['id'] && $u['role'] !== 'admin') ApiError::forbidden();
    return HemuPay::view($p);
})->where('id', '[0-9]+');

Route::post('/payments/{id}/dev-confirm', function ($id) {
    $u = Auth::requireAuth();
    if (!Cfg::get('paymentsDev')) ApiError::fail(403, 'err.forbidden');
    $p = HemuPay::load($id);
    if ((int) $p['user_id'] !== (int) $u['id'] || $p['provider'] !== 'dev') ApiError::forbidden();
    if ($p['status'] !== 'pending') ApiError::fail(409, 'err.invalid_status');
    return HemuPay::view(Pay::markPaid((int) $p['id'], 'dev-' . Util::ms()));
})->where('id', '[0-9]+');

Route::post('/payments/{id}/cancel', function ($id) {
    $u = Auth::requireAuth();
    $p = HemuPay::load($id);
    if ((int) $p['user_id'] !== (int) $u['id']) ApiError::forbidden();
    if ($p['status'] !== 'pending') ApiError::fail(409, 'err.invalid_status');
    Db::run("UPDATE payments SET status = 'cancelled' WHERE id = ?", $p['id']);
    return ['ok' => true];
})->where('id', '[0-9]+');

// ---------- Click SHOP API ----------
foreach (['prepare', 'complete'] as $action) {
    Route::post("/pay/click/$action", function () use ($action) {
        $b = Ctx::body();
        $base = ['click_trans_id' => $b['click_trans_id'] ?? null, 'merchant_trans_id' => $b['merchant_trans_id'] ?? null];
        $reply = fn ($error, $note, $extra = []) => response()->json($base + $extra + ['error' => $error, 'error_note' => $note]);
        if (!Pay::clickReady()) return $reply(-8, 'Not configured');
        $prep = $action === 'complete' ? Util::jsString($b['merchant_prepare_id'] ?? '') : '';
        if (!hash_equals(Pay::clickSign($b, $prep), Util::jsString($b['sign_string'] ?? ''))) return $reply(-1, 'SIGN CHECK FAILED');
        $p = Db::get('SELECT * FROM payments WHERE id = ?', (int) ($b['merchant_trans_id'] ?? 0));
        if (!$p || $p['provider'] !== 'click') return $reply(-5, 'Payment not found');
        if ($action === 'complete' && ((int) ($b['merchant_prepare_id'] ?? 0) !== (int) $p['id'] || ($p['provider_tx'] && $p['provider_tx'] !== Util::jsString($b['click_trans_id'] ?? '')))) return $reply(-6, 'Transaction does not exist');
        if (abs((float) ($b['amount'] ?? 0) - (float) $p['amount']) > 0.01) return $reply(-2, 'Incorrect amount');
        if ($p['status'] === 'paid') return $reply(-4, 'Already paid');
        if ($p['status'] === 'cancelled') return $reply(-9, 'Transaction cancelled');
        if ($action === 'prepare') {
            Db::run('UPDATE payments SET provider_tx = ? WHERE id = ?', Util::jsString($b['click_trans_id'] ?? ''), $p['id']);
            return $reply(0, 'Success', ['merchant_prepare_id' => (int) $p['id']]);
        }
        if ((float) ($b['error'] ?? 0) < 0) {
            Db::run("UPDATE payments SET status = 'cancelled' WHERE id = ?", $p['id']);
            return $reply(-9, 'Transaction cancelled');
        }
        Pay::markPaid((int) $p['id'], Util::jsString($b['click_trans_id'] ?? ''));
        return $reply(0, 'Success', ['merchant_confirm_id' => (int) $p['id']]);
    });
}

// ---------- Payme Merchant API (JSON-RPC) ----------
Route::post('/pay/payme', function () {
    $b = Ctx::body();
    $rid = $b['id'] ?? null;
    $method = $b['method'] ?? null;
    $params = is_array($b['params'] ?? null) ? $b['params'] : [];
    $PE = [
        'auth' => ['code' => -32504, 'message' => ['ru' => 'Недостаточно привилегий', 'uz' => 'Ruxsat yetarli emas', 'en' => 'Insufficient privilege']],
        'amount' => ['code' => -31001, 'message' => ['ru' => 'Неверная сумма', 'uz' => "Noto'g'ri summa", 'en' => 'Incorrect amount']],
        'account' => ['code' => -31050, 'message' => ['ru' => 'Платёж не найден', 'uz' => "To'lov topilmadi", 'en' => 'Payment not found'], 'data' => 'payment_id'],
        'busy' => ['code' => -31050, 'message' => ['ru' => 'Платёж уже обрабатывается', 'uz' => "To'lov allaqachon jarayonda", 'en' => 'Payment already in progress'], 'data' => 'payment_id'],
        'tx' => ['code' => -31003, 'message' => ['ru' => 'Транзакция не найдена', 'uz' => 'Tranzaksiya topilmadi', 'en' => 'Transaction not found']],
        'state' => ['code' => -31008, 'message' => ['ru' => 'Операция невозможна', 'uz' => "Amalni bajarib bo'lmaydi", 'en' => 'Unable to perform operation']],
        'cancelPerformed' => ['code' => -31007, 'message' => ['ru' => 'Заказ выполнен, отмена невозможна', 'uz' => "Buyurtma bajarilgan, bekor qilib bo'lmaydi", 'en' => 'Order completed, cannot cancel']],
        'method' => ['code' => -32601, 'message' => ['ru' => 'Метод не найден', 'uz' => 'Metod topilmadi', 'en' => 'Method not found']],
    ];
    $ok = fn ($r) => response()->json(['jsonrpc' => '2.0', 'id' => $rid, 'result' => $r]);
    $err = fn ($e) => response()->json(['jsonrpc' => '2.0', 'id' => $rid, 'error' => $e]);
    $expected = 'Basic ' . base64_encode('Paycom:' . Cfg::get('payme.key'));
    if (!Pay::paymeReady() || !hash_equals($expected, (string) (Ctx::header('authorization') ?? ''))) return $err($PE['auth']);
    $TO = 12 * 3600 * 1000;
    $txView = fn ($t) => ['create_time' => (int) $t['create_time'], 'perform_time' => (int) $t['perform_time'], 'cancel_time' => (int) $t['cancel_time'], 'transaction' => (string) $t['payment_id'], 'state' => (int) $t['state'], 'reason' => $t['reason'] !== null ? (int) $t['reason'] : null];
    $find = fn () => Db::get("SELECT * FROM payments WHERE id = ? AND provider = 'payme'", (int) ($params['account']['payment_id'] ?? 0));
    $tx = fn () => Db::get('SELECT * FROM payme_transactions WHERE id = ?', $params['id'] ?? null);
    $now = Util::ms();
    switch ($method) {
        case 'CheckPerformTransaction':
            $p = $find();
            if (!$p || $p['status'] !== 'pending') return $err($PE['account']);
            if ((int) Money::jsRound($p['amount'] * 100) !== (int) ($params['amount'] ?? -1)) return $err($PE['amount']);
            return $ok(['allow' => true]);
        case 'CreateTransaction':
            $ex = $tx();
            if ($ex) {
                if ((int) $ex['state'] !== 1) return $err($PE['state']);
                if ($now - $ex['create_time'] > $TO) { Db::run('UPDATE payme_transactions SET state = -1, reason = 4, cancel_time = ? WHERE id = ?', $now, $ex['id']); return $err($PE['state']); }
                return $ok(['create_time' => (int) $ex['create_time'], 'transaction' => (string) $ex['payment_id'], 'state' => (int) $ex['state']]);
            }
            $p = $find();
            if (!$p || $p['status'] !== 'pending') return $err($PE['account']);
            if ((int) Money::jsRound($p['amount'] * 100) !== (int) ($params['amount'] ?? -1)) return $err($PE['amount']);
            if (Db::get('SELECT 1 FROM payme_transactions WHERE payment_id = ? AND state = 1', $p['id'])) return $err($PE['busy']);
            Db::insert('payme_transactions', ['id' => $params['id'], 'payment_id' => $p['id'], 'amount' => (int) $params['amount'], 'state' => 1, 'create_time' => (int) ($params['time'] ?? 0) ?: $now]);
            $t = $tx();
            return $ok(['create_time' => (int) $t['create_time'], 'transaction' => (string) $p['id'], 'state' => 1]);
        case 'PerformTransaction':
            $t = $tx();
            if (!$t) return $err($PE['tx']);
            if ((int) $t['state'] === 2) return $ok(['transaction' => (string) $t['payment_id'], 'perform_time' => (int) $t['perform_time'], 'state' => 2]);
            if ((int) $t['state'] !== 1) return $err($PE['state']);
            if ($now - $t['create_time'] > $TO) { Db::run('UPDATE payme_transactions SET state = -1, reason = 4, cancel_time = ? WHERE id = ?', $now, $t['id']); return $err($PE['state']); }
            Db::run('UPDATE payme_transactions SET state = 2, perform_time = ? WHERE id = ?', $now, $t['id']);
            Pay::markPaid((int) $t['payment_id'], (string) $t['id']);
            return $ok(['transaction' => (string) $t['payment_id'], 'perform_time' => $now, 'state' => 2]);
        case 'CancelTransaction':
            $t = $tx();
            if (!$t) return $err($PE['tx']);
            if ($t['state'] < 0) return $ok(['transaction' => (string) $t['payment_id'], 'cancel_time' => (int) $t['cancel_time'], 'state' => (int) $t['state']]);
            if ((int) $t['state'] === 1) {
                Db::run('UPDATE payme_transactions SET state = -1, reason = ?, cancel_time = ? WHERE id = ?', $params['reason'] ?? null, $now, $t['id']);
                Db::run("UPDATE payments SET status = 'cancelled' WHERE id = ?", $t['payment_id']);
                return $ok(['transaction' => (string) $t['payment_id'], 'cancel_time' => $now, 'state' => -1]);
            }
            return $err($PE['cancelPerformed']);
        case 'CheckTransaction':
            $t = $tx();
            if (!$t) return $err($PE['tx']);
            return $ok($txView($t));
        case 'GetStatement':
            $rows = Db::all('SELECT * FROM payme_transactions WHERE create_time BETWEEN ? AND ? ORDER BY create_time', (int) ($params['from'] ?? 0), (int) ($params['to'] ?? 0));
            return $ok(['transactions' => array_map(fn ($t) => ['id' => $t['id'], 'time' => (int) $t['create_time'], 'amount' => (int) $t['amount'], 'account' => ['payment_id' => (string) $t['payment_id']]] + $txView($t), $rows)]);
        default:
            return $err($PE['method']);
    }
});
