<?php

namespace App\Hemu;

// src/lib/listings.js — e'lon kartochkasi, tafsilot, qidiruv, facetlar
class Listings
{
    const CARD_COLS = "l.*,
  (SELECT path FROM listing_photos p WHERE p.listing_id = l.id ORDER BY sort, id LIMIT 1) AS cover,
  (SELECT COUNT(*) FROM listing_photos p WHERE p.listing_id = l.id) AS photos_count";

    public static function thumbUrl(?string $p): ?string
    {
        return Files::url(Images::thumbOf($p) ?: $p);
    }

    public static function buildSearchText(array $l): string
    {
        $cat = Categories::byId($l['category_id'] ?? null);
        $sub = Categories::byId($l['subcategory_id'] ?? null);
        $compat = is_array($l['compatibility'] ?? null) ? $l['compatibility'] : (Http::parseJson($l['compatibility'] ?? null, []) ?: []);
        $f = fn ($k) => $l[$k] ?? null;
        $parts = [
            I18n::normalizeSearch(implode(' ', array_filter([$f('title'), $f('brand'), $f('model'), $f('part_number'), $f('manufacturer'), $f('analogs'), implode(' ', $compat), $f('city'), $f('grade'), $f('size_text'), $f('pack'), $f('description')], fn ($x) => $x !== null && $x !== ''))),
            $f('region') ? I18n::normalizeSearch(implode(' ', array_filter(array_map(fn ($lg) => Geo::regionName($l['country'], $l['region'], $lg), ['uz', 'ru', 'en'])))) : '',
            $f('deal_type') === 'rent' ? 'ijara arenda rent' : ($f('deal_type') === 'service' ? 'hizmat usluga service' : ''),
            $cat['searchText'] ?? null,
            $sub['searchText'] ?? null,
        ];
        return implode(' ', array_filter($parts, fn ($x) => $x !== null && $x !== ''));
    }

    public static function hasPaidBadge($userId): bool
    {
        return (bool) ($userId && Db::get("SELECT 1 FROM users WHERE id = ? AND COALESCE(badge_until, '') > ?", $userId, Util::now()));
    }

    public static function verifiedType($userId, ?array $company): ?string
    {
        if ($company && $company['verification'] === 'verified') return 'docs';
        return self::hasPaidBadge($userId) ? 'paid' : null;
    }

    private static function r1($n)
    {
        return Util::num(Money::jsRound($n * 10) / 10);
    }

    public static function sellerInfo($userId, $companyId): array
    {
        if ($companyId) {
            $c = Db::get("SELECT c.*, (SELECT COUNT(*) FROM listings WHERE company_id = c.id AND status = 'active') AS active_listings FROM companies c WHERE c.id = ?", $companyId);
            if ($c) {
                $vt = self::verifiedType($c['owner_id'], $c);
                return [
                    'type' => 'company', 'user_id' => (int) $c['owner_id'], 'company_id' => (int) $c['id'], 'name' => $c['name'],
                    'verified' => (bool) $vt, 'verified_type' => $vt, 'rating' => self::r1($c['rating_avg']), 'reviews_count' => (int) $c['rating_count'],
                    'since' => substr($c['created_at'], 0, 4), 'city' => $c['city'], 'region' => $c['region'], 'country' => $c['country'],
                    'active_listings' => (int) $c['active_listings'], 'work_hours' => $c['work_hours'], 'logo' => Files::url($c['logo']),
                ];
            }
        }
        $u = Db::get('SELECT id, name, created_at FROM users WHERE id = ?', $userId);
        $r = Db::get('SELECT AVG(rating) AS avg, COUNT(*) AS n FROM reviews WHERE seller_id = ?', $userId);
        $paid = self::hasPaidBadge($userId);
        return [
            'type' => 'person', 'user_id' => $userId === null ? null : (int) $userId, 'company_id' => null, 'name' => ($u['name'] ?? null) ?: '—',
            'verified' => $paid, 'verified_type' => $paid ? 'paid' : null,
            'rating' => $r['n'] ? self::r1($r['avg']) : 0, 'reviews_count' => (int) $r['n'],
            'since' => $u ? substr($u['created_at'], 0, 4) : null,
            'active_listings' => (int) Db::val("SELECT COUNT(*) FROM listings WHERE user_id = ? AND status = 'active'", $userId),
        ];
    }

