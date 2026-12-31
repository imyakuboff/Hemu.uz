<?php

namespace App\Hemu;

// src/lib/seo.js — qidiruv tizimlari uchun: sarlavha, tavsif, hreflang, Open Graph, JSON-LD, sitemap, robots
class Seo
{
    const HREFLANG = ['prs' => 'fa-AF'];
    const LANG_CUR = ['uz' => 'UZS', 'kk' => 'KZT', 'ky' => 'KGS', 'tg' => 'TJS', 'tk' => 'TMT', 'az' => 'AZN', 'prs' => 'AFN', 'ps' => 'AFN', 'ru' => 'USD', 'en' => 'USD'];
    const SECTIONS = [
        '/transportsale' => ['src' => 'listings', 'where' => "kind = 'equipment' AND deal_type = 'sale'", 'name' => 'seo.sec_transportsale'],
        '/transportrental' => ['src' => 'listings', 'where' => "deal_type = 'rent'", 'name' => 'seo.sec_transportrental'],
        '/sparepart' => ['src' => 'listings', 'where' => "kind = 'part'", 'name' => 'seo.sec_sparepart'],
        '/feed' => ['src' => 'listings', 'where' => '1 = 1', 'name' => 'seo.sec_feed'],
        '/mechanic' => ['src' => 'specialists', 'where' => "kind = 'mechanic'", 'name' => 'seo.sec_mechanic', 'desc' => 'seo.sec_desc_people'],
        '/driver' => ['src' => 'specialists', 'where' => "kind = 'driver'", 'name' => 'seo.sec_driver', 'desc' => 'seo.sec_desc_people'],
        '/application' => ['src' => 'requests', 'name' => 'seo.sec_application', 'desc' => 'seo.sec_desc_offers'],
        '/sellers' => ['src' => 'companies', 'name' => 'seo.sec_sellers', 'desc' => 'seo.sec_desc_offers'],
    ];
    const ALIASES = ['/transport-repair' => '/mechanic'];
    const STATIC = ['/about' => 'seo.page_about', '/contact' => 'seo.page_contact', '/plans' => 'seo.page_plans', '/urgent' => 'seo.page_urgent', '/verified' => 'seo.page_verified', '/terms' => 'seo.page_terms', '/privacy' => 'seo.page_privacy'];

    public static function publicDir(): string
    {
        return Cfg::env('PUBLIC_DIR') ?: realpath(base_path('../public'));
    }

    private static function esc($s): string
    {
        return htmlspecialchars(Util::jsString($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function site(): string
    {
        return Cfg::get('siteUrl');
    }

    private static function abs(?string $u): ?string
    {
        if (!$u) return null;
        if (preg_match('#^https?:#', $u)) return $u;
        return self::site() . (str_starts_with($u, '/') ? '' : '/uploads/') . $u;
    }

    public static function withLang(string $url, ?string $lang): string
    {
        return $lang ? $url . (str_contains($url, '?') ? '&' : '?') . "lang=$lang" : $url;
    }

    private static function t(string $lang, string $k, ?array $p = null): string
    {
        return I18n::t($lang, $k, $p);
    }

    private static function fmtUsd($usd, string $lang): string
    {
        $cur = self::LANG_CUR[$lang] ?? 'USD';
        $v = Money::fromUsd((float) $usd, $cur);
        return $v === null ? Money::formatAmount((int) Money::jsRound($usd), 'USD', $lang) : Money::formatAmount(Money::roundNice($v, $cur), $cur, $lang);
    }

    private static function money($v, ?string $c, string $lang): string
    {
        return $v !== null && $v !== '' && (float) $v ? Money::formatAmount(Util::num($v), $c ?: 'USD', $lang) : '';
    }

    private static function crumbs(string $lang, array $items): array
    {
        $all = array_merge([[self::t($lang, 'seo.crumb_home'), '/']], $items);
        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn ($x, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0]] + ($x[1] ? ['item' => self::site() . $x[1]] : []), $all, array_keys($all))];
    }

    private static function itemList(array $names): array
    {
        $names = array_values($names);
        return ['@type' => 'ItemList', 'numberOfItems' => count($names), 'itemListElement' => array_map(fn ($n, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $n], array_slice($names, 0, 30), array_keys(array_slice($names, 0, 30)))];
    }

    private static function listRows(array $rows, string $lang): string
    {
        $o = '<ul class="seo-list">';
        foreach ($rows as $l) {
            $price = $l['price'] !== null ? Money::formatAmount(Util::num($l['price']), $l['currency'], $lang) : '';
            $o .= '<li><a href="' . self::esc(self::withLang("/listing/{$l['id']}", $lang)) . '">' . self::esc($l['title']) . '</a>' . ($price ? ' — ' . self::esc($price) : '') . ($l['city'] ? ' · ' . self::esc($l['city']) : '') . '</li>';
        }
        return $o . '</ul>';
    }

