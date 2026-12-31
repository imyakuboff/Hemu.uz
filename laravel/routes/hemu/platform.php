<?php

// src/routes/platform.js + src/routes/crm.js — hamyon, push, bannerlar, platforma ma'lumoti, sotuvchi CRM
use App\Hemu\{ApiError, Auth, Banners, Cfg, Ctx, Db, Http, I18n, Money, Payments as Pay, Store, Util, Wallet, WebPush};
use Illuminate\Support\Facades\Route;

final class HemuPlatform
{
    public static function txView(array $x): array
    {
        $cur = Ctx::$currency;
        $lang = Ctx::$lang;
        $r2 = fn ($v) => Util::num(Money::jsRound($v * 100) / 100);
        return [
            'id' => (int) $x['id'], 'kind' => $x['kind'], 'kind_label' => I18n::t($lang, "wk.{$x['kind']}"), 'sign' => $x['amount_usd'] > 0 ? '+' : '−',
            'amount_usd' => Util::num($x['amount_usd']), 'formatted' => Money::formatAmount($r2(Money::fromUsd(abs($x['amount_usd']), $cur)), $cur, $lang),
            'original' => $x['amount'] && $x['currency'] ? Money::formatAmount(Util::num($x['amount']), $x['currency'], $lang) : null,
            'balance_after' => Money::formatAmount($r2(Money::fromUsd($x['balance_after'], $cur)), $cur, $lang),
            'note' => $x['note'], 'payment_id' => $x['payment_id'], 'created_at' => $x['created_at'],
        ];
    }
}

final class HemuCrm
{
    const STAGES = ['new', 'talking', 'agreed', 'won', 'lost'];

    public static function hasAccess(array $u): bool
    {
        return $u['role'] === 'admin' || Store::isActive(Db::get('SELECT * FROM companies WHERE owner_id = ?', $u['id']));
    }