    // O'rtacha javob vaqti (daqiqa), oxirgi 60 kun — portativ (SQLite julianday o'rniga PHP)
    public static function responseMinutes($sellerId): ?int
    {
        $rows = Db::all(
            'SELECT c.id, MIN(b.created_at) AS b, MIN(s.created_at) AS s FROM conversations c
             JOIN messages b ON b.conversation_id = c.id AND b.sender_id = c.buyer_id
             JOIN messages s ON s.conversation_id = c.id AND s.sender_id = c.seller_id AND s.created_at >= b.created_at
             WHERE c.seller_id = ? AND c.created_at >= ? GROUP BY c.id',
            $sellerId, Util::now('-60 days'),
        );
        if (!$rows) return null;
        $sum = 0;
        foreach ($rows as $r) $sum += (strtotime($r['s'] . ' UTC') - strtotime($r['b'] . ' UTC')) / 60;
        $m = $sum / count($rows);
        return $m ? max(1, (int) Money::jsRound($m)) : null;
    }

    public static function location(array $l, string $lang): array
    {
        return ['country' => $l['country'], 'country_name' => Geo::countryName($l['country'], $lang), 'region' => $l['region'], 'region_name' => Geo::regionName($l['country'], $l['region'], $lang), 'city' => $l['city']];
    }

    public static function facts(array $l, string $lang): array
    {
        return [
            'year' => $l['year'], 'hours' => $l['hours'], 'mileage_km' => $l['mileage_km'], 'power_hp' => $l['power_hp'], 'weight_kg' => $l['weight_kg'],
            'capacity_t' => Util::num($l['capacity_t']), 'condition' => $l['condition'], 'condition_label' => $l['condition'] ? I18n::t($lang, "cond.{$l['condition']}") : null,
            'stock_qty' => $l['stock_qty'], 'with_operator' => (bool) $l['with_operator'], 'min_order' => $l['min_order'], 'brand' => $l['brand'], 'model' => $l['model'],
            'part_number' => $l['part_number'], 'grade' => $l['grade'], 'size_text' => $l['size_text'], 'pack' => $l['pack'], 'delivery' => (bool) $l['delivery'],
        ];
    }

    // ctx: ['lang', 'currency', 'favs' => set|null]
    public static function ctx(): array
    {
        return ['lang' => Ctx::$lang, 'currency' => Ctx::$currency, 'favs' => self::favoritesSet(Ctx::uid())];
    }

