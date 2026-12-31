<?php

// src/routes/meta.js
use App\Hemu\{ApiError, Categories, Cfg, Ctx, Db, Geo, I18n, Mail, Money, Payments, Util};
use Illuminate\Support\Facades\Route;

function hemu_cat_counts(): array
{
    $map = [];
    foreach (Db::all("SELECT category_id, subcategory_id, COUNT(*) AS n FROM listings WHERE status = 'active' GROUP BY category_id, subcategory_id") as $x) {
        $map[$x['category_id']] = ($map[$x['category_id']] ?? 0) + $x['n'];
        if ($x['subcategory_id']) $map[$x['subcategory_id']] = ($map[$x['subcategory_id']] ?? 0) + $x['n'];
    }
    return $map;
}

function hemu_cat_tree(string $lang, $q): array
{
    $counts = hemu_cat_counts();
    $needle = $q ? I18n::normalizeSearch($q) : null;
    $out = [];
    foreach (Categories::load()['roots'] as $root) {
        $rootHit = !$needle || str_contains($root['searchText'], $needle);
        $children = [];
        foreach ($root['children'] as $c) {
            if ($rootHit || str_contains($c['searchText'], $needle)) {
                $children[] = ['id' => (int) $c['id'], 'slug' => $c['slug'], 'name' => I18n::pick($c['names'], $lang), 'count' => $counts[$c['id']] ?? 0];
            }
        }
        if (!$rootHit && !$children) continue;
        $out[] = ['id' => (int) $root['id'], 'slug' => $root['slug'], 'kind' => $root['kind'], 'icon' => $root['icon'], 'name' => I18n::pick($root['names'], $lang), 'count' => $counts[$root['id']] ?? 0, 'children' => $children];
    }
    return $out;
}

Route::get('/meta', function () {
    $lang = Ctx::$lang;
    $rates = Money::getRates();
    $t = fn ($prefix, $vals) => array_map(fn ($v) => ['value' => $v, 'label' => I18n::t($lang, "$prefix.$v")], $vals);
    return [
        'lang' => $lang,
        'dir' => I18n::byCode($lang)['dir'],
        'currency' => Ctx::$currency,
        'country' => Ctx::$country,
        'languages' => array_map(fn ($l) => ['code' => $l['code'], 'name' => $l['name'], 'dir' => $l['dir'], 'locale' => $l['locale']], I18n::languages()),
        'countries' => array_map(fn ($c) => ['code' => $c['code'], 'name' => Geo::countryName($c['code'], $lang), 'flag' => $c['flag'], 'currency' => $c['currency'],
            'dial_code' => "+{$c['dial']}", 'phone_digits' => $c['nsn'][0], 'default_lang' => $c['lang']], Geo::countries()),
        'currencies' => array_map(fn ($code) => ['code' => $code, 'name' => Geo::currencyName($code, $lang), 'per_usd' => $rates[$code]], Geo::currencyCodes()),
        'deal_types' => $t('deal', ['sale', 'rent']),
        'conditions' => $t('cond', ['new', 'used']),
        'price_units' => array_map(fn ($v) => ['value' => $v, 'label' => $v === 'total' ? null : I18n::t($lang, "unit.$v")], ['total', 'hour', 'day', 'shift', 'ton', 'm3', 'piece', 'bag', 'load']),
        'listing_statuses' => $t('ls', ['draft', 'moderation', 'active', 'rejected', 'archived', 'sold', 'deleted']),
        'order_statuses' => $t('os', ['new', 'confirmed', 'shipped', 'delivered', 'completed', 'cancelled']),
        'lead_statuses' => $t('lead', ['new', 'awaiting', 'negotiating', 'closed']),
        'sorts' => ['new', 'price_asc', 'price_desc', 'popular', 'shared', 'year_desc', 'distance'],
        'escrow_fee_pct' => Cfg::get('escrowFeePct'),
        'listing_moderation' => (bool) Cfg::get('listingModeration'),
        'payment_providers' => Payments::providers(),
        'auth' => ['email_otp' => Mail::enabled() || (bool) (Cfg::get('otpDevEcho') || Cfg::get('otpTestRegistration'))],
    ] + (\App\Hemu\Realtime::enabled() ? ['realtime' => \App\Hemu\Realtime::clientConfig()] : []);
});