    public static function collect(int $sellerId, int $days): array
    {
        $since = Util::now("-$days days");
        $map = [];
        $get = function ($bid) use (&$map) { $map[$bid] ??= ['buyer_id' => (int) $bid, 'calls' => 0, 'messages' => 0, 'leads' => 0, 'last_at' => '', 'listings' => [], 'conversation_id' => null, 'last_text' => null]; return $bid; };
        $touch = function ($bid, $at, $lid, $title) use (&$map) { if ($at > $map[$bid]['last_at']) $map[$bid]['last_at'] = $at; if ($lid && !isset($map[$bid]['listings'][$lid])) $map[$bid]['listings'][$lid] = $title; };
        foreach (Db::all('SELECT p.buyer_id, p.listing_id, p.created_at, l.title FROM phone_reveal_log p JOIN listings l ON l.id = p.listing_id WHERE p.seller_id = ? AND p.created_at >= ? ORDER BY p.id', $sellerId, $since) as $x) {
            $b = $get($x['buyer_id']); $map[$b]['calls']++; $touch($b, $x['created_at'], $x['listing_id'], $x['title']);
        }
        foreach (Db::all('SELECT c.id, c.buyer_id, c.listing_id, c.last_message_at, l.title,
            (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id AND m.sender_id = c.buyer_id) AS n,
            (SELECT body FROM messages m WHERE m.conversation_id = c.id AND m.sender_id = c.buyer_id ORDER BY m.id DESC LIMIT 1) AS last_body
            FROM conversations c LEFT JOIN listings l ON l.id = c.listing_id WHERE c.seller_id = ? AND c.last_message_at >= ? ORDER BY c.id', $sellerId, $since) as $x) {
            if (!$x['n']) continue;
            $b = $get($x['buyer_id']);
            $map[$b]['messages'] += (int) $x['n'];
            if (!$map[$b]['conversation_id'] || $x['last_message_at'] >= $map[$b]['last_at']) { $map[$b]['conversation_id'] = (int) $x['id']; if ($x['last_body']) $map[$b]['last_text'] = $x['last_body']; }
            $touch($b, $x['last_message_at'], $x['listing_id'], $x['title']);
        }
        foreach (Db::all('SELECT x.buyer_id, x.listing_id, x.created_at, x.message, l.title FROM leads x JOIN listings l ON l.id = x.listing_id WHERE x.seller_id = ? AND x.created_at >= ? ORDER BY x.id', $sellerId, $since) as $x) {
            $b = $get($x['buyer_id']); $map[$b]['leads']++; if ($x['message'] && !$map[$b]['last_text']) $map[$b]['last_text'] = $x['message']; $touch($b, $x['created_at'], $x['listing_id'], $x['title']);
        }
        unset($map[$sellerId]);
        return array_values($map);
    }

    public static function view(array $c, int $sellerId): array
    {
        $u = Db::get('SELECT name, avatar FROM users WHERE id = ?', $c['buyer_id']) ?? [];
        $co = Db::get('SELECT name FROM companies WHERE owner_id = ?', $c['buyer_id']);
        $crm = Db::get('SELECT stage, note, remind_on FROM crm_contacts WHERE seller_id = ? AND buyer_id = ?', $sellerId, $c['buyer_id']);
        $ls = [];
        foreach (array_slice($c['listings'], 0, 3, true) as $id => $t) $ls[] = ['id' => (int) $id, 'title' => $t];
        return [
            'buyer_id' => $c['buyer_id'], 'name' => ($u['name'] ?? null) ?: null, 'company' => $co['name'] ?? null,
            'calls' => $c['calls'], 'messages' => $c['messages'], 'leads' => $c['leads'], 'last_at' => $c['last_at'],
            'last_text' => $c['last_text'] ? mb_substr((string) $c['last_text'], 0, 160) : null, 'listings' => $ls, 'conversation_id' => $c['conversation_id'],
            'stage' => ($crm['stage'] ?? null) ?: 'new', 'note' => ($crm['note'] ?? null) ?: '', 'remind_on' => ($crm['remind_on'] ?? null) ?: null,
        ];
    }
}

Route::get('/me/wallet', function () {
    $u = Auth::requireAuth();
    $pg = Http::paging(Ctx::query(), 30);
    return Wallet::view((int) $u['id'], Ctx::$currency, Ctx::$lang) + [
        'items' => array_map([HemuPlatform::class, 'txView'], Wallet::history((int) $u['id'], $pg['perPage'], $pg['offset'])),
        'providers' => Pay::providers(['topup' => true]),
    ];
});

Route::post('/me/wallet/topup', function () {
    $u = Auth::requireAuth();
    $v = Http::validate(Ctx::body(), ['amount' => ['type' => 'number', 'min' => 0.01, 'max' => 1e12, 'required' => true], 'provider' => ['type' => 'enum', 'values' => ['click', 'payme', 'dev'], 'required' => true]]);
    if (Money::toUsd($v['amount'], Ctx::$currency) < 1) ApiError::fail(422, 'err.validation', ['amount' => 'too_small']);
    return response()->json(Pay::create($u, ['purpose' => 'topup', 'amount' => $v['amount'], 'currency' => Ctx::$currency, 'provider' => $v['provider']]), 201);
});

Route::get('/push/key', fn () => ['public_key' => WebPush::publicKey()]);

Route::post('/me/push', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    if (!WebPush::subscribe((int) $u['id'], is_array($b['subscription'] ?? null) ? $b['subscription'] : $b, Ctx::header('user-agent'))) ApiError::fail(422, 'err.validation', ['subscription' => 'invalid']);
    return response()->json(['ok' => true], 201);
});

Route::delete('/me/push', function () {
    $u = Auth::requireAuth();
    WebPush::unsubscribe((int) $u['id'], Ctx::body()['endpoint'] ?? (Ctx::query()['endpoint'] ?? null));
    return ['ok' => true];
});

Route::get('/banners', fn () => Banners::active());

Route::get('/platform', fn () => [
    'announcement' => Cfg::get('announcement') ?: null, 'announcement_type' => Cfg::get('announcementType'),
    'support_phone' => Cfg::get('supportPhone') ?: null, 'support_telegram' => Cfg::get('supportTelegram') ?: null, 'support_email' => Cfg::get('supportEmail') ?: null,
    'registration_open' => Cfg::get('registrationOpen'), 'map_provider' => Cfg::get('mapProvider') ?: 'yandex', 'yandex_maps_key' => Cfg::get('yandexMapsKey') ?: null,
]);