    public static function card(array $l, array $ctx, array &$cache = []): array
    {
        $lang = $ctx['lang'];
        $key = "{$l['user_id']}:{$l['company_id']}";
        $cache[$key] ??= self::sellerInfo($l['user_id'], $l['company_id']);
        $s = $cache[$key];
        $cover = array_key_exists('cover', $l) ? $l['cover'] : Db::val('SELECT path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id LIMIT 1', $l['id']);
        $disc = $l['price'] !== null ? (Promos::discounts()[$l['id']] ?? null) : null;
        $price = Money::priceView($l, $lang, $ctx['currency']);
        $promo = null;
        if ($disc) {
            $old = $price;
            $price = Money::priceView(['price' => Money::jsRound($l['price'] * (100 - $disc['pct'])) / 100] + $l, $lang, $ctx['currency']) + ['old_formatted' => $old['formatted']];
            $promo = ['slug' => $disc['promo']['slug'], 'pct' => $disc['pct'], 'theme' => $disc['promo']['theme'], 'emoji' => $disc['promo']['emoji']];
        }
        $now = Util::now();
        $tierOn = $l['tier'] && ($l['tier_until'] ?? '') > $now;
        $out = [
            'id' => (int) $l['id'],
            'title' => $l['title'],
            'deal_type' => $l['deal_type'],
            'deal_label' => I18n::t($lang, "deal.{$l['deal_type']}"),
            'kind' => $l['kind'],
            'category' => Categories::brief(Categories::byId($l['category_id']), $lang),
            'subcategory' => Categories::brief(Categories::byId($l['subcategory_id']), $lang),
            'price' => $price,
            'promo' => $promo,
            'facts' => self::facts($l, $lang),
            'location' => self::location($l, $lang),
            'seller' => ['name' => $s['name'], 'verified' => $s['verified'], 'verified_type' => $s['verified_type'], 'rating' => $s['rating'], 'reviews_count' => $s['reviews_count'], 'company_id' => $s['company_id'], 'user_id' => $s['user_id']],
            'cover' => self::thumbUrl($cover),
        ];
        if (array_key_exists('photos_count', $l) && $l['photos_count'] !== null) $out['photos_count'] = (int) $l['photos_count'];
        return $out + [
            'status' => $l['status'],
            'status_label' => I18n::t($lang, "ls.{$l['status']}"),
            'is_favorite' => $ctx['favs'] ? isset($ctx['favs'][$l['id']]) : false,
            'promoted' => (bool) ($l['promoted_until'] && $l['promoted_until'] > $now),
            'tier' => $tierOn ? $l['tier'] : null,
            'tier_until' => $tierOn ? $l['tier_until'] : null,
            'highlighted' => (bool) ($l['highlighted_until'] && $l['highlighted_until'] > $now),
            'share_top' => (bool) ($l['share_until'] && $l['share_until'] > $now),
            'share_count' => (int) ($l['share_count'] ?: 0),
            'geo' => $l['lat'] !== null ? ['lat' => Util::num($l['lat']), 'lng' => Util::num($l['lng'])] : null,
            'views' => $l['views'],
            'published_at' => $l['published_at'],
            'bumped_at' => $l['bumped_at'],
        ];
    }

    public static function detail(array $l, array $ctx): array
    {
        $lang = $ctx['lang'];
        $base = self::card($l, $ctx);
        $photos = array_map(fn ($p) => ['id' => (int) $p['id'], 'url' => Files::url($p['path']), 'thumb' => self::thumbUrl($p['path'])], Db::all('SELECT id, path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id', $l['id']));
        $seller = self::sellerInfo($l['user_id'], $l['company_id']);
        $delivery = Http::parseJson($l['delivery'], null);
        $modelUrl = null;
        if ($l['brand']) {
            $f = Models::find(Models::slug($l['brand']), $l['model'] && $l['kind'] === 'equipment' ? Models::slug($l['model']) : null);
            if (!empty($f['brand'])) $modelUrl = !empty($f['model']) ? "/model/{$f['brand']['slug']}/{$f['model']['slug']}" : "/model/{$f['brand']['slug']}";
        }
        $rt = $l['deal_type'] === 'rent' ? Http::parseJson($l['rent_terms'], null) : null;
        $rent = null;
        if ($rt) {
            $rates = [];
            foreach (($rt['rates'] ?? []) as $k => $v) $rates[$k] = Money::formatAmount($v, $l['currency'], $lang);
            $rent = $rt + [
                'rates_fmt' => $rates ?: (object) [],
                'delivery_price_fmt' => !empty($rt['delivery_price']) ? Money::formatAmount($rt['delivery_price'], $l['currency'], $lang) : null,
                'area_names' => array_values(array_filter(array_map(fn ($r) => Geo::regionName($l['country'], $r, $lang), $rt['areas'] ?? []))),
            ];
        }
        $out = ['model_url' => $modelUrl, 'rent_terms' => $rent] + $base;
        return array_merge($out, [
            'description' => $l['description'],
            'photos' => $photos,
            'cover' => $photos[0]['url'] ?? null,
            'vat_rate' => Util::num($l['vat_rate']),
            'leasing' => (bool) $l['leasing'],
            'drive' => $l['drive'],
            'docs' => $l['docs'],
            'manufacturer' => $l['manufacturer'],
            'warranty_months' => $l['warranty_months'],
            'analogs' => $l['analogs'],
            'compatibility' => Http::parseJson($l['compatibility'], []) ?? [],
            'compatibility_note' => $l['compatibility_note'],
            'attrs' => Http::parseJson($l['attrs'], []) ?? [],
            'delivery' => $delivery,
            'location' => self::location($l, $lang) + ['address' => $l['address'], 'note' => $l['location_note'], 'lat' => Util::num($l['lat']), 'lng' => Util::num($l['lng'])],
            'seller' => $seller + [
                'contact_name' => $l['contact_name'],
                'phone_masked' => Geo::maskPhone($l['contact_phone']),
                'accept_messages' => (bool) $l['accept_messages'],
                'response_minutes' => self::responseMinutes($l['user_id']),
            ],
            'reject_reason' => $l['reject_reason'],
            'created_at' => $l['created_at'],
            'updated_at' => $l['updated_at'],
        ]);
    }

