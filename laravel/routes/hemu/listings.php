<?php

// src/routes/listings.js — bosh sahifa, katalog, e'lon, yaratish/tahrirlash, rasmlar, saralanganlar, saqlangan qidiruvlar
use App\Hemu\{ApiError, Auth, Categories, Cfg, Chat, Company, Ctx, Db, Files, Geo, Growth, Http, I18n, Images, Listings as L, Misc, Money, Notify, Store, Upload, Util};
use Illuminate\Support\Facades\Route;

final class HemuListings
{
    const CONTACT_RE = '/(\+?\d[\d\s\-()]{7,}\d)|([^\s@]+@[^\s@]+\.[a-z]{2,})|(t\.me\/|wa\.me\/|@[a-z0-9_]{4,})/iu';
    const RENT_MIN = ['1h', '2h', '4h', 'shift', 'day', 'week', 'month'];
    const RENT_PAY = ['cash', 'card', 'transfer', 'vat'];
    const LEAD_KINDS = ['general', 'inspection', 'invoice', 'compatibility', 'rent'];
    const SEARCH_KEYS = ['q', 'category', 'subcategory', 'deal_type', 'kind', 'country', 'region', 'city', 'price_min', 'price_max', 'year_min', 'year_max', 'condition', 'brand', 'verified', 'leasing', 'with_operator', 'in_stock', 'delivery', 'grade'];
    const COPY_SKIP = ['id', 'status', 'reject_reason', 'views', 'search_text', 'published_at', 'bumped_at', 'expires_at', 'created_at', 'updated_at',
        'promoted_until', 'tier', 'tier_until', 'share_count', 'share_until', 'external_id', 'feed_id', 'feed_archived', 'highlighted_until', 'deleted_at', 'demo', 'serial_number'];