// ---------- CRM ----------
Route::get('/crm', function () {
    $u = Auth::requireAuth();
    $d = (int) (Ctx::query()['days'] ?? 0);
    $days = in_array($d, [7, 30, 90, 365], true) ? $d : 30;
    $raw = HemuCrm::collect((int) $u['id'], $days);
    $summary = ['contacts' => count($raw), 'calls' => array_sum(array_column($raw, 'calls')), 'messages' => count(array_filter($raw, fn ($c) => $c['messages'])), 'leads' => array_sum(array_column($raw, 'leads'))];
    if (!HemuCrm::hasAccess($u)) return ['locked' => true, 'has_company' => (bool) Db::get('SELECT 1 FROM companies WHERE owner_id = ?', $u['id']), 'days' => $days, 'summary' => $summary];
    $items = array_map(fn ($c) => HemuCrm::view($c, (int) $u['id']), $raw);
    usort($items, fn ($a, $b) => strcmp($b['last_at'], $a['last_at']));
    $today = gmdate('Y-m-d');
    $stages = [];
    foreach (HemuCrm::STAGES as $s) $stages[$s] = count(array_filter($items, fn ($x) => $x['stage'] === $s));
    $won = $stages['won'];
    return [
        'locked' => false, 'days' => $days,
        'summary' => $summary + ['won' => $won, 'conversion' => $items ? Util::num(Money::jsRound($won / count($items) * 1000) / 10) : 0],
        'stages' => $stages,
        'reminders' => count(array_filter($items, fn ($x) => $x['remind_on'] && $x['remind_on'] <= $today && !in_array($x['stage'], ['won', 'lost'], true))),
        'items' => $items,
    ];
});

Route::patch('/crm/contacts/{buyerId}', function ($buyerId) {
    $u = Auth::requireAuth();
    if (!HemuCrm::hasAccess($u)) ApiError::fail(402, 'err.store_inactive');
    $bid = (int) $buyerId;
    if (!array_filter(HemuCrm::collect((int) $u['id'], 365), fn ($c) => $c['buyer_id'] === $bid)) ApiError::notFound();
    $v = Http::validate(Ctx::body(), ['stage' => ['type' => 'enum', 'values' => HemuCrm::STAGES], 'note' => ['type' => 'string', 'max' => 1000], 'remind_on' => ['type' => 'string', 'max' => 10, 'pattern' => '/^(\d{4}-\d{2}-\d{2})?$/']]);
    $cur = Db::get('SELECT * FROM crm_contacts WHERE seller_id = ? AND buyer_id = ?', $u['id'], $bid);
    $next = [
        'stage' => $v['stage'] ?? ($cur['stage'] ?? 'new'),
        'note' => array_key_exists('note', $v) ? (($v['note'] ?? null) ?: null) : ($cur['note'] ?? null),
        'remind_on' => array_key_exists('remind_on', $v) ? (($v['remind_on'] ?? null) ?: null) : ($cur['remind_on'] ?? null),
    ];
    Db::upsert('crm_contacts', ['seller_id' => $u['id'], 'buyer_id' => $bid] + $next + ['updated_at' => Util::now()], ['seller_id', 'buyer_id']);
    return ['buyer_id' => $bid] + $next;
});

Route::post('/crm/contacts/{buyerId}/chat', function ($buyerId) {
    $u = Auth::requireAuth();
    if (!HemuCrm::hasAccess($u)) ApiError::fail(402, 'err.store_inactive');
    $bid = (int) $buyerId;
    $c = null;
    foreach (HemuCrm::collect((int) $u['id'], 365) as $x) if ($x['buyer_id'] === $bid) $c = $x;
    if (!$c) ApiError::notFound();
    if ($c['conversation_id']) return ['id' => $c['conversation_id']];
    $lid = array_key_first($c['listings']);
    $conv = $lid ? Db::get('SELECT id FROM conversations WHERE listing_id = ? AND buyer_id = ? AND seller_id = ?', $lid, $bid, $u['id'])
        : Db::get('SELECT id FROM conversations WHERE listing_id IS NULL AND buyer_id = ? AND seller_id = ?', $bid, $u['id']);
    $id = $conv ? (int) $conv['id'] : Db::insert('conversations', ['listing_id' => $lid, 'buyer_id' => $bid, 'seller_id' => $u['id']]);
    return ['id' => $id];
});