    // ---------- Qidiruv ----------
    public static function sorts(): array
    {
        $tier = "(CASE WHEN COALESCE(l.tier_until, '') > :now1 THEN (CASE l.tier WHEN 'vip' THEN 3 WHEN 'gold' THEN 2 WHEN 'premium' THEN 1 ELSE 0 END) ELSE 0 END) DESC";
        $share = "(CASE WHEN COALESCE(l.share_until, '') > :now2 THEN 1 ELSE 0 END)";
        $promo = "$tier, (CASE WHEN COALESCE(l.promoted_until, '') > :now3 THEN 1 ELSE 0 END) DESC, $share DESC, (CASE WHEN COALESCE(l.share_until, '') > :now4 THEN l.share_count ELSE 0 END) DESC";
        return [
            'new' => "$promo, l.bumped_at DESC, l.id DESC",
            'price_asc' => 'l.price_usd IS NULL, l.price_usd ASC, l.id DESC',
            'price_desc' => 'l.price_usd IS NULL, l.price_usd DESC, l.id DESC',
            'popular' => 'l.views DESC, l.id DESC',
            'shared' => 'l.share_count DESC, l.views DESC, l.id DESC',
            'year_desc' => 'l.year IS NULL, l.year DESC, l.id DESC',
        ];
    }

    // ORDER BY dagi :nowN o'rniga qiymat (PDO pozitsion parametrlari bilan aralashtirmaslik uchun)
    public static function order(?string $sort): string
    {
        $s = self::sorts();
        $o = $s[$sort ?? ''] ?? $s['new'];
        $now = "'" . Util::now() . "'";
        return preg_replace('/:now\d/', $now, $o);
    }

    public static function list($v): array
    {
        if ($v === null || $v === '') return [];
        $a = is_array($v) ? $v : explode(',', Util::jsString($v));
        return array_values(array_filter(array_map(fn ($s) => trim(Util::jsString($s)), $a), fn ($s) => $s !== ''));
    }

    private static function numq($v): ?float
    {
        if ($v === null || $v === '' || is_array($v)) return null;
        return is_numeric(trim((string) $v)) ? (float) $v : null;
    }

