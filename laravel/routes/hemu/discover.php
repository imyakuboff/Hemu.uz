<?php

// src/routes/discover.js — model katalogi, aqlli qidiruv, bo'limlar, zayavkaga mos e'lonlar, hisob-faktura PDF
use App\Hemu\{ApiError, Auth, Categories, Ctx, Db, Files, I18n, Listings as L, Models as M, Money, People as P};
use Illuminate\Support\Facades\Route;

final class HemuDiscover
{
    public static function cardsOf(array $ids): array
    {
        return $ids ? L::cardsByIds('SELECT l.* FROM listings l WHERE l.id IN (' . Db::in($ids) . ') ORDER BY l.bumped_at DESC, l.id DESC', $ids, L::ctx()) : [];
    }
}

Route::get('/models', fn () => ['brands' => array_slice(M::index()['brands'], 0, 300)]);

Route::get('/models/{brand}', function ($brand) {
    $f = M::find($brand);
    if (empty($f['brand'])) ApiError::notFound();
    $b = $f['brand'];
    $ids = M::equipmentRows($b, null);
    return ['brand' => ['slug' => $b['slug'], 'name' => $b['name'], 'count' => $b['count']], 'models' => $b['models'], 'stats' => M::stats($ids, Ctx::$currency, Ctx::$lang),
        'listings' => HemuDiscover::cardsOf(array_slice($ids, 0, 24)), 'parts' => HemuDiscover::cardsOf(M::partRows($b, null, 8))];
});

Route::get('/models/{brand}/{model}', function ($brand, $model) {
    $f = M::find($brand, $model);
    if (empty($f['brand']) || empty($f['model'])) ApiError::notFound();
    [$b, $m] = [$f['brand'], $f['model']];
    $ids = M::equipmentRows($b, $m);
    return [
        'brand' => ['slug' => $b['slug'], 'name' => $b['name']], 'model' => ['slug' => $m['slug'], 'name' => $m['name'], 'count' => $m['count']],
        'stats' => M::stats($ids, Ctx::$currency, Ctx::$lang), 'listings' => HemuDiscover::cardsOf(array_slice($ids, 0, 24)), 'parts' => HemuDiscover::cardsOf(M::partRows($b, $m, 12)),
        'mechanics' => array_map(fn ($s) => P::specialistView($s), M::mechanicRows($b)),
        'related' => array_slice(array_values(array_filter($b['models'], fn ($x) => $x['slug'] !== $m['slug'])), 0, 12),
    ];
});

Route::get('/search/suggest', function () {
    $raw = mb_substr(trim((string) (Ctx::query()['q'] ?? '')), 0, 80);
    $q = I18n::normalizeSearch($raw);
    $ctx = ['lang' => Ctx::$lang, 'currency' => Ctx::$currency, 'favs' => null];
    if (mb_strlen($q) < 2) {
        return ['q' => $raw, 'total' => 0, 'categories' => [], 'brands' => [], 'listings' => [], 'queries' => array_column(Db::all('SELECT display FROM search_log WHERE results > 0 ORDER BY n DESC, last_at DESC LIMIT 8'), 'display')];
    }
    $toks = array_slice(array_values(array_filter(explode(' ', $q))), 0, 6);
    $vars = array_map([I18n::class, 'searchVariants'], $toks);
    $where = implode(' AND ', array_map(fn ($vs) => '(' . implode(' OR ', array_fill(0, count($vs), 'l.search_text LIKE ?')) . ')', $vars));
    $params = array_map(fn ($x) => "%$x%", array_merge(...$vars));
    $total = (int) Db::val("SELECT COUNT(*) FROM listings l WHERE l.status = 'active' AND $where", $params);
    $listings = array_map(fn ($l) => ['id' => (int) $l['id'], 'title' => $l['title'], 'price' => L::card($l, $ctx)['price']['formatted'], 'cover' => Files::url($l['cover'])],
        Db::all('SELECT ' . L::CARD_COLS . " FROM listings l WHERE l.status = 'active' AND $where ORDER BY l.views DESC, l.id DESC LIMIT 5", $params));
    $counts = [];
    foreach (Db::all("SELECT subcategory_id AS id, COUNT(*) AS n FROM listings WHERE status = 'active' GROUP BY subcategory_id") as $x) $counts[$x['id']] = (int) $x['n'];
    $cats = [];
    foreach (Categories::load()['roots'] as $root) {
        foreach (array_merge([$root], $root['children']) as $c) {
            $hit = true;
            foreach ($vars as $vs) { $any = false; foreach ($vs as $tk) if (str_contains($c['searchText'], $tk)) $any = true; if (!$any) { $hit = false; break; } }
            if ($hit) $cats[] = ['slug' => $c['slug'], 'name' => I18n::pick($c['names'], Ctx::$lang), 'parent' => $c['parent_id'] ? I18n::pick($root['names'], Ctx::$lang) : null, 'count' => $counts[$c['id']] ?? 0];
        }
    }
    $brands = [];
    foreach (Db::all("SELECT MIN(brand) AS brand, COUNT(*) AS n FROM listings WHERE status = 'active' AND brand IS NOT NULL GROUP BY LOWER(brand) ORDER BY n DESC, MIN(id) ASC") as $b) {
        if (str_starts_with(I18n::normalizeSearch($b['brand']), $toks[0])) $brands[] = ['name' => $b['brand'], 'count' => (int) $b['n']];
        if (count($brands) >= 4) break;
    }
    $queries = array_column(Db::all('SELECT display FROM search_log WHERE q LIKE ? AND q != ? AND results > 0 ORDER BY n DESC, last_at DESC LIMIT 5', "%{$toks[0]}%", $q), 'display');
    return ['q' => $raw, 'total' => $total, 'categories' => array_slice($cats, 0, 5), 'brands' => $brands, 'listings' => $listings, 'queries' => $queries];
});