    public static function rules(): array
    {
        $cur = Geo::currencyCodes();
        return [
            'deal_type' => ['type' => 'enum', 'values' => ['sale', 'rent', 'service'], 'required' => true],
            'category' => ['type' => 'string', 'required' => true],
            'subcategory' => ['type' => 'string', 'required' => true],
            'title' => ['type' => 'string', 'min' => 5, 'max' => 80, 'required' => true],
            'description' => ['type' => 'string', 'max' => 5000],
            'price' => ['type' => 'number', 'min' => 0, 'max' => 1e13],
            'currency' => ['type' => 'enum', 'values' => $cur],
            'price_unit' => ['type' => 'enum', 'values' => ['total', 'hour', 'day', 'shift', 'ton', 'm3', 'piece', 'bag', 'load']],
            'price_from' => ['type' => 'bool'],
            'negotiable' => ['type' => 'bool'],
            'vat_rate' => ['type' => 'number', 'min' => 0, 'max' => 30],
            'leasing' => ['type' => 'bool'],
            'condition' => ['type' => 'enum', 'values' => ['new', 'used']],
            'brand' => ['type' => 'string', 'max' => 60],
            'model' => ['type' => 'string', 'max' => 60],
            'year' => ['type' => 'int', 'min' => 1950, 'max' => (int) date('Y') + 1],
            'hours' => ['type' => 'int', 'min' => 0, 'max' => 1e6],
            'mileage_km' => ['type' => 'int', 'min' => 0, 'max' => 1e7],
            'power_hp' => ['type' => 'int', 'min' => 0, 'max' => 5000],
            'weight_kg' => ['type' => 'int', 'min' => 0, 'max' => 1e6],
            'capacity_t' => ['type' => 'number', 'min' => 0, 'max' => 2000],
            'drive' => ['type' => 'string', 'max' => 40],
            'part_number' => ['type' => 'string', 'max' => 60],
            'serial_number' => ['type' => 'string', 'max' => 40],
            'grade' => ['type' => 'string', 'max' => 40],
            'size_text' => ['type' => 'string', 'max' => 60],
            'pack' => ['type' => 'string', 'max' => 60],
            'manufacturer' => ['type' => 'string', 'max' => 80],
            'warranty_months' => ['type' => 'int', 'min' => 0, 'max' => 240],
            'analogs' => ['type' => 'string', 'max' => 200],
            'compatibility' => ['type' => 'array', 'max' => 30, 'itemMax' => 60],
            'compatibility_note' => ['type' => 'string', 'max' => 500],
            'stock_qty' => ['type' => 'int', 'min' => 0, 'max' => 1e7],
            'attrs' => ['type' => 'array', 'max' => 30],
            'delivery' => ['type' => 'object'],
            'rent_terms' => ['type' => 'object'],
            'docs' => ['type' => 'string', 'max' => 120],
            'with_operator' => ['type' => 'bool'],
            'min_order' => ['type' => 'string', 'max' => 60],
            'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'region' => ['type' => 'string', 'max' => 40],
            'city' => ['type' => 'string', 'max' => 80],
            'address' => ['type' => 'string', 'max' => 200],
            'location_note' => ['type' => 'string', 'max' => 200],
            'lat' => ['type' => 'number', 'min' => -90, 'max' => 90],
            'lng' => ['type' => 'number', 'min' => -180, 'max' => 180],
            'contact_name' => ['type' => 'string', 'max' => 80],
            'contact_phone' => ['type' => 'string', 'max' => 30],
            'contact_email' => ['type' => 'string', 'max' => 120, 'pattern' => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u'],
            'accept_messages' => ['type' => 'bool'],
        ];
    }

    public static function load($id): array
    {
        $l = Db::get('SELECT * FROM listings WHERE id = ?', (int) $id);
        if (!$l) ApiError::notFound();
        return $l;
    }

    public static function canManage(array $l): bool
    {
        return Company::canManageListing(Ctx::$user, $l);
    }

    public static function today(): string
    {
        return gmdate('Y-m-d');
    }

    public static function bumpStat(int $listingId, string $field): void
    {
        $day = self::today();
        if (!Db::run("UPDATE listing_stats SET $field = $field + 1 WHERE listing_id = ? AND day = ?", $listingId, $day)) {
            if (!Db::insertOrIgnore('listing_stats', ['listing_id' => $listingId, 'day' => $day, $field => 1])) {
                Db::run("UPDATE listing_stats SET $field = $field + 1 WHERE listing_id = ? AND day = ?", $listingId, $day);
            }
        }
    }

    public static function countView(array $l): void
    {
        $viewer = Ctx::$user ? 'u' . Ctx::$user['id'] : 'a' . substr(sha1(Ctx::ip() . '|' . (Ctx::header('user-agent') ?? '')), 0, 16);
        $day = self::today();
        if (!Db::insertOrIgnore('listing_view_log', ['listing_id' => $l['id'], 'viewer' => $viewer, 'day' => $day])) return;
        Db::run('UPDATE listings SET views = views + 1 WHERE id = ?', $l['id']);
        self::bumpStat((int) $l['id'], 'views');
        $src = substr(preg_replace('/[^a-z_]/', '', strtolower(Ctx::header('x-view-source') ?: 'direct')), 0, 20) ?: 'direct';
        if (!Db::run('UPDATE listing_view_sources SET n = n + 1 WHERE listing_id = ? AND day = ? AND source = ?', $l['id'], $day, $src)) {
            if (!Db::insertOrIgnore('listing_view_sources', ['listing_id' => $l['id'], 'day' => $day, 'source' => $src, 'n' => 1])) {
                Db::run('UPDATE listing_view_sources SET n = n + 1 WHERE listing_id = ? AND day = ? AND source = ?', $l['id'], $day, $src);
            }
        }
    }

    public static function recordPrice(int $id): void
    {
        $l = Db::get('SELECT price, currency FROM listings WHERE id = ?', $id);
        if (!$l || $l['price'] === null) return;
        $last = Db::get('SELECT price, currency FROM price_history WHERE listing_id = ? ORDER BY id DESC LIMIT 1', $id);
        if (!$last || (float) $last['price'] !== (float) $l['price'] || $last['currency'] !== $l['currency']) {
            Db::insert('price_history', ['listing_id' => $id, 'price' => $l['price'], 'currency' => $l['currency']]);
        }
    }

    public static function priceHistory(array $l): array
    {
        return array_map(fn ($h) => ['price' => Util::num($h['price']), 'currency' => $h['currency'], 'formatted' => Money::formatAmount(Util::num($h['price']), $h['currency'], Ctx::$lang), 'at' => $h['changed_at']],
            Db::all('SELECT price, currency, changed_at FROM price_history WHERE listing_id = ? AND currency = ? ORDER BY id', $l['id'], $l['currency']));
    }

    public static function similar(array $l, array $c, int $n): array
    {
        $comp = Store::companyOfListing($l);
        if (Store::isActive($comp)) {
            $own = L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' AND l.id != ? AND l.company_id = ?
                ORDER BY (CASE WHEN l.subcategory_id = ? THEN 1 ELSE 0 END) DESC, (CASE WHEN l.category_id = ? THEN 1 ELSE 0 END) DESC, l.bumped_at DESC LIMIT ?",
                [$l['id'], $comp['id'], $l['subcategory_id'] ?: 0, $l['category_id'], $n], $c);
            if ($own) return $own;
        }
        $cond = $l['subcategory_id'] ? 'l.subcategory_id = ?' : 'l.category_id = ?';
        return L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' AND l.id != ? AND $cond
            ORDER BY (CASE WHEN l.country = ? THEN 1 ELSE 0 END) DESC, ABS(COALESCE(l.price_usd, 0) - ?) ASC, l.id ASC LIMIT ?",
            [$l['id'], $l['subcategory_id'] ?: $l['category_id'], $l['country'], $l['price_usd'] ?: 0, $n], $c);
    }

    // Ijara shartlarini tozalash
    public static function cleanRentTerms($x, ?string $country): ?array
    {
        if (!is_array($x)) return null;
        $num = function ($n, $max) {
            if ($n === null || is_array($n) || is_bool($n)) return null;
            $s = preg_replace('/[\s,]/', '', Util::jsString($n));
            if ($s === '' || !is_numeric($s)) return null;
            $v = (float) $s;
            return $v > 0 && $v <= $max ? Util::num(Money::jsRound($v * 100) / 100) : null;
        };
        $rates = [];
        foreach (['hour', 'shift', 'day', 'week', 'month'] as $k) { $v = $num($x['rates'][$k] ?? null, 1e13); if ($v) $rates[$k] = $v; }
        $sh = $num($x['shift_hours'] ?? null, 24);
        $pp = $num($x['prepay'] ?? null, 100);
        $out = [
            'rates' => $rates,
            'shift_hours' => $sh ? (int) Money::jsRound($sh) : null,
            'min' => in_array($x['min'] ?? null, self::RENT_MIN, true) ? $x['min'] : null,
            'fuel' => (($x['fuel'] ?? null) === true || ($x['fuel'] ?? null) === 'true' || ($x['fuel'] ?? null) === 1) ? true : null,
            'delivery' => in_array($x['delivery'] ?? null, ['none', 'free', 'paid'], true) ? $x['delivery'] : null,
            'delivery_price' => ($x['delivery'] ?? null) === 'paid' ? $num($x['delivery_price'] ?? null, 1e13) : null,
            'areas' => is_array($x['areas'] ?? null) ? array_slice(array_values(array_filter(array_values(array_unique(array_map([Util::class, 'jsString'], $x['areas']))), fn ($r) => Geo::isValidRegion($country, $r))), 0, 30) : null,
            'prepay' => $pp ? (int) Money::jsRound($pp) : null,
            'payment' => is_array($x['payment'] ?? null) ? array_values(array_filter($x['payment'], fn ($p) => in_array($p, self::RENT_PAY, true))) : null,
            'available_from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', Util::jsString($x['available_from'] ?? '')) ? $x['available_from'] : null,
        ];
        foreach ($out as $k => $v) if ($v === null || (is_array($v) && !$v && $k !== 'rates')) unset($out[$k]);
        if (empty($out['rates'])) unset($out['rates']);
        return $out ?: null;
    }

    public static function prepare(array $body, ?array $existing): array
    {
        $rawAttrs = $body['attrs'] ?? null;
        $vb = $body;
        if (is_array($rawAttrs) && array_is_list($rawAttrs)) $vb['attrs'] = array_map(fn () => 'x', $rawAttrs);
        $v = Http::validate($vb, self::rules(), (bool) $existing);
        if (is_array($rawAttrs) && array_is_list($rawAttrs)) {
            $v['attrs'] = array_values(array_filter(array_map(
                fn ($a) => ['label' => mb_substr(Util::jsString($a['label'] ?? ''), 0, 60), 'value' => mb_substr(Util::jsString($a['value'] ?? ''), 0, 120)],
                array_filter($rawAttrs, fn ($a) => is_array($a))
            ), fn ($a) => $a['label'] !== '' && $a['value'] !== ''));
        }
        $merged = array_merge($existing ?? [], $v);
        $cat = Categories::find(array_key_exists('category', $v) ? $v['category'] : ($existing['category_id'] ?? null));
        if (!$cat || $cat['parent_id']) ApiError::fail(422, 'err.validation', ['category' => 'invalid']);
        $sub = Categories::find(array_key_exists('subcategory', $v) ? $v['subcategory'] : ($existing['subcategory_id'] ?? null));
        if (!$sub || (int) $sub['parent_id'] !== (int) $cat['id']) ApiError::fail(422, 'err.validation', ['subcategory' => 'invalid']);
        unset($v['category'], $v['subcategory']);
        $v['category_id'] = (int) $cat['id'];
        $v['subcategory_id'] = (int) $sub['id'];
        $v['kind'] = $cat['kind'];
        foreach (['title', 'description'] as $f) {
            if (!empty($v[$f]) && preg_match(self::CONTACT_RE, $v[$f])) ApiError::fail(422, 'err.contacts_in_text', [$f => 'contacts']);
        }
        $v['country'] = ($merged['country'] ?? null) ?: Ctx::$user['country'];
        if (!empty($merged['region']) && !Geo::isValidRegion($v['country'], $merged['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
        if (!$existing && empty($v['currency'])) $v['currency'] = Geo::country($v['country'])['currency'];
        if (!empty($v['contact_phone'])) {
            $p = Geo::normalizePhone($v['contact_phone'], $v['country']);
            if (!$p) ApiError::fail(422, 'err.invalid_phone', ['contact_phone' => 'invalid']);
            $v['contact_phone'] = $p['e164'];
        }
        $deal = $merged['deal_type'] ?? null;
        if (array_key_exists('rent_terms', $v) || (!empty($v['deal_type']) && $v['deal_type'] !== 'rent')) {
            $v['rent_terms'] = $deal === 'rent' ? self::cleanRentTerms($v['rent_terms'] ?? Http::parseJson($existing['rent_terms'] ?? null, null), $v['country']) : null;
        }
        if ($deal === 'rent' && !empty($v['rent_terms']['rates']) && (!array_key_exists('price', $v) || $v['price'] === null || $v['price'] === '') && empty($existing['price'])) {
            foreach (['shift', 'day', 'hour'] as $k) if (!empty($v['rent_terms']['rates'][$k])) { $v['price'] = $v['rent_terms']['rates'][$k]; $v['price_unit'] = $k; break; }
        }
        $currency = ($v['currency'] ?? null) ?: ($existing['currency'] ?? null);
        $price = array_key_exists('price', $v) ? $v['price'] : ($existing['price'] ?? null);
        $v['price_usd'] = $price === null ? null : Money::toUsd($price, $currency);
        if (array_key_exists('rent_terms', $v) && $v['rent_terms'] === null) $v['rent_terms'] = null;
        return $v;
    }

    public static function autoApproves(array $l): bool
    {
        if (!Cfg::get('listingModeration')) return true;
        if (!Cfg::get('autoApproveVerified') || !$l['company_id']) return false;
        return Db::val('SELECT verification FROM companies WHERE id = ?', $l['company_id']) === 'verified';
    }

    public static function submit(array $l): void
    {
        if (!in_array($l['status'], ['draft', 'rejected', 'archived'], true)) ApiError::fail(409, 'err.invalid_status');
        $missing = [];
        if ($l['price'] === null && !$l['negotiable']) $missing['price'] = 'required';
        if (!$l['contact_phone']) $missing['contact_phone'] = 'required';
        if (!$l['city'] && !$l['region']) $missing['city'] = 'required';
        if (!Db::get('SELECT 1 FROM listing_photos WHERE listing_id = ?', $l['id'])) $missing['photos'] = 'required';
        if ((Ctx::body()['accept_rules'] ?? null) === false) $missing['accept_rules'] = 'required';
        if ($missing) ApiError::fail(422, 'err.validation', $missing);
        if (self::autoApproves($l)) self::activate((int) $l['id']);
        else Db::run("UPDATE listings SET status = 'moderation', reject_reason = NULL WHERE id = ?", $l['id']);
    }

    public static function activate(int $id): void
    {
        $now = Util::now();
        Db::run("UPDATE listings SET status = 'active', reject_reason = NULL, published_at = COALESCE(published_at, ?), bumped_at = ?, expires_at = ? WHERE id = ?", $now, $now, Util::now('+30 days'), $id);
        $l = self::load($id);
        Notify::notify((int) $l['user_id'], 'listing_approved', ['title' => $l['title'], 'listing_id' => (int) $l['id']], "/listing/{$l['id']}");
        Misc::indexNowListing($id);
        if (Cfg::get('isTest')) self::fanOut($l);
        else app()->terminating(function () use ($l) { try { self::fanOut($l); } catch (\Throwable $e) { logger()->warning('[fanout] ' . $e->getMessage()); } });
    }

    public static function fanOut(array $l): void
    {
        $notified = [(int) $l['user_id'] => true];
        if ($l['company_id']) {
            $comp = Db::get('SELECT name FROM companies WHERE id = ?', $l['company_id']);
            foreach (Db::all('SELECT user_id FROM company_follows WHERE company_id = ?', $l['company_id']) as $f) {
                if (isset($notified[$f['user_id']])) continue;
                $notified[$f['user_id']] = true;
                Notify::notify((int) $f['user_id'], 'company_new_listing', ['company' => $comp['name'] ?? null, 'title' => $l['title'], 'listing_id' => (int) $l['id']], "/listing/{$l['id']}");
            }
        }
        $cat = Categories::byId($l['subcategory_id']) ?? Categories::byId($l['category_id']);
        foreach (Db::all('SELECT DISTINCT user_id FROM user_interests WHERE category_id IN (?, ?) LIMIT 2000', $l['category_id'], $l['subcategory_id'] ?: 0) as $i) {
            if (isset($notified[$i['user_id']])) continue;
            $notified[$i['user_id']] = true;
            if ((int) Db::val("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'interest' AND created_at > ?", $i['user_id'], Util::now('-1 day')) >= 5) continue;
            Notify::notify((int) $i['user_id'], 'interest', ['category_slug' => $cat['slug'] ?? null, 'category' => $cat ? I18n::pick($cat['names'], 'ru') : '', 'title' => $l['title'], 'listing_id' => (int) $l['id']], "/listing/{$l['id']}");
        }
        foreach (Db::all('SELECT * FROM saved_searches WHERE notify = 1 AND user_id != ?', $l['user_id']) as $s) {
            if (L::matchesQuery((int) $l['id'], Http::parseJson($s['query'], []) ?: [])) {
                Db::run('UPDATE saved_searches SET new_count = new_count + 1 WHERE id = ?', $s['id']);
                Notify::notify((int) $s['user_id'], 'saved_search', ['title' => $s['title'], 'listing' => $l['title'], 'listing_id' => (int) $l['id'], 'search_id' => (int) $s['id']], "/listing/{$l['id']}");
            }
        }
    }

    public static function photos(int $lid): array
    {
        return array_map(fn ($p) => ['id' => (int) $p['id'], 'url' => Files::url($p['path'])], Db::all('SELECT id, path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id', $lid));
    }

    public static function transition(array $from, string $to, $id)
    {
        Auth::requireAuth();
        $l = self::load($id);
        if (!self::canManage($l)) ApiError::forbidden();
        if (!in_array($l['status'], $from, true)) ApiError::fail(409, 'err.invalid_status');
        Db::run('UPDATE listings SET status = ?, updated_at = ? WHERE id = ?', $to, Util::now(), $l['id']);
        return L::detail(self::load($l['id']), L::ctx());
    }
}

// ---------- Bosh sahifa ----------
Route::get('/home', function () {
    $c = L::ctx();
    $q = Ctx::query();
    $counts = hemu_cat_counts();
    $n = min(12, (int) ($q['limit'] ?? 0) ?: 4);
    $country = !empty($q['country']) ? strtoupper((string) $q['country']) : null;
    $geo = $country && Geo::country($country) ? 'AND l.country = ?' : '';
    $gp = $geo ? [$country] : [];
    $popular = L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' $geo ORDER BY l.views DESC, l.id DESC LIMIT ?", [...$gp, $n], $c);
    $tiers = [];
    foreach (['vip', 'gold', 'premium'] as $tr) {
        $tiers[$tr] = L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' AND l.tier = ? AND l.tier_until > ? $geo ORDER BY " . Db::rand() . ' LIMIT 16', [$tr, Util::now(), ...$gp], $c);
    }
    $exclude = array_column($popular, 'id');
    $recommended = [];
    if (Ctx::$user) {
        $me = Ctx::uid();
        $favCats = array_column(Db::all('SELECT DISTINCT l.subcategory_id AS id FROM favorites f JOIN listings l ON l.id = f.listing_id WHERE f.user_id = ? AND l.subcategory_id IS NOT NULL LIMIT 5', $me), 'id');
        if ($favCats) {
            $recommended = L::cardsByIds('SELECT l.* FROM listings l WHERE l.status = \'active\' AND l.subcategory_id IN (' . Db::in($favCats) . ')
                AND l.user_id != ? AND l.id NOT IN (SELECT listing_id FROM favorites WHERE user_id = ?) ORDER BY l.bumped_at DESC LIMIT ?', [...$favCats, $me, $me, $n], $c);
        }
    }
    if (count($recommended) < $n) {
        $have = array_merge($exclude, array_column($recommended, 'id'));
        $more = L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' AND l.country = ? " . ($have ? 'AND l.id NOT IN (' . Db::in($have) . ')' : '') . '
            ORDER BY l.views * 0.3 + (' . Db::epoch('l.bumped_at') . ' - ?) / 86400.0 * 10 DESC LIMIT ?', [$country ?: Ctx::$country, ...$have, time(), $n - count($recommended)], $c);
        $recommended = array_merge($recommended, $more);
    }
    $recent = L::cardsByIds("SELECT l.* FROM listings l WHERE l.status = 'active' $geo ORDER BY l.published_at DESC, l.id DESC LIMIT ?", [...$gp, $n], $c);
    $total = (int) Db::val("SELECT COUNT(*) FROM listings WHERE status = 'active'");
    $topBrands = array_column(Db::all("SELECT MIN(brand) AS brand FROM listings WHERE status = 'active' AND brand IS NOT NULL GROUP BY LOWER(brand) ORDER BY COUNT(*) DESC, MIN(id) ASC LIMIT 3"), 'brand');
    $roots = Categories::load()['roots'];
    return [
        'tiers' => $tiers,
        'hero' => ['total_active' => $total, 'directions' => count($roots), 'popular_queries' => $topBrands],
        'categories' => array_map(fn ($x) => ['id' => (int) $x['id'], 'slug' => $x['slug'], 'icon' => $x['icon'], 'kind' => $x['kind'], 'name' => I18n::pick($x['names'], Ctx::$lang), 'count' => $counts[$x['id']] ?? 0], $roots),
        'popular' => $popular,
        'recommended' => $recommended,
        'recent' => $recent,
    ];
});

// ---------- Katalog / qidiruv ----------
Route::get('/listings', function () {
    $q = Ctx::query();
    $pg = Http::paging($q);
    $c = L::ctx();
    $r = L::search($q, $c, $pg);
    $out = Http::pageResult($r['rows'], $r['total'], $pg);
    if (($q['facets'] ?? null) === '1') $out['facets'] = L::facets($q, $c);
    if (!empty($q['q']) && $pg['page'] === 1) Misc::logSearch($q['q'], $r['total']);
    $out['currency'] = Ctx::$currency;
    return $out;
});

Route::get('/listings/count', function () {
    $r = L::search(Ctx::query(), L::ctx(), ['page' => 1, 'perPage' => 1, 'offset' => 0]);
    return ['total' => $r['total'], 'sample' => $r['rows'][0] ?? null];
});

Route::get('/listings/facets', fn () => L::facets(Ctx::query(), L::ctx()));

Route::get('/listings/{id}', function ($id) {
    $l = HemuListings::load($id);
    $manage = HemuListings::canManage($l);
    if ($l['status'] !== 'active' && !$manage) ApiError::notFound();
    if ($l['status'] === 'active' && Ctx::uid() !== (int) $l['user_id']) HemuListings::countView($l);
    $ch = Ctx::header('x-share-channel');
    if ($ch) Growth::recordShareVisit($l, strtolower($ch));
    $c = L::ctx();
    $out = L::detail(HemuListings::load($l['id']), $c);
    $out['similar'] = HemuListings::similar($l, $c, 4);
    $comp = Store::companyOfListing($l);
    $out['store'] = Store::isActive($comp) ? ['id' => (int) $comp['id'], 'name' => $comp['name'], 'slug' => ($comp['store_slug'] ?? null) ?: null] : null;
    $out['is_owner'] = Ctx::uid() === (int) $l['user_id'];
    $out['share'] = $out['is_owner'] ? Growth::shareStatus($l) : ['step' => Growth::SHARE_STEP, 'hours' => Growth::SHARE_HOURS];
    $out['serial'] = Misc::serialCheck($l);
    $out['price_history'] = HemuListings::priceHistory($l);
    $out['rent'] = $l['deal_type'] === 'rent';
    if ($manage) {
        $raw = HemuListings::load($l['id']);
        $edit = array_diff_key($raw, array_flip(['search_text', 'price_usd', 'views']));
        foreach (['price', 'capacity_t', 'vat_rate', 'lat', 'lng'] as $k) if (array_key_exists($k, $edit)) $edit[$k] = Util::num($edit[$k]);
        $out['edit'] = array_merge($edit, [
            'category' => Categories::byId($raw['category_id'])['slug'] ?? null,
            'subcategory' => Categories::byId($raw['subcategory_id'])['slug'] ?? null,
            'compatibility' => Http::parseJson($raw['compatibility'], []) ?? [],
            'attrs' => Http::parseJson($raw['attrs'], []) ?? [],
            'delivery' => Http::parseJson($raw['delivery'], null),
            'rent_terms' => Http::parseJson($raw['rent_terms'], null),
        ]);
    }
    return $out;
})->where('id', '[0-9]+');

Route::get('/listings/{id}/price-history', fn ($id) => HemuListings::priceHistory(HemuListings::load($id)))->where('id', '[0-9]+');

Route::get('/compare', function () {
    $ids = array_slice(array_values(array_filter(array_map('intval', explode(',', (string) (Ctx::query()['ids'] ?? ''))))), 0, 4);
    $c = L::ctx();
    $out = [];
    foreach ($ids as $id) { $l = Db::get("SELECT * FROM listings WHERE id = ? AND status = 'active'", $id); if ($l) $out[] = L::detail($l, $c); }
    return $out;
});

Route::get('/listings/{id}/similar', function ($id) {
    $l = HemuListings::load($id);
    return HemuListings::similar($l, L::ctx(), min(12, (int) (Ctx::query()['limit'] ?? 0) ?: 6));
})->where('id', '[0-9]+');

// ---------- Yaratish / tahrirlash ----------
Route::post('/listings', function () {
    $u = Auth::requireAuth();
    if (!\App\Hemu\Internal::isInternal()) Auth::rateLimit('create', 3600000, 300, (string) $u['id']);
    $body = Ctx::body();
    $v = HemuListings::prepare($body, null);
    $company = Company::companyFor((int) $u['id']);
    $id = Db::insert('listings', array_merge($v, [
        'user_id' => $u['id'],
        'company_id' => $company['id'] ?? null,
        'contact_name' => ($v['contact_name'] ?? null) ?: $u['name'],
        'contact_phone' => ($v['contact_phone'] ?? null) ?: $u['phone'],
        'contact_email' => ($v['contact_email'] ?? null) ?: $u['email'],
        'status' => 'draft',
    ]));
    Db::run('UPDATE listings SET search_text = ? WHERE id = ?', L::buildSearchText(HemuListings::load($id)), $id);
    HemuListings::recordPrice($id);
    if (!empty($body['publish'])) HemuListings::submit(HemuListings::load($id));
    return response()->json(L::detail(HemuListings::load($id), L::ctx()), 201);
});

Route::patch('/listings/{id}', function ($id) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    if ($l['status'] === 'sold') ApiError::fail(409, 'err.invalid_status');
    $body = Ctx::body();
    $v = HemuListings::prepare($body, $l);
    $priceChanged = array_key_exists('price', $v) && (($v['price'] === null) !== ($l['price'] === null) || (float) $v['price'] !== (float) $l['price']);
    Db::update('listings', $l['id'], $v + ['updated_at' => Util::now()]);
    $fresh = HemuListings::load($l['id']);
    Db::run('UPDATE listings SET search_text = ? WHERE id = ?', L::buildSearchText($fresh), $l['id']);
    if ($priceChanged) HemuListings::recordPrice((int) $l['id']);
    $textChanged = (!empty($v['title']) && $v['title'] !== $l['title']) || (!empty($v['description']) && $v['description'] !== $l['description']);
    if ($l['status'] === 'active' && $textChanged && !HemuListings::autoApproves($l)) Db::run("UPDATE listings SET status = 'moderation' WHERE id = ?", $l['id']);
    if ($l['status'] === 'rejected' && !empty($body['publish'])) HemuListings::submit(HemuListings::load($l['id']));
    if ($priceChanged && $l['status'] === 'active' && $fresh['price'] !== null) {
        foreach (Db::all('SELECT user_id FROM favorites WHERE listing_id = ? AND user_id != ?', $l['id'], $l['user_id']) as $f) {
            Notify::notify((int) $f['user_id'], 'price_changed', ['title' => $fresh['title'], 'price_amount' => Util::num($fresh['price']), 'price_currency' => $fresh['currency'], 'listing_id' => (int) $l['id']], "/listing/{$l['id']}");
        }
    }
    if (!empty($body['publish']) && $l['status'] === 'draft') HemuListings::submit(HemuListings::load($l['id']));
    return L::detail(HemuListings::load($l['id']), L::ctx());
})->where('id', '[0-9]+');

Route::post('/listings/{id}/publish', function ($id) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    HemuListings::submit($l);
    return L::detail(HemuListings::load($l['id']), L::ctx());
})->where('id', '[0-9]+');

Route::post('/listings/{id}/archive', fn ($id) => HemuListings::transition(['active', 'moderation', 'rejected', 'draft'], 'archived', $id))->where('id', '[0-9]+');
Route::post('/listings/{id}/sold', fn ($id) => HemuListings::transition(['active', 'archived'], 'sold', $id))->where('id', '[0-9]+');

Route::post('/listings/{id}/bump', function ($id) {
    $u = Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    if ($l['status'] !== 'active') ApiError::fail(409, 'err.invalid_status');
    if ($l['bumped_at'] && Util::ms() - Util::parseMs($l['bumped_at'] . 'Z') < 86400000 && $u['role'] !== 'admin') ApiError::fail(429, 'err.too_many');
    Db::run('UPDATE listings SET bumped_at = ?, expires_at = ? WHERE id = ?', Util::now(), Util::now('+30 days'), $l['id']);
    return L::detail(HemuListings::load($l['id']), L::ctx());
})->where('id', '[0-9]+');

Route::delete('/listings/{id}', function ($id) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    if (Db::get("SELECT 1 FROM orders WHERE listing_id = ? AND status NOT IN ('completed', 'cancelled')", $l['id'])) ApiError::fail(409, 'err.invalid_status');
    if ($l['status'] === 'deleted' && (Ctx::query()['permanent'] ?? null) === '1') {
        foreach (Db::all('SELECT path FROM listing_photos WHERE listing_id = ?', $l['id']) as $p) Upload::remove($p['path']);
        Db::run('DELETE FROM listings WHERE id = ?', $l['id']);
        return ['ok' => true, 'permanent' => true];
    }
    Db::run("UPDATE listings SET status = 'deleted', deleted_at = ?, promoted_until = NULL WHERE id = ?", Util::now(), $l['id']);
    return ['ok' => true, 'status' => 'deleted'];
})->where('id', '[0-9]+');

