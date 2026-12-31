<?php

namespace App\Hemu;

// src/lib/promos.js — mavsumiy aksiyalar
class Promos
{
    const THEMES = ['green', 'orange', 'blue', 'red', 'purple'];
    const MD_RE = '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';
    const MIN_DISCOUNT = 3;
    const MAX_DISCOUNT = 70;

    // Node `new Date()` mahalliy vaqti (server TZ)
    public static function localNow(): \DateTimeImmutable
    {
        $tz = getenv('TZ') ?: 'UTC';
        try { return new \DateTimeImmutable('now', new \DateTimeZone($tz)); } catch (\Throwable $e) { return new \DateTimeImmutable('now'); }
    }

    private static function md(?\DateTimeImmutable $d = null): string
    {
        return ($d ?? self::localNow())->format('m-d');
    }

    private static function ymd(?\DateTimeImmutable $d = null): string
    {
        return ($d ?? self::localNow())->format('Y-m-d');
    }

    public static function inSeason(array $p, ?\DateTimeImmutable $d = null): bool
    {
        if (!empty($p['starts_on']) || !empty($p['ends_on'])) {
            return (empty($p['starts_on']) || self::ymd($d) >= $p['starts_on']) && (empty($p['ends_on']) || self::ymd($d) <= $p['ends_on']);
        }
        if (empty($p['start_md']) || empty($p['end_md'])) return true;
        $t = self::md($d);
        return $p['start_md'] <= $p['end_md'] ? ($t >= $p['start_md'] && $t <= $p['end_md']) : ($t >= $p['start_md'] || $t <= $p['end_md']);
    }

    public static function isLive(array $p, ?\DateTimeImmutable $d = null): bool
    {
        return (bool) $p['active'] && (($p['status'] ?? null) ?: 'active') === 'active' && self::inSeason($p, $d);
    }

    public static function endsOn(array $p, ?\DateTimeImmutable $d = null): ?string
    {
        if (!empty($p['ends_on'])) return $p['ends_on'];
        if (empty($p['end_md'])) return null;
        $d ??= self::localNow();
        $y = (int) $d->format('Y');
        if ($p['start_md'] > $p['end_md'] && self::md($d) >= $p['start_md']) $y++;
        return "$y-{$p['end_md']}";
    }

    private static function sellerName(array $p): array
    {
        $c = $p['company_id'] ? Db::get('SELECT id, name, verification FROM companies WHERE id = ?', $p['company_id']) : null;
        if ($c) return ['name' => $c['name'], 'company_id' => (int) $c['id'], 'verified' => $c['verification'] === 'verified'];
        $u = Db::get('SELECT name FROM users WHERE id = ?', $p['owner_user_id']);
        return ['name' => $u['name'] ?? '', 'company_id' => null, 'verified' => false];
    }

    public static function pickName($obj, string $lang): string
    {
        $obj = (array) $obj;
        return ($obj[$lang] ?? null) ?: ((in_array($lang, ['prs', 'ps'], true) ? ($obj['en'] ?? null) : ($obj['ru'] ?? null)) ?: (($obj['uz'] ?? null) ?: (($obj['en'] ?? null) ?: '')));
    }

    public static function view(array $p, string $lang, array $extra = []): array
    {
        $names = Http::parseJson($p['names'], []) ?: [];
        $subs = Http::parseJson($p['subtitles'], []) ?: [];
        return array_merge([
            'id' => (int) $p['id'], 'slug' => $p['slug'], 'name' => self::pickName($names, $lang), 'subtitle' => self::pickName($subs, $lang),
            'emoji' => $p['emoji'], 'theme' => $p['theme'], 'categories' => Http::parseJson($p['categories'], []) ?: [],
            'max_discount' => $p['max_discount'], 'start_md' => $p['start_md'], 'end_md' => $p['end_md'], 'ends_on' => self::endsOn($p),
            'starts_on' => ($p['starts_on'] ?? null) ?: null, 'live' => self::isLive($p), 'status' => ($p['status'] ?? null) ?: 'active',
            'seller' => !empty($p['owner_user_id']) ? self::sellerName($p) : null,
        ], $extra);
    }

    private static ?array $cache = null;

    // listing_id => ['pct', 'promo']
    public static function discounts(): array
    {
        if (self::$cache !== null) return self::$cache;
        $live = array_values(array_filter(Db::all("SELECT * FROM promos WHERE active = 1 AND status = 'active'"), fn ($p) => self::inSeason($p)));
        $byId = [];
        foreach ($live as $p) $byId[$p['id']] = $p;
        $map = [];
        if ($live) {
            $ids = array_column($live, 'id');
            foreach (Db::all('SELECT promo_id, listing_id, discount_pct FROM promo_listings WHERE promo_id IN (' . Db::in($ids) . ')', $ids) as $r) {
                $cur = $map[$r['listing_id']] ?? null;
                if (!$cur || $r['discount_pct'] > $cur['pct']) $map[$r['listing_id']] = ['pct' => Util::num($r['discount_pct']), 'promo' => $byId[$r['promo_id']]];
            }
        }
        return self::$cache = $map;
    }

    public static function invalidate(): void
    {
        self::$cache = null;
    }

    public static function fits(array $p, ?string $rootSlug, ?string $subSlug): bool
    {
        $c = Http::parseJson($p['categories'], []) ?: [];
        return !$c || in_array($rootSlug, $c, true) || in_array($subSlug, $c, true);
    }
}
