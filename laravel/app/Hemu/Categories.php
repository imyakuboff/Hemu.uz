<?php

namespace App\Hemu;

// src/lib/categories.js
class Categories
{
    private static ?array $cache = null;

    private static function catalogSlugs(): array
    {
        $s = [];
        foreach (Data::get('catalog') as $r) { $s[$r['slug']] = true; foreach ($r['children'] as $c) $s[$c['slug']] = true; }
        return $s;
    }

    // Katalogni bazaga yozish (deploy paytida: php artisan hemu:sync)
    public static function syncCatalog(): void
    {
        Db::tx(function () {
            foreach (Data::get('catalog') as $i => $root) {
                self::upsert($root['slug'], null, $root['kind'], $root['icon'] ?? null, $i, I18n::L($root['names']));
                $pid = (int) Db::val('SELECT id FROM categories WHERE slug = ?', $root['slug']);
                foreach ($root['children'] as $j => $ch) self::upsert($ch['slug'], $pid, $root['kind'], null, $j, I18n::L($ch['names']));
            }
        });
        $keep = self::catalogSlugs();
        $stale = array_filter(Db::all('SELECT id, slug, parent_id FROM categories'), fn ($c) => !isset($keep[$c['slug']]));
        usort($stale, fn ($x, $y) => ($y['parent_id'] ? 1 : 0) - ($x['parent_id'] ? 1 : 0));
        foreach ($stale as $c) {
            $used = Db::get('SELECT 1 FROM listings WHERE category_id = ? OR subcategory_id = ? LIMIT 1', $c['id'], $c['id'])
                ?? Db::get('SELECT 1 FROM requests WHERE category_id = ? OR subcategory_id = ? LIMIT 1', $c['id'], $c['id'])
                ?? Db::get('SELECT 1 FROM categories WHERE parent_id = ? LIMIT 1', $c['id']);
            if ($used) continue;
            try { Db::run('DELETE FROM categories WHERE id = ?', $c['id']); } catch (\Throwable $e) {}
        }
        self::$cache = null;
    }

    private static function upsert(string $slug, ?int $parentId, string $kind, ?string $icon, int $sort, array $names): void
    {
        Db::upsert('categories', ['slug' => $slug, 'parent_id' => $parentId, 'kind' => $kind, 'icon' => $icon, 'sort' => $sort,
            'names' => json_encode($names, JSON_UNESCAPED_UNICODE)], ['slug']);
    }

    public static function load(): array
    {
        if (self::$cache) return self::$cache;
        $in = self::catalogSlugs();
        $byId = [];
        $bySlug = [];
        foreach (Db::all('SELECT * FROM categories ORDER BY sort, id') as $r) {
            if (!isset($in[$r['slug']])) continue;
            $r['names'] = json_decode($r['names'], true);
            $r['children'] = [];
            $r['searchText'] = I18n::normalizeSearch(implode(' ', array_values($r['names'])));
            $byId[(int) $r['id']] = $r;
        }
        $roots = [];
        foreach ($byId as $id => $c) {
            if ($c['parent_id'] && isset($byId[(int) $c['parent_id']])) $byId[(int) $c['parent_id']]['children'][] = $id;
            elseif (!$c['parent_id']) $roots[] = $id;
        }
        // Bolalarni obyektga aylantirish (bir daraja)
        foreach ($byId as $id => $c) $byId[$id]['children'] = array_map(fn ($cid) => $byId[$cid], $c['children']);
        foreach ($byId as $c) $bySlug[$c['slug']] = $c['id'];
        return self::$cache = ['byId' => $byId, 'bySlug' => $bySlug, 'roots' => array_map(fn ($i) => $byId[$i], $roots)];
    }

    public static function byId($id): ?array
    {
        return $id ? (self::load()['byId'][(int) $id] ?? null) : null;
    }

    public static function bySlug($slug): ?array
    {
        if (!$slug) return null;
        $id = self::load()['bySlug'][(string) $slug] ?? null;
        return $id ? self::byId($id) : null;
    }

    public static function find($v): ?array
    {
        if ($v === null || $v === '') return null;
        return preg_match('/^\d+$/', (string) $v) ? self::byId($v) : self::bySlug($v);
    }

    public static function brief(?array $c, string $lang): ?array
    {
        return $c ? ['id' => (int) $c['id'], 'slug' => $c['slug'], 'name' => I18n::pick($c['names'], $lang)] : null;
    }

    public static function invalidate(): void
    {
        self::$cache = null;
    }
}