Route::post('/listings/{id}/copy', function ($id) {
    $u = Auth::requireAuth();
    if (!\App\Hemu\Internal::isInternal()) Auth::rateLimit('create', 3600000, 300, (string) $u['id']);
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    $row = array_diff_key($l, array_flip(HemuListings::COPY_SKIP));
    $nid = Db::insert('listings', ['user_id' => $l['user_id'], 'status' => 'draft'] + $row);
    $root = rtrim(Cfg::get('uploadDir'), '/');
    $dup = function (string $rel) use ($root) {
        $src = "$root/$rel";
        if (str_contains($rel, '..') || !is_file($src)) return null;
        $ext = preg_match('/(-o\.webp|\.[a-z0-9]+)$/i', $rel, $m) ? $m[1] : '.jpg';
        $next = dirname($rel) . '/' . bin2hex(random_bytes(12)) . $ext;
        copy($src, "$root/$next");
        $t0 = Images::thumbOf($rel);
        $t1 = Images::thumbOf($next);
        if ($t0 && $t1 && is_file("$root/$t0")) copy("$root/$t0", "$root/$t1");
        return $next;
    };
    foreach (Db::all('SELECT path, sort FROM listing_photos WHERE listing_id = ? ORDER BY sort, id', $l['id']) as $ph) {
        $np = preg_match('#^https?:#', $ph['path']) ? $ph['path'] : $dup($ph['path']);
        if ($np) Db::insert('listing_photos', ['listing_id' => $nid, 'path' => $np, 'sort' => $ph['sort']]);
    }
    Db::run('UPDATE listings SET search_text = ? WHERE id = ?', L::buildSearchText(HemuListings::load($nid)), $nid);
    return response()->json(L::detail(HemuListings::load($nid), L::ctx()), 201);
})->where('id', '[0-9]+');