    public static function buildWhere(array $q, string $currency, ?string $exclude = null): array
    {
        $where = ["l.status = 'active'"];
        $params = [];
        $add = function (string $sql, ...$p) use (&$where, &$params) { $where[] = $sql; array_push($params, ...$p); };

        if (!empty($q['q'])) {
            $toks = array_slice(array_values(array_filter(explode(' ', I18n::normalizeSearch(Util::jsString($q['q']))))), 0, 8);
            foreach ($toks as $tok) {
                $vars = I18n::searchVariants($tok);
                $add('(' . implode(' OR ', array_fill(0, count($vars), 'l.search_text LIKE ?')) . ')', ...array_map(fn ($v) => "%$v%", $vars));
            }
        }
        $cat = Categories::find($q['category'] ?? null);
        if ($cat) $add($cat['parent_id'] ? 'l.subcategory_id = ?' : 'l.category_id = ?', $cat['id']);
        if ($exclude !== 'subcategory') {
            $subs = array_values(array_filter(array_map([Categories::class, 'find'], self::list($q['subcategory'] ?? null))));
            if ($subs) $add('l.subcategory_id IN (' . Db::in($subs) . ')', ...array_column($subs, 'id'));
        }
        if ($exclude !== 'deal_type') {
            $deals = array_values(array_filter(self::list($q['deal_type'] ?? null), fn ($d) => in_array($d, ['sale', 'rent', 'service'], true)));
            if ($deals) $add('l.deal_type IN (' . Db::in($deals) . ')', ...$deals);
        }
        $kinds = array_values(array_filter(self::list($q['kind'] ?? null), fn ($k) => in_array($k, ['equipment', 'part', 'material', 'service'], true)));
        if ($kinds) $add('l.kind IN (' . Db::in($kinds) . ')', ...$kinds);
        $countries = array_map('strtoupper', self::list($q['country'] ?? null));
        if ($countries) $add('l.country IN (' . Db::in($countries) . ')', ...$countries);
        $regions = self::list($q['region'] ?? null);
        if ($regions) $add('(l.region IN (' . Db::in($regions) . ") OR (l.deal_type = 'rent' AND (" . implode(' OR ', array_fill(0, count($regions), 'l.rent_terms LIKE ?')) . ')))', ...$regions, ...array_map(fn ($r) => "%\"$r\"%", $regions));
        if (!empty($q['city'])) $add('l.search_text LIKE ?', '%' . I18n::normalizeSearch(Util::jsString($q['city'])) . '%');
        $pmin = self::numq($q['price_min'] ?? null);
        $pmax = self::numq($q['price_max'] ?? null);
        if (!empty($q['price_min']) && $pmin !== null) $add('l.price_usd >= ?', Money::toUsd($pmin, $currency) * 0.999);
        if (!empty($q['price_max']) && $pmax !== null) $add('l.price_usd <= ?', Money::toUsd($pmax, $currency) * 1.001);
        if (!empty($q['year_min'])) $add('l.year >= ?', self::numq($q['year_min']));
        if (!empty($q['year_max'])) $add('l.year <= ?', self::numq($q['year_max']));
        $conds = array_values(array_filter(self::list($q['condition'] ?? null), fn ($c) => in_array($c, ['new', 'used'], true)));
        if ($conds) $add('l.condition IN (' . Db::in($conds) . ')', ...$conds);
        if ($exclude !== 'brand') {
            $brands = array_map('mb_strtolower', self::list($q['brand'] ?? null));
            if ($brands) $add('LOWER(l.brand) IN (' . Db::in($brands) . ')', ...$brands);
        }
        $vq = $q['verified'] ?? null;
        if ($vq === '1' || $vq === 'true' || $vq === true) {
            $add("(l.company_id IN (SELECT id FROM companies WHERE verification = 'verified') OR l.user_id IN (SELECT id FROM users WHERE COALESCE(badge_until, '') > ?))", Util::now());
        }
        if (!empty($q['company'])) $add('l.company_id = ?', self::numq($q['company']));
        if (!empty($q['seller'])) $add('l.user_id = ?', self::numq($q['seller']));
        $is1 = fn ($k) => ($q[$k] ?? null) === '1';
        if ($is1('leasing')) $where[] = 'l.leasing = 1';
        if ($is1('vat')) $where[] = 'l.vat_rate IS NOT NULL AND l.vat_rate > 0';
        if (!empty($q['hours_max'])) $add('l.hours <= ?', self::numq($q['hours_max']));
        if (!empty($q['power_min'])) $add('l.power_hp >= ?', self::numq($q['power_min']));
        if (!empty($q['model'])) $add('LOWER(l.model) = ?', mb_strtolower(Util::jsString($q['model'])));
        if ($is1('drive4')) $where[] = "(l.drive LIKE '%4×4%' OR l.drive LIKE '%4x4%' OR l.drive LIKE '%4WD%')";
        if ($is1('docs')) $where[] = "l.docs IS NOT NULL AND l.docs != ''";
        if ($is1('private')) $where[] = 'l.company_id IS NULL';
        if ($is1('delivery')) $where[] = 'l.delivery IS NOT NULL';
        if ($is1('with_operator')) $where[] = 'l.with_operator = 1';
        if ($is1('in_stock')) $where[] = '(l.stock_qty IS NULL OR l.stock_qty > 0)';
        if (!empty($q['grade'])) $add('LOWER(l.grade) = ?', mb_strtolower(Util::jsString($q['grade'])));
        if ($is1('with_photos')) $where[] = 'EXISTS (SELECT 1 FROM listing_photos p WHERE p.listing_id = l.id)';
        $days = self::numq($q['period_days'] ?? null);
        if ($days > 0) $add('l.published_at >= ?', Util::now('-' . (int) min(365, $days) . ' days'));
        if (!empty($q['exclude_id'])) $add('l.id != ?', self::numq($q['exclude_id']));
        if ($is1('promoted')) $add('l.promoted_until > ?', Util::now());
        $geo = self::nearOf($q);
        if ($geo) {
            $dLat = $geo['r'] / 111.32;
            $dLng = $geo['r'] / (111.32 * $geo['cos']);
            $add('l.lat BETWEEN ? AND ? AND l.lng BETWEEN ? AND ?', $geo['lat'] - $dLat, $geo['lat'] + $dLat, $geo['lng'] - $dLng, $geo['lng'] + $dLng);
            $add('((l.lat - ?) * (l.lat - ?) + (l.lng - ?) * (l.lng - ?) * ?) * 12392.1 <= ?', $geo['lat'], $geo['lat'], $geo['lng'], $geo['lng'], $geo['cos'] * $geo['cos'], $geo['r'] * $geo['r']);
        }
        return ['sql' => implode(' AND ', $where), 'params' => $params];
    }