Route::get('/sections', function () {
    $n = fn ($sql) => (int) Db::val($sql);
    return [
        'transportsale' => $n("SELECT COUNT(*) FROM listings WHERE status = 'active' AND kind = 'equipment' AND deal_type = 'sale'"),
        'transportrental' => $n("SELECT COUNT(*) FROM listings WHERE status = 'active' AND deal_type = 'rent'"),
        'sparepart' => $n("SELECT COUNT(*) FROM listings WHERE status = 'active' AND kind = 'part'"),
        'driver' => $n("SELECT COUNT(*) FROM specialists WHERE status = 'active' AND kind = 'driver'") + $n("SELECT COUNT(*) FROM jobs WHERE status = 'open' AND kind = 'driver'"),
        'mechanic' => $n("SELECT COUNT(*) FROM specialists WHERE status = 'active' AND kind = 'mechanic'") + $n("SELECT COUNT(*) FROM jobs WHERE status = 'open' AND kind = 'mechanic'"),
        'application' => $n("SELECT COUNT(*) FROM requests WHERE status = 'open'"),
    ];
});

Route::get('/requests/{id}/matches', function ($id) {
    $x = Db::get('SELECT * FROM requests WHERE id = ?', (int) $id);
    if (!$x || ($x['status'] !== 'open' && Ctx::uid() !== (int) $x['user_id'])) ApiError::notFound();
    $budget = $x['budget_max'] ? Money::toUsd((float) $x['budget_max'], $x['currency'] ?: 'USD') : null;
    $order = $budget ? '(CASE WHEN l.price_usd <= ? THEN 1 ELSE 0 END) DESC, ABS(COALESCE(l.price_usd, 0) - ?) ASC' : 'l.views DESC';
    $p = [$x['user_id'], $x['subcategory_id'], $x['category_id'], $x['subcategory_id'], $x['country']];
    if ($budget) array_push($p, $budget * 1.1, $budget);
    return L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' AND l.user_id != ? AND (l.subcategory_id = ? OR l.category_id = ?)
        ORDER BY (CASE WHEN l.subcategory_id = ? THEN 1 ELSE 0 END) DESC, (CASE WHEN l.country = ? THEN 1 ELSE 0 END) DESC, $order, l.id DESC LIMIT 8", $p, L::ctx());
})->where('id', '[0-9]+');