Route::post('/listings/{id}/restore', function ($id) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    if ($l['status'] !== 'deleted') ApiError::fail(409, 'err.invalid_status');
    Db::run("UPDATE listings SET status = 'archived', deleted_at = NULL WHERE id = ?", $l['id']);
    return L::detail(HemuListings::load($l['id']), L::ctx());
})->where('id', '[0-9]+');

// ---------- Rasmlar ----------
Route::post('/listings/{id}/photos', function ($id) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    $files = Upload::take('files', 'listings', Upload::IMAGE, 15);
    $have = Db::get('SELECT COUNT(*) AS n, COALESCE(MAX(sort), -1) AS mx FROM listing_photos WHERE listing_id = ?', $l['id']);
    if ($have['n'] + count($files) > 15) {
        foreach ($files as $f) Upload::remove("listings/{$f['filename']}");
        ApiError::fail(422, 'err.photo_limit');
    }
    $files = Images::optimize($files, 'listings');
    foreach ($files as $i => $f) Db::insert('listing_photos', ['listing_id' => $l['id'], 'path' => "listings/{$f['filename']}", 'sort' => $have['mx'] + 1 + $i]);
    return response()->json(HemuListings::photos((int) $l['id']), 201);
})->where('id', '[0-9]+');

Route::put('/listings/{id}/photos/order', function ($id) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    $b = Ctx::body();
    $ids = is_array($b['ids'] ?? null) ? array_map('intval', $b['ids']) : [];
    Db::tx(function () use ($ids, $l) { foreach ($ids as $i => $pid) Db::run('UPDATE listing_photos SET sort = ? WHERE id = ? AND listing_id = ?', $i, $pid, $l['id']); });
    return HemuListings::photos((int) $l['id']);
})->where('id', '[0-9]+');