    public static function nearOf(array $q): ?array
    {
        if (empty($q['near'])) return null;
        $p = array_map('trim', explode(',', Util::jsString($q['near'])));
        if (count($p) < 2 || !is_numeric($p[0]) || !is_numeric($p[1])) return null;
        [$lat, $lng] = [(float) $p[0], (float) $p[1]];
        $r = min(2000, max(1, (float) ($q['radius_km'] ?? 0) ?: 100));
        if (abs($lat) > 90 || abs($lng) > 180) return null;
        return ['lat' => $lat, 'lng' => $lng, 'r' => $r, 'cos' => cos($lat * M_PI / 180)];
    }

    public static function distanceKm(array $a, array $b): int
    {
        $dLat = ($b['lat'] - $a['lat']) * M_PI / 180;
        $dLng = ($b['lng'] - $a['lng']) * M_PI / 180;
        $s = sin($dLat / 2) ** 2 + cos($a['lat'] * M_PI / 180) * cos($b['lat'] * M_PI / 180) * sin($dLng / 2) ** 2;
        return (int) Money::jsRound(2 * 6371 * asin(sqrt($s)));
    }

    public static function search(array $q, array $ctx, array $pg): array
    {
        $w = self::buildWhere($q, $ctx['currency']);
        $geo = self::nearOf($q);
        $order = self::order($q['sort'] ?? null);
        $op = [];
        if (($q['sort'] ?? null) === 'distance' && $geo) {
            $order = '((l.lat - ?) * (l.lat - ?) + (l.lng - ?) * (l.lng - ?) * ?) ASC';
            $op = [$geo['lat'], $geo['lat'], $geo['lng'], $geo['lng'], $geo['cos'] * $geo['cos']];
        }
        $total = (int) Db::val("SELECT COUNT(*) FROM listings l WHERE {$w['sql']}", $w['params']);
        $rows = Db::all('SELECT ' . self::CARD_COLS . " FROM listings l WHERE {$w['sql']} ORDER BY $order LIMIT ? OFFSET ?", $w['params'], $op, $pg['perPage'], $pg['offset']);
        $cache = [];
        $out = [];
        foreach ($rows as $r) {
            $c = self::card($r, $ctx, $cache);
            if ($geo && $r['lat'] !== null) $c['distance_km'] = self::distanceKm($geo, ['lat' => (float) $r['lat'], 'lng' => (float) $r['lng']]);
            $out[] = $c;
        }
        return ['rows' => $out, 'total' => $total];
    }