    private static function sectionRows(array $sec, string $lang): array
    {
        $w = !empty($sec['where']) ? " AND {$sec['where']}" : '';
        $amount = fn ($v, $c) => self::money($v, $c, $lang);
        $note = fn (...$x) => implode(' · ', array_filter($x, fn ($y) => $y !== null && $y !== ''));
        if ($sec['src'] === 'listings') return array_map(fn ($l) => ['href' => "/listing/{$l['id']}", 'title' => $l['title'], 'note' => $note($amount($l['price'], $l['currency']), $l['city'])], Db::all("SELECT id, title, price, currency, city FROM listings WHERE status = 'active'$w ORDER BY bumped_at DESC, id DESC LIMIT 40"));
        if ($sec['src'] === 'specialists') return array_map(fn ($s) => ['href' => "/specialist/{$s['id']}", 'title' => $s['headline'], 'note' => $note($amount($s['rate'], $s['currency']), $s['city'])], Db::all("SELECT id, headline, city, rate, currency FROM specialists WHERE status = 'active'$w ORDER BY updated_at DESC, id DESC LIMIT 40"));
        if ($sec['src'] === 'requests') return array_map(fn ($x) => ['href' => null, 'title' => $x['title'], 'note' => $note($amount($x['budget_max'], $x['currency']), $x['city'])], Db::all("SELECT id, title, city, budget_max, currency FROM requests WHERE status = 'open' ORDER BY id DESC LIMIT 40"));
        return array_map(fn ($c) => ['href' => "/company/{$c['id']}", 'title' => $c['name'], 'note' => $note($c['activity'], $c['city'])], Db::all('SELECT id, name, city, activity FROM companies ORDER BY rating_avg DESC, id LIMIT 60'));
    }