Route::delete('/listings/{id}/photos/{photoId}', function ($id, $photoId) {
    Auth::requireAuth();
    $l = HemuListings::load($id);
    if (!HemuListings::canManage($l)) ApiError::forbidden();
    $p = Db::get('SELECT * FROM listing_photos WHERE id = ? AND listing_id = ?', (int) $photoId, $l['id']);
    if (!$p) ApiError::notFound();
    Upload::remove($p['path']);
    Db::run('DELETE FROM listing_photos WHERE id = ?', $p['id']);
    return ['ok' => true];
})->where('id', '[0-9]+');

// ---------- Xaridor harakatlari ----------
Route::post('/listings/{id}/phone', function ($id) {
    $u = Auth::requireAuth();
    Auth::rateLimit('phone', 3600000, 100, (string) $u['id']);
    $l = HemuListings::load($id);
    if ($l['status'] !== 'active') ApiError::notFound();
    if ((int) $u['id'] !== (int) $l['user_id']) {
        HemuListings::bumpStat((int) $l['id'], 'phone_reveals');
        if (!Db::get('SELECT 1 FROM phone_reveal_log WHERE listing_id = ? AND buyer_id = ? AND created_at > ?', $l['id'], $u['id'], Util::now('-1 day'))) {
            Db::insert('phone_reveal_log', ['listing_id' => $l['id'], 'seller_id' => $l['user_id'], 'buyer_id' => $u['id']]);
        }
    }
    $company = $l['company_id'] ? Db::get('SELECT work_hours FROM companies WHERE id = ?', $l['company_id']) : null;
    return ['phone' => $l['contact_phone'], 'contact_name' => $l['contact_name'], 'work_hours' => ($company['work_hours'] ?? null) ?: null];
})->where('id', '[0-9]+');