// ---------- Hisob-faktura PDF (dompdf, DejaVu shrifti — kirill va o'zbek harflari) ----------
Route::get('/orders/{id}/invoice.pdf', function ($id) {
    $me = Auth::requireAuth();
    $o = Db::get('SELECT * FROM orders WHERE id = ?', (int) $id);
    if (!$o) ApiError::notFound();
    if ((int) $o['buyer_id'] !== (int) $me['id'] && (int) $o['seller_id'] !== (int) $me['id'] && $me['role'] !== 'admin') ApiError::forbidden();
    $L = [
        'ru' => ['title' => 'СЧЁТ НА ОПЛАТУ', 'date' => 'Дата', 'seller' => 'Поставщик', 'buyer' => 'Покупатель', 'tin' => 'ИНН', 'addr' => 'Адрес', 'phone' => 'Тел.', 'item' => 'Наименование', 'qty' => 'Кол-во', 'price' => 'Цена', 'sum' => 'Сумма', 'delivery' => 'Доставка', 'vat' => 'В т.ч. НДС', 'total' => 'Итого к оплате', 'sign' => 'Руководитель / Бухгалтер', 'note' => 'Счёт сформирован на площадке HEMU.UZ'],
        'uz' => ['title' => "TO'LOV UCHUN HISOB-FAKTURA", 'date' => 'Sana', 'seller' => 'Yetkazib beruvchi', 'buyer' => 'Xaridor', 'tin' => 'STIR', 'addr' => 'Manzil', 'phone' => 'Tel.', 'item' => 'Nomi', 'qty' => 'Soni', 'price' => 'Narxi', 'sum' => 'Summa', 'delivery' => 'Yetkazib berish', 'vat' => 'Shu jumladan QQS', 'total' => "To'lovga jami", 'sign' => 'Rahbar / Buxgalter', 'note' => 'Hisob HEMU.UZ platformasida yaratildi'],
        'en' => ['title' => 'INVOICE', 'date' => 'Date', 'seller' => 'Supplier', 'buyer' => 'Buyer', 'tin' => 'Tax ID', 'addr' => 'Address', 'phone' => 'Phone', 'item' => 'Item', 'qty' => 'Qty', 'price' => 'Price', 'sum' => 'Amount', 'delivery' => 'Delivery', 'vat' => 'incl. VAT', 'total' => 'Total due', 'sign' => 'Director / Accountant', 'note' => 'Generated on the HEMU.UZ platform'],
    ];
    $lang = in_array(Ctx::$lang, ['uz', 'en'], true) ? Ctx::$lang : 'ru';
    $lab = $L[Ctx::$lang] ?? $L['ru'];
    $fmt = fn ($n) => Money::formatAmount(\App\Hemu\Util::num($n), $o['currency'], $lang);
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $party = function ($uid) {
        $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $uid);
        $u = Db::get('SELECT name, phone, email FROM users WHERE id = ?', $uid);
        return $c ? ['name' => $c['name'], 'tin' => $c['tin'], 'addr' => implode(', ', array_filter([$c['city'], $c['address']])), 'phone' => $c['phone'] ?: $u['phone']] : ['name' => $u['name'] ?: $u['phone'], 'tin' => null, 'addr' => null, 'phone' => $u['phone']];
    };
    $block = function ($title, $p) use ($lab, $e) {
        $rows = '';
        foreach ([[$lab['tin'], $p['tin']], [$lab['addr'], $p['addr']], [$lab['phone'], $p['phone']]] as [$k, $v]) if ($v) $rows .= "<div><span class=m>{$e($k)}:</span> {$e($v)}</div>";
        return "<tr><td class=lbl>{$e($title)}</td><td><b>{$e($p['name'] ?: '—')}</b>$rows</td></tr>";
    };
    $vatRate = $o['listing_id'] ? ((float) Db::val('SELECT vat_rate FROM listings WHERE id = ?', $o['listing_id']) ?: 0) : 0;
    $vat = $vatRate ? round($o['total'] * $vatRate / (100 + $vatRate), 2) : 0;
    $tot = '';
    if ((float) $o['delivery_cost']) $tot .= "<tr><td>{$e($lab['delivery'])}</td><td>{$e($fmt($o['delivery_cost']))}</td></tr>";
    if ($vat) $tot .= "<tr><td>{$e($lab['vat'])} {$vatRate}%</td><td>{$e($fmt($vat))}</td></tr>";
    $html = "<html><head><meta charset=utf-8><style>
        body{font-family:'DejaVu Sans',sans-serif;font-size:10pt;color:#222}h1{font-size:15pt;color:#12243a;margin:24px 0 2px}.logo{color:#0e3352;font-size:18pt;font-weight:bold}
        .m{color:#666}table{width:100%;border-collapse:collapse}.lbl{width:110px;font-weight:bold;color:#12243a;vertical-align:top;padding:6px 0}
        .it th{background:#eef3f8;color:#12243a;font-size:9pt;text-align:left;padding:6px}.it td{padding:8px 6px;border-bottom:1px solid #d8e0e8}
        .tt td{text-align:right;padding:3px 0}.tt .big td{font-weight:bold;font-size:12pt;color:#12243a}.note{position:fixed;bottom:0;width:100%;text-align:center;color:#888;font-size:8pt}
        </style></head><body><div class=logo>HEMU.UZ</div><h1>{$e($lab['title'])} № {$e($o['number'])}</h1><div class=m>{$e($lab['date'])}: {$e(substr($o['created_at'], 0, 10))}</div><br>
        <table>{$block($lab['seller'], $party($o['seller_id']))}{$block($lab['buyer'], $party($o['buyer_id']))}</table><br>
        <table class=it><tr><th>{$e($lab['item'])}</th><th>{$e($lab['qty'])}</th><th>{$e($lab['price'])}</th><th>{$e($lab['sum'])}</th></tr>
        <tr><td>{$e($o['title'])}</td><td>{$e($o['qty'])}</td><td>{$e($fmt($o['unit_price']))}</td><td>{$e($fmt($o['unit_price'] * $o['qty']))}</td></tr></table><br>
        <table class=tt>$tot<tr class=big><td>{$e($lab['total'])}</td><td style='width:160px'>{$e($fmt($o['total']))}</td></tr></table>
        <br><br><br><div class=m>{$e($lab['sign'])}</div><div style='border-bottom:1px solid #bbb;width:220px;height:30px'></div><div class=note>{$e($lab['note'])}</div></body></html>";
    $pdf = new \Dompdf\Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"invoice-{$o['number']}.pdf\""]);
})->where('id', '[0-9]+');