    private static function sectionMeta(string $path, array $sec, string $lang, ?string $qLang): array
    {
        $name = self::t($lang, $sec['name']);
        $rows = self::sectionRows($sec, $lang);
        $desc = self::t($lang, $sec['desc'] ?? 'seo.catalog_desc', ['name' => $name, 'n' => count($rows)]);
        $list = '<ul class="seo-list">' . implode('', array_map(fn ($r) => '<li>' . ($r['href'] ? '<a href="' . self::esc(self::withLang($r['href'], $lang)) . '">' . self::esc($r['title']) . '</a>' : '<b>' . self::esc($r['title']) . '</b>') . ($r['note'] ? ' — ' . self::esc($r['note']) : '') . '</li>', $rows)) . '</ul>';
        $body = '<nav class="crumbs"><a href="' . self::withLang('/', $lang) . '">HEMU.UZ</a> / ' . self::esc($name) . "</nav>\n    <h1>" . self::esc($name) . '</h1><p>' . self::esc($desc) . "</p>$list";
        $ld = ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, [[$name, $path]]), ['@type' => 'CollectionPage', 'name' => $name, 'description' => $desc, 'url' => self::site() . $path] + self::itemList(array_column($rows, 'title'))]];
        return ['lang' => $lang, 'qLang' => $qLang, 'title' => "$name | HEMU.UZ", 'description' => $desc, 'url' => $path, 'body' => $body, 'ld' => $ld];
    }

    private static function catName(array $c, string $lang): string
    {
        return (string) I18n::pick($c['names'], $lang);
    }

    public static function metaFor(string $path, array $q, ?string $acceptLang): array
    {
        $qLang = I18n::normalizeLang($q['lang'] ?? null);
        $lang = ($qLang && in_array($qLang, I18n::langs(), true) ? $qLang : null) ?: (I18n::pickFromAcceptLanguage($acceptLang) ?: 'ru');
        $base = ['title' => self::t($lang, 'seo.default_title'), 'description' => self::t($lang, 'seo.default_desc')];
        $site = self::site();
        $year = (int) date('Y');

        if (preg_match('#^/listing/(\d+)$#', $path, $m)) {
            $l = Db::get("SELECT * FROM listings WHERE id = ? AND status = 'active'", (int) $m[1]);
            if ($l) {
                $photo = Db::val('SELECT path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id LIMIT 1', $l['id']);
                $price = $l['price'] !== null ? Money::formatAmount(Util::num($l['price']), $l['currency'], $lang) : '';
                $desc = implode(' · ', array_filter([$price, $l['city'], $l['year']])) . '. ' . mb_substr(preg_replace('/\s+/u', ' ', (string) $l['description']), 0, 220);
                $seller = $l['company_id'] ? Db::get('SELECT id, name FROM companies WHERE id = ?', $l['company_id']) : null;
                $props = array_values(array_filter([
                    $l['year'] ? ['@type' => 'PropertyValue', 'name' => 'year', 'value' => (int) $l['year']] : null,
                    $l['hours'] ? ['@type' => 'PropertyValue', 'name' => 'engineHours', 'value' => (int) $l['hours']] : null,
                    $l['power_hp'] ? ['@type' => 'PropertyValue', 'name' => 'enginePower', 'value' => (int) $l['power_hp'], 'unitCode' => 'HJ'] : null,
                ]));
                $product = array_filter([
                    '@type' => 'Product', 'name' => $l['title'], 'description' => mb_substr((string) $l['description'], 0, 1000),
                    'image' => $photo ? [self::abs($photo)] : null, 'brand' => $l['brand'] ? ['@type' => 'Brand', 'name' => $l['brand']] : null,
                    'sku' => $l['part_number'] ?: null, 'mpn' => $l['model'] ?: null,
                    'additionalProperty' => $props ?: null,
                    'offers' => $l['price'] !== null ? array_filter([
                        '@type' => 'Offer', 'price' => Util::num($l['price']), 'priceCurrency' => $l['currency'], 'availability' => 'https://schema.org/InStock',
                        'priceValidUntil' => gmdate('Y-m-d', time() + 90 * 86400),
                        'itemCondition' => $l['condition'] === 'new' ? 'https://schema.org/NewCondition' : 'https://schema.org/UsedCondition', 'url' => "$site/listing/{$l['id']}",
                        'areaServed' => ($l['city'] || $l['country']) ? implode(', ', array_filter([$l['city'], Geo::countryName($l['country'], $lang)])) : null,
                        'seller' => $seller ? ['@type' => 'Organization', 'name' => $seller['name'], 'url' => "$site/company/{$seller['id']}"] : ['@id' => "$site/#org"],
                    ], fn ($v) => $v !== null) : null,
                ], fn ($v) => $v !== null);
                $lc = Categories::byId($l['subcategory_id']) ?? Categories::byId($l['category_id']);
                $crumbs = array_merge($lc ? [[self::catName($lc, $lang), "/catalog?category={$lc['slug']}"]] : [], [[$l['title'], "/listing/{$l['id']}"]]);
                $c = $lc;
                $loc = implode(', ', array_filter([$l['city'], Geo::regionName($l['country'], $l['region'], $lang), Geo::countryName($l['country'], $lang)]));
                $facts = implode(' · ', array_filter([$l['brand'], $l['model'], $l['year'], $l['hours'] ? "{$l['hours']} h" : null, $l['mileage_km'] ? "{$l['mileage_km']} km" : null, $l['power_hp'] ? "{$l['power_hp']} hp" : null]));
                $body = '<nav class="crumbs"><a href="' . self::withLang('/', $lang) . '">HEMU.UZ</a>' . ($c ? ' / <a href="' . self::esc(self::withLang("/catalog?category={$c['slug']}", $lang)) . '">' . self::esc(self::catName($c, $lang)) . '</a>' : '') . "</nav>\n    <h1>" . self::esc($l['title']) . "</h1>\n    "
                    . ($price ? '<p class="price"><b>' . self::esc($price) . '</b></p>' : '') . "\n    " . ($facts ? '<p>' . self::esc($facts) . '</p>' : '') . "\n    " . ($loc ? '<p>' . self::esc($loc) . '</p>' : '') . "\n    "
                    . '<div class="desc">' . str_replace("\n", '<br>', self::esc($l['description'] ?: '')) . '</div>';
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => $l['title'] . ($price ? " — $price" : '') . ' | HEMU.UZ', 'description' => $desc, 'image' => self::abs($photo), 'url' => "/listing/{$l['id']}", 'type' => 'product',
                    'ld' => ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, $crumbs), $product]], 'body' => $body];
            }
        }
        if ($path === '/catalog' && !empty($q['category'])) {
            $c = Categories::find($q['category']);
            if ($c) {
                $name = self::catName($c, $lang);
                $col = $c['parent_id'] ? 'subcategory_id' : 'category_id';
                $n = (int) Db::val("SELECT COUNT(*) FROM listings WHERE status = 'active' AND $col = ?", $c['id']);
                $rows = Db::all("SELECT id, title, price, currency, city FROM listings WHERE status = 'active' AND $col = ? ORDER BY bumped_at DESC, id DESC LIMIT 40", $c['id']);
                $desc = self::t($lang, 'seo.catalog_desc', ['name' => $name, 'n' => $n]);
                $body = '<h1>' . self::esc($name) . '</h1><p>' . self::esc($desc) . '</p>' . self::listRows($rows, $lang) . "\n        <p><a href=\"" . self::esc(self::withLang("/prices?category={$c['slug']}", $lang)) . '">' . self::esc(self::t($lang, 'seo.prices_title', ['name' => $name, 'year' => $year])) . '</a></p>';
                $parent = $c['parent_id'] ? Categories::byId($c['parent_id']) : null;
                $ld = ['@context' => 'https://schema.org', '@graph' => [
                    self::crumbs($lang, array_merge($parent ? [[self::catName($parent, $lang), "/catalog?category={$parent['slug']}"]] : [], [[$name, "/catalog?category={$c['slug']}"]])),
                    ['@type' => 'CollectionPage', 'name' => $name, 'description' => $desc, 'url' => "$site/catalog?category={$c['slug']}"] + self::itemList(array_column($rows, 'title')),
                ]];
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => self::t($lang, 'seo.catalog_title', ['name' => $name]) . ' | HEMU.UZ', 'description' => $desc, 'url' => "/catalog?category={$c['slug']}", 'body' => $body, 'ld' => $ld];
            }
        }
        if ($path === '/prices') {
            $c = !empty($q['category']) ? Categories::find($q['category']) : null;
            $name = $c ? self::catName($c, $lang) : self::t($lang, 'seo.prices_all');
            $w = ["status = 'active'", "deal_type = 'sale'", 'price_usd > 0', "COALESCE(brand, '') != ''"];
            $p = [];
            if ($c) { $w[] = $c['parent_id'] ? 'subcategory_id = ?' : 'category_id = ?'; $p[] = $c['id']; }
            $rows = Db::all("SELECT MIN(brand) AS brand, MIN(COALESCE(model, '')) AS model, COUNT(*) AS n, AVG(price_usd) AS avg, MIN(price_usd) AS min, MAX(price_usd) AS max FROM listings WHERE " . implode(' AND ', $w) . " GROUP BY LOWER(brand), LOWER(COALESCE(model, '')) ORDER BY n DESC, avg DESC LIMIT 60", $p);
            $n = array_sum(array_column($rows, 'n'));
            $title = self::t($lang, 'seo.prices_title', ['name' => $name, 'year' => $year]);
            $desc = self::t($lang, 'seo.prices_desc', ['name' => $c ? $name : 'HEMU.UZ', 'n' => $n]);
            $tbl = '';
            if ($rows) {
                $tbl = '<table class="seo-table"><thead><tr><th>' . self::esc(self::t($lang, 'seo.col_model')) . '</th><th>' . self::esc(self::t($lang, 'seo.col_avg')) . '</th><th>' . self::esc(self::t($lang, 'seo.col_range')) . '</th><th>' . self::esc(self::t($lang, 'seo.col_count')) . "</th></tr></thead><tbody>\n      ";
                foreach ($rows as $r) $tbl .= '<tr><td>' . self::esc(trim("{$r['brand']} {$r['model']}")) . '</td><td>' . self::esc(self::fmtUsd($r['avg'], $lang)) . '</td><td>' . self::esc(self::fmtUsd($r['min'], $lang)) . ' – ' . self::esc(self::fmtUsd($r['max'], $lang)) . "</td><td>{$r['n']}</td></tr>";
                $tbl .= "\n      </tbody></table>";
            }
            $body = '<h1>' . self::esc($title) . '</h1><p>' . self::esc($desc) . "</p>\n      $tbl\n      " . ($c ? '<p><a href="' . self::esc(self::withLang("/catalog?category={$c['slug']}", $lang)) . '">' . self::esc(self::t($lang, 'seo.see_all')) . ': ' . self::esc($name) . '</a></p>' : '');
            $ld = $rows ? ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $title, 'itemListElement' => array_map(fn ($r, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => trim("{$r['brand']} {$r['model']}")], array_slice($rows, 0, 20), array_keys(array_slice($rows, 0, 20)))] : null;
            return ['lang' => $lang, 'qLang' => $qLang, 'title' => "$title | HEMU.UZ", 'description' => $desc, 'url' => $c ? "/prices?category={$c['slug']}" : '/prices', 'body' => $body, 'ld' => $ld];
        }
        if ($path === '/categories') {
            $li = implode('', array_map(fn ($c) => '<li><a href="' . self::esc(self::withLang("/catalog?category={$c['slug']}", $lang)) . '">' . self::esc(self::catName($c, $lang)) . '</a>: ' . implode(', ', array_map(fn ($x) => '<a href="' . self::esc(self::withLang("/catalog?category={$x['slug']}", $lang)) . '">' . self::esc(self::catName($x, $lang)) . '</a>', $c['children'])) . '</li>', Categories::load()['roots']));
            return ['lang' => $lang, 'qLang' => $qLang] + $base + ['url' => '/categories', 'body' => '<h1>' . self::esc($base['title']) . "</h1><ul class=\"seo-list\">$li</ul>"];
        }
        if ($path === '/') {
            $rows = Db::all("SELECT id, title, price, currency, city FROM listings WHERE status = 'active' ORDER BY bumped_at DESC, id DESC LIMIT 30");
            $li = implode('', array_map(fn ($c) => '<li><a href="' . self::esc(self::withLang("/catalog?category={$c['slug']}", $lang)) . '">' . self::esc(self::catName($c, $lang)) . '</a> · <a href="' . self::esc(self::withLang("/prices?category={$c['slug']}", $lang)) . '">' . self::esc(self::t($lang, 'seo.see_prices')) . '</a></li>', Categories::load()['roots']));
            $body = '<h1>' . self::esc($base['title']) . '</h1><p>' . self::esc($base['description']) . "</p>\n      <ul class=\"seo-list\">$li</ul>\n      " . self::listRows($rows, $lang);
            $tg = preg_replace('/^@/', '', (string) Cfg::get('supportTelegram'));
            $org = ['@type' => 'Organization', '@id' => "$site/#org", 'name' => 'HEMU.UZ', 'url' => "$site/", 'logo' => "$site/img/icon-512.png"];
            if ($tg) $org['sameAs'] = ["https://t.me/$tg"];
            if (Cfg::get('supportPhone')) $org['contactPoint'] = ['@type' => 'ContactPoint', 'telephone' => Cfg::get('supportPhone'), 'contactType' => 'customer service', 'areaServed' => ['UZ', 'KZ', 'KG', 'TJ', 'TM', 'AZ', 'AF', 'RU'], 'availableLanguage' => ['uz', 'ru', 'en']];
            $ld = ['@context' => 'https://schema.org', '@graph' => [$org, [
                '@type' => 'WebSite', '@id' => "$site/#website", 'name' => 'HEMU.UZ', 'alternateName' => ['HEMU', 'hemu.uz'], 'url' => "$site/", 'inLanguage' => self::HREFLANG[$lang] ?? $lang,
                'publisher' => ['@id' => "$site/#org"],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => "$site/catalog?q={search_term_string}"], 'query-input' => 'required name=search_term_string'],
            ]]];
            return ['lang' => $lang, 'qLang' => $qLang] + $base + ['url' => '/', 'body' => $body, 'ld' => $ld];
        }
        $sec = self::ALIASES[$path] ?? $path;
        if (isset(self::SECTIONS[$sec])) return self::sectionMeta($sec, self::SECTIONS[$sec], $lang, $qLang);
        if (preg_match('#^/company/(\d+)$#', $path, $m)) {
            $c = Db::get('SELECT * FROM companies WHERE id = ?', (int) $m[1]);
            if ($c) {
                $loc = implode(', ', array_filter([$c['city'], Geo::regionName($c['country'], $c['region'], $lang), Geo::countryName($c['country'], $lang)]));
                $rows = Db::all("SELECT id, title, price, currency, city FROM listings WHERE status = 'active' AND company_id = ? ORDER BY bumped_at DESC, id DESC LIMIT 40", $c['id']);
                $desc = implode('. ', array_filter([$c['activity'], $loc])) . '. ' . self::t($lang, 'seo.catalog_desc', ['name' => $c['name'], 'n' => count($rows)]);
                $body = '<nav class="crumbs"><a href="' . self::withLang('/', $lang) . '">HEMU.UZ</a> / <a href="' . self::withLang('/sellers', $lang) . '">' . self::esc(self::t($lang, 'seo.sec_sellers')) . "</a></nav>\n        <h1>" . self::esc($c['name']) . '</h1>'
                    . ($c['activity'] ? '<p>' . self::esc($c['activity']) . '</p>' : '') . ($loc ? '<p>' . self::esc($loc) . '</p>' : '') . "\n        " . ($c['about'] ? '<div class="desc">' . self::esc($c['about']) . '</div>' : '') . self::listRows($rows, $lang);
                $addr = ['@type' => 'PostalAddress', 'addressCountry' => $c['country']];
                if ($c['region']) $addr['addressRegion'] = Geo::regionName($c['country'], $c['region'], $lang);
                if ($c['city']) $addr['addressLocality'] = $c['city'];
                if ($c['address']) $addr['streetAddress'] = $c['address'];
                $org = ['@type' => 'Organization', 'name' => $c['name'], 'url' => "$site/company/{$c['id']}"];
                if ($c['logo']) $org['logo'] = self::abs($c['logo']);
                if ($c['website']) $org['sameAs'] = [$c['website']];
                if ($c['phone']) $org['telephone'] = $c['phone'];
                if ($c['email']) $org['email'] = $c['email'];
                if ($c['about']) $org['description'] = mb_substr($c['about'], 0, 500);
                $org['address'] = $addr;
                if ($c['rating_count'] > 0) $org['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => Util::num(round($c['rating_avg'], 1)), 'reviewCount' => (int) $c['rating_count']];
                $ld = ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, [[self::t($lang, 'seo.sec_sellers'), '/sellers'], [$c['name'], "/company/{$c['id']}"]]), $org]];
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => $c['name'] . ($c['city'] ? " — {$c['city']}" : '') . ' | HEMU.UZ', 'description' => $desc, 'url' => "/company/{$c['id']}", 'image' => self::abs($c['logo']), 'body' => $body, 'ld' => $ld];
            }
        }
        if (preg_match('#^/specialist/(\d+)$#', $path, $m)) {
            $s = Db::get("SELECT * FROM specialists WHERE id = ? AND status = 'active'", (int) $m[1]);
            if ($s) {
                $key = $s['kind'] === 'driver' ? 'seo.sec_driver' : 'seo.sec_mechanic';
                $loc = implode(', ', array_filter([$s['city'], Geo::regionName($s['country'], $s['region'], $lang), Geo::countryName($s['country'], $lang)]));
                $rate = $s['rate'] ? Money::formatAmount(Util::num($s['rate']), $s['currency'] ?: 'USD', $lang) : '';
                $desc = trim(implode(' · ', array_filter([$s['headline'], $loc, $rate, $s['experience_years'] ? "{$s['experience_years']}+" : null])) . '. ' . mb_substr(preg_replace('/\s+/u', ' ', (string) $s['about']), 0, 180));
                $body = '<nav class="crumbs"><a href="' . self::withLang('/', $lang) . '">HEMU.UZ</a> / <a href="' . self::withLang("/{$s['kind']}", $lang) . '">' . self::esc(self::t($lang, $key)) . "</a></nav>\n        <h1>" . self::esc($s['headline']) . '</h1>'
                    . ($loc ? '<p>' . self::esc($loc) . '</p>' : '') . ($rate ? '<p class="price"><b>' . self::esc($rate) . '</b></p>' : '') . "\n        " . ($s['about'] ? '<div class="desc">' . self::esc($s['about']) . '</div>' : '');
                $svc = ['@type' => 'Service', 'name' => $s['headline'], 'serviceType' => self::t($lang, $key), 'url' => "$site/specialist/{$s['id']}"];
                if ($s['about']) $svc['description'] = mb_substr($s['about'], 0, 500);
                $svc['areaServed'] = $loc ?: $s['country'];
                $svc['provider'] = ['@id' => "$site/#org"];
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => $s['headline'] . ($s['city'] ? " — {$s['city']}" : '') . ' | HEMU.UZ', 'description' => $desc, 'url' => "/specialist/{$s['id']}", 'body' => $body,
                    'ld' => ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, [[self::t($lang, $key), "/{$s['kind']}"], [$s['headline'], "/specialist/{$s['id']}"]]), $svc]]];
            }
        }
        if (preg_match('#^/aksiya/([a-z0-9-]+)$#', $path, $m)) {
            $p = Db::get('SELECT * FROM promos WHERE slug = ? AND active = 1', $m[1]);
            if ($p) {
                $name = I18n::pick(json_decode($p['names'] ?: '{}', true), $lang) ?: $p['slug'];
                $sub = I18n::pick(json_decode($p['subtitles'] ?: '{}', true), $lang) ?: '';
                $ids = array_map(fn ($x) => (int) $x['listing_id'], Db::all('SELECT listing_id FROM promo_listings WHERE promo_id = ?', $p['id']));
                $rows = $ids ? Db::all("SELECT id, title, price, currency, city FROM listings WHERE status = 'active' AND id IN (" . Db::in($ids) . ') ORDER BY bumped_at DESC, id DESC LIMIT 40', $ids) : [];
                $desc = implode(' ', array_filter([$sub, self::t($lang, 'seo.catalog_desc', ['name' => $name, 'n' => count($rows)])]));
                $body = '<nav class="crumbs"><a href="' . self::withLang('/', $lang) . '">HEMU.UZ</a> / ' . self::esc($name) . "</nav>\n        <h1>" . self::esc($name) . '</h1><p>' . self::esc($desc) . '</p>' . self::listRows($rows, $lang);
                $ld = ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, [[$name, $path]]), ['@type' => 'CollectionPage', 'name' => $name, 'description' => $desc, 'url' => $site . $path] + self::itemList(array_column($rows, 'title'))]];
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => $name . ($p['max_discount'] ? " — −{$p['max_discount']}%" : '') . ' | HEMU.UZ', 'description' => $desc, 'url' => $path, 'body' => $body, 'ld' => $ld];
            }
        }
        if (preg_match('#^/u/([a-z0-9-]+)$#', $path, $m)) {
            $s = Db::get("SELECT * FROM specialists WHERE slug = ? AND status = 'active'", $m[1]);
            if ($s) {
                $u = Db::get('SELECT name FROM users WHERE id = ?', $s['user_id']) ?? [];
                if (empty($s['slug'])) People::ensureSlug($s);
                $kind = self::t($lang, $s['kind'] === 'driver' ? 'seo.sec_driver' : 'seo.sec_mechanic');
                $place = array_values(array_filter([$s['city'], Geo::regionName($s['country'], $s['region'], $lang)]))[0] ?? '';
                $title = (!empty($u['name']) ? "{$u['name']} — " : '') . $s['headline'] . ($place ? ", $place" : '');
                $desc = "$kind. " . mb_substr(preg_replace('/\s+/u', ' ', (string) $s['about']), 0, 200);
                $r = Db::get('SELECT AVG(rating) AS a, COUNT(*) AS n FROM reviews WHERE seller_id = ?', $s['user_id']);
                $url = "/u/{$s['slug']}";
                $person = ['@type' => 'LocalBusiness', 'name' => $title, 'description' => mb_substr((string) $s['about'], 0, 500), 'url' => $site . $url, 'image' => "$site$url/vizitka.png"];
                if ($place) $person['areaServed'] = $place;
                if ($r['n']) $person['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => Util::num(Money::jsRound($r['a'] * 10) / 10), 'reviewCount' => (int) $r['n']];
                $body = '<h1>' . self::esc($title) . '</h1><p>' . self::esc($kind) . ($place ? ' · ' . self::esc($place) : '') . '</p>' . ($s['about'] ? '<p>' . self::esc($s['about']) . '</p>' : '');
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => "$title | HEMU.UZ", 'description' => $desc, 'image' => "$site$url/vizitka.png", 'url' => $url, 'type' => 'profile', 'body' => $body,
                    'ld' => ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, [[$kind, $s['kind'] === 'driver' ? '/driver' : '/mechanic'], [$title, $url]]), $person]]];
            }
        }
        if ($path === '/models' || str_starts_with($path, '/model/')) {
            $cur = self::LANG_CUR[$lang] ?? 'USD';
            $parts = array_values(array_filter(explode('/', $path)));
            if (($parts[0] ?? '') === 'models') {
                $name = self::t($lang, 'seo.models_title');
                $li = implode('', array_map(fn ($b) => '<li><a href="' . self::esc(self::withLang("/model/{$b['slug']}", $lang)) . '">' . self::esc($b['name']) . "</a> ({$b['count']})" . ($b['models'] ? ': ' . implode(', ', array_map(fn ($m2) => '<a href="' . self::esc(self::withLang("/model/{$b['slug']}/{$m2['slug']}", $lang)) . '">' . self::esc($m2['name']) . '</a>', array_slice($b['models'], 0, 8))) : '') . '</li>', array_slice(Models::index()['brands'], 0, 200)));
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => "$name | HEMU.UZ", 'description' => self::t($lang, 'seo.models_desc'), 'url' => '/models', 'body' => '<h1>' . self::esc($name) . '</h1><p>' . self::esc(self::t($lang, 'seo.models_desc')) . "</p><ul>$li</ul>",
                    'ld' => ['@context' => 'https://schema.org', '@graph' => [self::crumbs($lang, [[$name, '/models']])]]];
            }
            $f = Models::find($parts[1] ?? '', $parts[2] ?? null);
            $brand = $f['brand'] ?? null;
            $model = $f['model'] ?? null;
            if ($brand && (empty($parts[2]) || $model)) {
                $ids = Models::equipmentRows($brand, $model);
                $st = Models::stats($ids, $cur, $lang);
                $sl = array_slice($ids, 0, 40);
                $rows = $sl ? Db::all('SELECT id, title, price, currency, city FROM listings WHERE id IN (' . Db::in($sl) . ')', $sl) : [];
                $pids = Models::partRows($brand, $model, 20);
                $prow = $pids ? Db::all('SELECT id, title, price, currency, city FROM listings WHERE id IN (' . Db::in($pids) . ')', $pids) : [];
                $full = $model ? "{$brand['name']} {$model['name']}" : $brand['name'];
                $price = !empty($st['price_min']) && !empty($st['price_max']) ? self::t($lang, 'seo.model_price', ['min' => $st['price_min'], 'max' => $st['price_max']]) : '';
                $title = $model ? self::t($lang, 'seo.model_title', ['name' => $full]) : self::t($lang, 'seo.brand_title', ['brand' => $brand['name']]);
                $desc = $model ? self::t($lang, 'seo.model_desc', ['name' => $full, 'n' => count($ids), 'price' => $price]) : self::t($lang, 'seo.brand_desc', ['brand' => $brand['name'], 'n' => $brand['count'], 'm' => count($brand['models'])]);
                $url = $model ? "/model/{$brand['slug']}/{$model['slug']}" : "/model/{$brand['slug']}";
                $crumbs = array_merge([[self::t($lang, 'seo.models_title'), '/models'], [$brand['name'], "/model/{$brand['slug']}"]], $model ? [[$full, $url]] : []);
                $body = '<h1>' . self::esc($title) . '</h1><p>' . self::esc($desc) . '</p>' . self::listRows($rows, $lang) . "\n        "
                    . (!$model && $brand['models'] ? '<ul>' . implode('', array_map(fn ($m2) => '<li><a href="' . self::esc(self::withLang("/model/{$brand['slug']}/{$m2['slug']}", $lang)) . '">' . self::esc("{$brand['name']} {$m2['name']}") . "</a> ({$m2['count']})</li>", $brand['models'])) . '</ul>' : '')
                    . "\n        " . ($prow ? self::listRows($prow, $lang) : '');
                $graph = [self::crumbs($lang, $crumbs), ['@type' => 'CollectionPage', 'name' => $title, 'description' => $desc, 'url' => $site . $url] + self::itemList(array_column($rows, 'title'))];
                if ($model && !empty($st['price_min'])) {
                    $mm = Db::get('SELECT MIN(price_usd) AS lo, MAX(price_usd) AS hi FROM listings WHERE id IN (' . Db::in($ids) . ") AND price_usd > 0 AND deal_type != 'rent'", $ids);
                    $graph[] = ['@type' => 'Product', 'name' => $full, 'brand' => ['@type' => 'Brand', 'name' => $brand['name']], 'model' => $model['name'],
                        'offers' => ['@type' => 'AggregateOffer', 'offerCount' => $st['sale'], 'priceCurrency' => $cur, 'lowPrice' => (int) Money::jsRound(Money::fromUsd((float) $mm['lo'], $cur) ?: 0), 'highPrice' => (int) Money::jsRound(Money::fromUsd((float) $mm['hi'], $cur) ?: 0)]];
                }
                return ['lang' => $lang, 'qLang' => $qLang, 'title' => "$title | HEMU.UZ", 'description' => $desc, 'url' => $url, 'body' => $body, 'ld' => ['@context' => 'https://schema.org', '@graph' => $graph]];
            }
        }
        if (isset(self::STATIC[$path])) {
            $name = self::t($lang, self::STATIC[$path]);
            return ['lang' => $lang, 'qLang' => $qLang, 'title' => "$name | HEMU.UZ", 'description' => $base['description'], 'url' => $path, 'ld' => ['@context' => 'https://schema.org'] + self::crumbs($lang, [[$name, $path]])];
        }
        return ['lang' => $lang, 'qLang' => $qLang] + $base + ['url' => $path, 'noAlt' => true];
    }

    private static ?string $tpl = null;

    public static function assetVersion(string $rel): string
    {
        $f = self::publicDir() . "/$rel";
        return is_file($f) ? substr(md5_file($f), 0, 10) : (string) Util::ms();
    }

    private static function template(): string
    {
        if (self::$tpl !== null) return self::$tpl;
        $html = (string) @file_get_contents(self::publicDir() . '/index.html');
        return self::$tpl = preg_replace('#/css/app\.css\?v=[\w-]+#', '/css/app.css?v=' . self::assetVersion('css/app.css'), $html, 1);
    }

    public static function renderIndex(string $path, array $q, ?string $acceptLang): string
    {
        $m = self::metaFor($path, $q, $acceptLang);
        $site = self::site();
        $canonical = self::withLang($m['url'], $m['qLang']);
        $alts = [];
        if (empty($m['noAlt'])) {
            foreach (I18n::langs() as $l) $alts[] = '<link rel="alternate" hreflang="' . (self::HREFLANG[$l] ?? $l) . '" href="' . self::esc($site . self::withLang($m['url'], $l)) . '">';
            $alts[] = '<link rel="alternate" hreflang="x-default" href="' . self::esc($site . $m['url']) . '">';
        }
        $loc = fn ($l) => str_replace('-', '_', I18n::byCode($l)['locale'] ?? $l);
        $img = $m['image'] ?? null ?: "$site/img/demo/hero.jpg";
        $tags = array_merge(
            ['<title>' . self::esc($m['title']) . '</title>', '<meta name="description" content="' . self::esc($m['description']) . '">', '<link rel="canonical" href="' . self::esc($site . $canonical) . '">'],
            $alts,
            [
                '<meta property="og:site_name" content="HEMU.UZ">', '<meta property="og:type" content="' . ($m['type'] ?? 'website') . '">',
                '<meta property="og:title" content="' . self::esc($m['title']) . '">', '<meta property="og:description" content="' . self::esc($m['description']) . '">',
                '<meta property="og:url" content="' . self::esc($site . $canonical) . '">', '<meta property="og:image" content="' . self::esc($img) . '">',
                '<meta property="og:image:alt" content="' . self::esc($m['title']) . '">', '<meta property="og:locale" content="' . self::esc(str_replace('-', '_', I18n::byCode($m['lang'])['locale'] ?? 'ru-RU')) . '">',
            ],
            empty($m['noAlt']) ? array_map(fn ($l) => '<meta property="og:locale:alternate" content="' . self::esc($loc($l)) . '">', array_values(array_filter(I18n::langs(), fn ($l) => $l !== $m['lang']))) : [],
            [
                '<meta name="twitter:card" content="summary_large_image">', '<meta name="twitter:title" content="' . self::esc($m['title']) . '">',
                '<meta name="twitter:description" content="' . self::esc($m['description']) . '">', '<meta name="twitter:image" content="' . self::esc($img) . '">',
                '<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">',
                Cfg::get('googleVerification') ? '<meta name="google-site-verification" content="' . self::esc(Cfg::get('googleVerification')) . '">' : '',
                Cfg::get('yandexVerification') ? '<meta name="yandex-verification" content="' . self::esc(Cfg::get('yandexVerification')) . '">' : '',
                !empty($m['ld']) ? '<script type="application/ld+json">' . str_replace('<', '\u003c', json_encode(Util::jsonify($m['ld']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</script>' : '',
            ],
        );
        $l = $m['lang'];
        $html = preg_replace('#<title>[\s\S]*?</title>#', '', self::template(), 1);
        $html = preg_replace('#<meta name="description"[^>]*>#', '', $html, 1);
        $html = preg_replace('#<html lang="[^"]*"#', '<html lang="' . (self::HREFLANG[$l] ?? $l) . '"' . (in_array($l, ['prs', 'ps'], true) ? ' dir="rtl"' : ''), $html, 1);
        $html = str_replace('</head>', '  ' . implode("\n  ", $tags) . "\n</head>", $html);
        if (!empty($m['body'])) $html = preg_replace_callback('#<div id="app">[\s\S]*?</div></div>#', fn () => '<div id="app"><main class="page seo-ssr"><div class="container">' . $m['body'] . '</div></main></div>', $html, 1);
        return $html;
    }

    public static function robots(): string
    {
        $closed = ['/api/', '/my/', '/messages', '/dashboard', '/profile', '/admin', '/payments/', '/payments', '/create', '/request/new', '/requests', '/register', '/forgot', '/business', '/favorites', '/notifications', '/compare', '/filters', '/analytics'];
        $clean = ['sort', 'page', 'view', 'tab', 'per_page', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'yclid', 'fbclid'];
        $d = array_map(fn ($p) => "Disallow: $p", $closed);
        return implode("\n", array_merge(['User-agent: *', 'Allow: /'], $d, ['', 'User-agent: Yandex', 'Allow: /'], $d, ['Clean-param: ' . implode('&', $clean), '', 'Sitemap: ' . self::site() . '/sitemap.xml', '']));
    }

    public static function sitemapUrls(): array
    {
        $u = [['/', 'daily', '1.0'], ['/categories', 'weekly', '0.8'], ['/feed', 'hourly', '0.8'], ['/prices', 'daily', '0.7']];
        foreach (array_keys(self::SECTIONS) as $p) if ($p !== '/feed') $u[] = [$p, 'daily', '0.9'];
        foreach (array_keys(self::STATIC) as $p) $u[] = [$p, 'monthly', '0.3'];
        foreach (Db::all('SELECT slug FROM promos WHERE active = 1') as $p) $u[] = ["/aksiya/{$p['slug']}", 'weekly', '0.6'];
        foreach (Db::all('SELECT id FROM companies ORDER BY id LIMIT 5000') as $c) $u[] = ["/company/{$c['id']}", 'weekly', '0.6'];
        $u[] = ['/models', 'weekly', '0.7'];
        foreach (Models::index()['brands'] as $b) { $u[] = ["/model/{$b['slug']}", 'weekly', '0.6']; foreach ($b['models'] as $m) $u[] = ["/model/{$b['slug']}/{$m['slug']}", 'weekly', '0.6']; }
        foreach (Db::all("SELECT id, slug, updated_at FROM specialists WHERE status = 'active' ORDER BY id LIMIT 5000") as $s) $u[] = [$s['slug'] ? "/u/{$s['slug']}" : "/specialist/{$s['id']}", 'weekly', '0.5', $s['updated_at']];
        foreach (Categories::load()['roots'] as $c) {
            $u[] = ["/catalog?category={$c['slug']}", 'daily', '0.7'];
            $u[] = ["/prices?category={$c['slug']}", 'daily', '0.6'];
            foreach ($c['children'] as $s) { $u[] = ["/catalog?category={$s['slug']}", 'daily', '0.5']; $u[] = ["/prices?category={$s['slug']}", 'weekly', '0.4']; }
        }
        foreach (Db::all("SELECT id, updated_at FROM listings WHERE status = 'active' ORDER BY id DESC LIMIT 45000") as $l) $u[] = ["/listing/{$l['id']}", 'weekly', '0.6', $l['updated_at']];
        return $u;
    }

    public static function sitemapIndex(): string
    {
        $files = implode('', array_map(fn ($l) => '<sitemap><loc>' . self::esc(self::site() . '/sitemap-' . ($l ?: 'main') . '.xml') . '</loc></sitemap>', array_merge([''], I18n::langs())));
        return '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $files . '</sitemapindex>';
    }

    public static function sitemap(string $lang = ''): ?string
    {
        if ($lang && !in_array($lang, I18n::langs(), true)) return null;
        $body = '';
        foreach (self::sitemapUrls() as $x) $body .= '<url><loc>' . self::esc(self::site() . self::withLang($x[0], $lang)) . '</loc>' . (!empty($x[3]) ? '<lastmod>' . substr($x[3], 0, 10) . '</lastmod>' : '') . "<changefreq>{$x[1]}</changefreq><priority>{$x[2]}</priority></url>";
        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $body . '</urlset>';
    }

    // public/js/app.js dagi marshrutlar (frontend bilan bitta manba)
    public static function spaRoutes(): array
    {
        $src = (string) @file_get_contents(self::publicDir() . '/js/app.js');
        preg_match_all('#\[/(\^[^,]+\$)/,#', $src, $m);
        return array_map(fn ($r) => '#' . str_replace(['\/', '#'], ['/', '\#'], $r) . '#', $m[1]);
    }
}