Route::post('/listings/{id}/leads', function ($id) {
    $u = Auth::requireAuth();
    $l = HemuListings::load($id);
    if ($l['status'] !== 'active') ApiError::notFound();
    if ((int) $l['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    $v = Http::validate(Ctx::body(), [
        'kind' => ['type' => 'enum', 'values' => HemuListings::LEAD_KINDS],
        'message' => ['type' => 'string', 'max' => 2000],
        'preferred_at' => ['type' => 'string', 'max' => 40],
        'qty' => ['type' => 'int', 'min' => 1, 'max' => 100000],
    ]);
    $kind = ($v['kind'] ?? null) ?: 'general';
    $amount = $l['price'] !== null ? $l['price'] * (($v['qty'] ?? null) ?: 1) : null;
    $lid = Db::insert('leads', ['listing_id' => $l['id'], 'seller_id' => $l['user_id'], 'buyer_id' => $u['id'], 'kind' => $kind, 'message' => $v['message'] ?? null,
        'preferred_at' => $v['preferred_at'] ?? null, 'amount' => $amount, 'currency' => $l['currency']]);
    $conv = Chat::ensureConversation($l, (int) $u['id']);
    Chat::postMessage($conv, $u, ($v['message'] ?? null) ?: "[$kind] {$l['title']}", null, ['silent' => true]);
    Notify::notify((int) $l['user_id'], 'lead', ['name' => ($u['name'] ?: null) ?? $u['phone'], 'title' => $l['title'], 'lead_id' => $lid, 'kind' => $kind], "/messages/{$conv['id']}");
    return response()->json(['id' => $lid, 'kind' => $kind, 'status' => 'new', 'conversation_id' => (int) $conv['id']], 201);
})->where('id', '[0-9]+');