    public static function facets(array $q, array $ctx): array
    {
        $lang = $ctx['lang'];
        $cur = $ctx['currency'];
        $b = self::buildWhere($q, $cur, 'brand');
        $brands = array_map(fn ($r) => ['value' => $r['value'], 'count' => (int) $r['count']], Db::all(
            "SELECT MIN(l.brand) AS value, COUNT(*) AS count, MIN(l.id) AS fid FROM listings l WHERE {$b['sql']} AND l.brand IS NOT NULL AND l.brand != ''
             GROUP BY LOWER(l.brand) ORDER BY count DESC, fid ASC LIMIT 30", $b['params']));
        $s = self::buildWhere($q, $cur, 'subcategory');
        $subs = array_map(fn ($r) => (Categories::brief(Categories::byId($r['id']), $lang) ?? []) + ['count' => (int) $r['count']], Db::all(
            "SELECT l.subcategory_id AS id, COUNT(*) AS count FROM listings l WHERE {$s['sql']} AND l.subcategory_id IS NOT NULL GROUP BY l.subcategory_id ORDER BY count DESC, l.subcategory_id ASC", $s['params']));
        $d = self::buildWhere($q, $cur, 'deal_type');
        $deals = array_map(fn ($r) => ['value' => $r['value'], 'count' => (int) $r['count'], 'label' => I18n::t($lang, "deal.{$r['value']}")],
            Db::all("SELECT l.deal_type AS value, COUNT(*) AS count FROM listings l WHERE {$d['sql']} GROUP BY l.deal_type ORDER BY l.deal_type", $d['params']));
        $a = self::buildWhere($q, $cur);
        $rg = Db::get("SELECT MIN(l.price_usd) AS pmin, MAX(l.price_usd) AS pmax, MIN(l.year) AS ymin, MAX(l.year) AS ymax FROM listings l WHERE {$a['sql']}", $a['params']);
        return [
            'brands' => $brands,
            'subcategories' => $subs,
            'deal_types' => $deals,
            'price' => ['min' => Money::roundNice(Money::fromUsd($rg['pmin'], $cur), $cur), 'max' => Money::roundNice(Money::fromUsd($rg['pmax'], $cur), $cur), 'currency' => $cur],
            'year' => ['min' => $rg['ymin'], 'max' => $rg['ymax']],
        ];
    }

    public static function matchesQuery(int $listingId, array $query): bool
    {
        $w = self::buildWhere($query, ($query['currency'] ?? null) ?: 'USD');
        return (bool) Db::get("SELECT 1 FROM listings l WHERE {$w['sql']} AND l.id = ?", $w['params'], $listingId);
    }

    public static function favoritesSet(?int $userId): ?array
    {
        if (!$userId) return null;
        $s = [];
        foreach (Db::all('SELECT listing_id FROM favorites WHERE user_id = ?', $userId) as $r) $s[$r['listing_id']] = true;
        return $s;
    }

    public static function cardsByIds(string $sql, array $params, array $ctx): array
    {
        $cache = [];
        return array_map(function ($r) use ($ctx, &$cache) { return self::card($r, $ctx, $cache); }, Db::all(preg_replace('/SELECT l\.\*/', 'SELECT ' . self::CARD_COLS, $sql, 1), $params));
    }
}