Route::get('/i18n/{lang}', function (string $lang) {
    if (!I18n::byCode($lang)) ApiError::notFound();
    $out = [];
    foreach (\App\Hemu\Data::get('messages') as $k => $v) $out[$k] = I18n::pick($v, $lang);
    return $out;
});

Route::get('/geo/countries', fn () => array_map(fn ($c) => ['code' => $c['code'], 'name' => Geo::countryName($c['code'], Ctx::$lang), 'flag' => $c['flag'], 'currency' => $c['currency'], 'dial_code' => "+{$c['dial']}"], Geo::countries()));

Route::get('/geo/countries/{code}/regions', function (string $code) {
    $code = strtoupper($code);
    if (!Geo::country($code)) ApiError::notFound();
    $counts = [];
    foreach (Db::all("SELECT region, COUNT(*) AS n FROM listings WHERE status = 'active' AND country = ? GROUP BY region", $code) as $x) $counts[$x['region']] = $x['n'];
    return array_map(fn ($x) => ['code' => $x['code'], 'name' => I18n::pick($x['names'], Ctx::$lang), 'listings' => $counts[$x['code']] ?? 0], Geo::regions()[$code]);
});

Route::get('/currencies', function () {
    $rates = Money::getRates();
    $info = [];
    foreach (Db::all('SELECT code, updated_at, source FROM currency_rates') as $u) $info[$u['code']] = $u;
    return ['base' => 'USD', 'items' => array_map(fn ($code) => ['code' => $code, 'name' => Geo::currencyName($code, Ctx::$lang), 'per_usd' => $rates[$code],
        'updated_at' => $info[$code]['updated_at'] ?? null, 'source' => ($info[$code]['source'] ?? null) ?: 'default'], Geo::currencyCodes())];
});

Route::get('/currencies/convert', function () {
    $q = Ctx::query();
    $amount = isset($q['amount']) && is_numeric($q['amount']) ? Util::num($q['amount'] + 0) : null;
    $from = strtoupper((string) ($q['from'] ?? ''));
    $to = strtoupper((string) (($q['to'] ?? null) ?: Ctx::$currency));
    if ($amount === null || !in_array($from, Geo::currencyCodes(), true) || !in_array($to, Geo::currencyCodes(), true)) ApiError::notFound();
    $value = Money::convert($amount, $from, $to);
    return ['amount' => $amount, 'from' => $from, 'to' => $to, 'value' => $value, 'formatted' => Money::formatAmount(Money::roundNice($value, $to), $to, Ctx::$lang)];
});

Route::get('/categories', fn () => hemu_cat_tree(Ctx::$lang, Ctx::query()['q'] ?? null));

Route::get('/categories/{slug}', function (string $slug) {
    $c = Categories::find($slug);
    if (!$c) ApiError::notFound();
    $counts = hemu_cat_counts();
    $parent = $c['parent_id'] ? Categories::byId($c['parent_id']) : null;
    $lang = Ctx::$lang;
    $mini = fn ($x) => ['id' => (int) $x['id'], 'slug' => $x['slug'], 'name' => I18n::pick($x['names'], $lang), 'count' => $counts[$x['id']] ?? 0];
    return [
        'id' => (int) $c['id'], 'slug' => $c['slug'], 'kind' => $c['kind'], 'icon' => $c['icon'], 'name' => I18n::pick($c['names'], $lang), 'names' => $c['names'],
        'count' => $counts[$c['id']] ?? 0,
        'parent' => Categories::brief($parent, $lang),
        'children' => array_map($mini, $c['children']),
        'siblings' => $parent ? array_map($mini, $parent['children']) : [],
    ];
});