// ---------- Saralanganlar ----------
Route::get('/favorites', function () {
    $u = Auth::requireAuth();
    $pg = Http::paging(Ctx::query());
    $c = L::ctx();
    $total = (int) Db::val('SELECT COUNT(*) FROM favorites f JOIN listings l ON l.id = f.listing_id WHERE f.user_id = ?', $u['id']);
    $rows = Db::all('SELECT ' . L::CARD_COLS . ', f.price_at_save, f.created_at AS saved_at FROM favorites f JOIN listings l ON l.id = f.listing_id
        WHERE f.user_id = ? ORDER BY f.created_at DESC, f.listing_id DESC LIMIT ? OFFSET ?', $u['id'], $pg['perPage'], $pg['offset']);
    $items = array_map(fn ($row) => L::card($row, $c) + [
        'saved_at' => $row['saved_at'],
        'price_changed' => $row['price_at_save'] !== null && $row['price'] !== null && (float) $row['price_at_save'] !== (float) $row['price'],
        'price_at_save' => Util::num($row['price_at_save']),
        'available' => $row['status'] === 'active',
    ], $rows);
    return Http::pageResult($items, $total, $pg);
});

Route::put('/favorites/{listingId}', function ($listingId) {
    $u = Auth::requireAuth();
    $l = HemuListings::load($listingId);
    if ($l['status'] !== 'active') ApiError::notFound();
    if (Db::insertOrIgnore('favorites', ['user_id' => $u['id'], 'listing_id' => $l['id'], 'price_at_save' => $l['price']])) HemuListings::bumpStat((int) $l['id'], 'favorites');
    return ['listing_id' => (int) $l['id'], 'is_favorite' => true];
});

Route::delete('/favorites/{listingId}', function ($listingId) {
    $u = Auth::requireAuth();
    Db::run('DELETE FROM favorites WHERE user_id = ? AND listing_id = ?', $u['id'], (int) $listingId);
    return ['listing_id' => (int) $listingId, 'is_favorite' => false];
});

// ---------- Saqlangan qidiruvlar ----------
Route::get('/saved-searches', function () {
    $u = Auth::requireAuth();
    return array_map(function ($s) {
        $query = Http::parseJson($s['query'], []) ?: [];
        $total = L::search($query, ['lang' => Ctx::$lang, 'currency' => ($query['currency'] ?? null) ?: Ctx::$currency, 'favs' => null], ['page' => 1, 'perPage' => 1, 'offset' => 0])['total'];
        return ['id' => (int) $s['id'], 'title' => $s['title'], 'query' => $query ?: (object) [], 'notify' => (bool) $s['notify'], 'new_count' => (int) $s['new_count'], 'total' => $total, 'created_at' => $s['created_at']];
    }, Db::all('SELECT * FROM saved_searches WHERE user_id = ? ORDER BY created_at DESC, id DESC', $u['id']));
});

Route::post('/saved-searches', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $src = is_array($b['query'] ?? null) ? $b['query'] : [];
    $query = [];
    foreach (HemuListings::SEARCH_KEYS as $k) if (array_key_exists($k, $src) && $src[$k] !== '' && $src[$k] !== null) $query[$k] = mb_substr(Util::jsString($src[$k]), 0, 200);
    $query['currency'] = Ctx::$currency;
    $title = mb_substr(trim(Util::jsString(($b['title'] ?? null) ?: (($query['q'] ?? null) ?: 'Search'))), 0, 80);
    if ((int) Db::val('SELECT COUNT(*) FROM saved_searches WHERE user_id = ?', $u['id']) >= 50) ApiError::fail(429, 'err.too_many');
    $notify = ($b['notify'] ?? null) !== false;
    $id = Db::insert('saved_searches', ['user_id' => $u['id'], 'title' => $title, 'query' => $query, 'notify' => $notify ? 1 : 0]);
    return response()->json(['id' => $id, 'title' => $title, 'query' => $query, 'notify' => $notify, 'new_count' => 0], 201);
});

Route::patch('/saved-searches/{id}', function ($id) {
    $u = Auth::requireAuth();
    $s = Db::get('SELECT * FROM saved_searches WHERE id = ? AND user_id = ?', (int) $id, $u['id']);
    if (!$s) ApiError::notFound();
    $b = Ctx::body();
    $upd = [];
    if (!empty($b['title'])) $upd['title'] = mb_substr(Util::jsString($b['title']), 0, 80);
    if (array_key_exists('notify', $b)) $upd['notify'] = $b['notify'] ? 1 : 0;
    Db::update('saved_searches', $s['id'], $upd);
    return ['ok' => true];
});

Route::post('/saved-searches/{id}/seen', function ($id) {
    $u = Auth::requireAuth();
    if (!Db::run('UPDATE saved_searches SET new_count = 0, last_viewed_at = ? WHERE id = ? AND user_id = ?', Util::now(), (int) $id, $u['id'])) ApiError::notFound();
    return ['ok' => true];
});

Route::delete('/saved-searches/{id}', function ($id) {
    $u = Auth::requireAuth();
    Db::run('DELETE FROM saved_searches WHERE id = ? AND user_id = ?', (int) $id, $u['id']);
    return ['ok' => true];
});

// ---------- Mening e'lonlarim ----------
Route::get('/my/listings', function () {
    $u = Auth::requireAuth();
    $q = Ctx::query();
    $pg = Http::paging($q, 20);
    $c = L::ctx();
    $status = (string) ($q['status'] ?? '');
    $ok = in_array($status, ['draft', 'moderation', 'active', 'rejected', 'archived', 'sold', 'deleted'], true);
    $where = $ok ? 'AND l.status = ?' : "AND l.status != 'deleted'";
    $params = $ok ? [$u['id'], $status] : [$u['id']];
    $total = (int) Db::val("SELECT COUNT(*) FROM listings l WHERE l.user_id = ? $where", $params);
    $rows = Db::all('SELECT ' . L::CARD_COLS . ",
        (SELECT COUNT(*) FROM conversations cv WHERE cv.listing_id = l.id) AS conversations,
        (SELECT COUNT(*) FROM favorites f WHERE f.listing_id = l.id) AS favorites_count
        FROM listings l WHERE l.user_id = ? $where ORDER BY l.updated_at DESC, l.id DESC LIMIT ? OFFSET ?", $params, $pg['perPage'], $pg['offset']);
    $counts = [];
    foreach (Db::all('SELECT status, COUNT(*) AS n FROM listings WHERE user_id = ? GROUP BY status', $u['id']) as $x) $counts[$x['status']] = (int) $x['n'];
    $out = Http::pageResult(array_map(fn ($row) => L::card($row, $c) + ['conversations' => (int) $row['conversations'], 'favorites_count' => (int) $row['favorites_count'], 'reject_reason' => $row['reject_reason'], 'expires_at' => $row['expires_at']], $rows), $total, $pg);
    $out['counts'] = $counts ?: (object) [];
    return $out;
});
