<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Cache;

// src/lib/models.js — marka va model katalogi (faol e'lonlardan)
class Models
{
    public static function slug($s): string
    {
        return People::slug($s);
    }

    private static ?array $idx = null;

    // JS localeCompare ga yaqin
    private static function cmp(string $a, string $b): int
    {
        static $coll = null;
        $coll ??= class_exists(\Collator::class) ? new \Collator('en') : false;
        return $coll ? $coll->compare($a, $b) : strcmp($a, $b);
    }

    public static function index(): array
    {
        if (self::$idx) return self::$idx;
        $rows = Db::all("SELECT brand, model, kind FROM listings WHERE status = 'active' AND brand IS NOT NULL AND TRIM(brand) != ''");
        $brands = [];
        foreach ($rows as $r) {
            $bs = self::slug($r['brand']);
            if ($bs === '') continue;
            $b = &$brands[$bs];
            $b ??= ['slug' => $bs, 'names' => [], 'count' => 0, 'models' => []];
            $b['count']++;
            $bn = trim($r['brand']);
            $b['names'][$bn] = ($b['names'][$bn] ?? 0) + 1;
            if ($r['model'] && $r['kind'] === 'equipment') {
                $ms = self::slug($r['model']);
                if ($ms !== '' && strlen($ms) <= 40) {
                    $m = &$b['models'][$ms];
                    $m ??= ['slug' => $ms, 'names' => [], 'count' => 0];
                    $m['count']++;
                    $mn = trim($r['model']);
                    $m['names'][$mn] = ($m['names'][$mn] ?? 0) + 1;
                    unset($m);
                }
            }
            unset($b);
        }
        $top = function (array $names) { $best = null; $n = -1; foreach ($names as $k => $v) if ($v > $n) { $best = (string) $k; $n = $v; } return $best; };
        $list = [];
        foreach ($brands as $b) {
            $models = array_map(fn ($m) => ['slug' => (string) $m['slug'], 'name' => $top($m['names']), 'count' => $m['count']], array_values($b['models']));
            usort($models, fn ($x, $y) => $y['count'] - $x['count'] ?: self::cmp($x['name'], $y['name']));
            $list[] = ['slug' => (string) $b['slug'], 'name' => $top($b['names']), 'count' => $b['count'], 'models' => $models];
        }
        usort($list, fn ($x, $y) => $y['count'] - $x['count'] ?: self::cmp($x['name'], $y['name']));
        $by = [];
        foreach ($list as $b) $by[$b['slug']] = $b;
        return self::$idx = ['brands' => $list, 'bySlug' => $by];
    }

    public static function reset(): void
    {
        self::$idx = null;
    }

    public static function find($brandSlug, $modelSlug = null): array
    {
        $brand = self::index()['bySlug'][strtolower((string) $brandSlug)] ?? null;
        if (!$brand) return [];
        $model = null;
        if ($modelSlug) foreach ($brand['models'] as $m) if ($m['slug'] === strtolower((string) $modelSlug)) { $model = $m; break; }
        return ['brand' => $brand, 'model' => $model];
    }

    public static function equipmentRows(array $brand, ?array $model): array
    {
        $rows = Db::all("SELECT id, brand, model FROM listings WHERE status = 'active' AND kind = 'equipment' AND brand IS NOT NULL");
        return array_values(array_map(fn ($r) => (int) $r['id'], array_filter($rows, fn ($r) => self::slug($r['brand']) === $brand['slug'] && (!$model || self::slug($r['model'] ?? '') === $model['slug']))));
    }

    public static function partRows(array $brand, ?array $model, int $limit = 12): array
    {
        $b = I18n::normalizeSearch($brand['name']);
        $m = $model ? I18n::normalizeSearch($model['name']) : null;
        $p = ["%$b%"];
        $sql = "SELECT id FROM listings WHERE status = 'active' AND kind = 'part' AND search_text LIKE ?";
        if ($m) { $sql .= ' AND search_text LIKE ?'; $p[] = "%$m%"; }
        return array_map(fn ($r) => (int) $r['id'], Db::all("$sql ORDER BY bumped_at DESC LIMIT $limit", $p));
    }

    public static function mechanicRows(array $brand, int $limit = 6): array
    {
        return Db::all("SELECT * FROM specialists WHERE status = 'active' AND kind = 'mechanic' AND (brands LIKE ? OR search_text LIKE ?) ORDER BY updated_at DESC LIMIT $limit",
            "%{$brand['name']}%", '%' . I18n::normalizeSearch($brand['name']) . '%');
    }

    public static function stats(array $ids, string $currency, string $lang): ?array
    {
        if (!$ids) return null;
        $rows = Db::all('SELECT deal_type, price_usd, year, hours, power_hp FROM listings WHERE id IN (' . Db::in($ids) . ')', $ids);
        $sale = array_map(fn ($r) => $r['price_usd'], array_filter($rows, fn ($r) => $r['deal_type'] !== 'rent' && $r['price_usd'] > 0));
        sort($sale);
        $sale = array_values($sale);
        $years = array_values(array_filter(array_column($rows, 'year')));
        $hours = array_values(array_filter(array_column($rows, 'hours')));
        $power = array_values(array_filter(array_column($rows, 'power_hp')));
        $fmt = function ($usd) use ($currency, $lang) { $v = Money::fromUsd($usd, $currency); return $v === null ? null : Money::formatAmount(Money::roundNice($v, $currency), $currency, $lang); };
        $median = $sale ? $sale[intdiv(count($sale), 2)] : null;
        return [
            'total' => count($rows),
            'sale' => count(array_filter($rows, fn ($r) => $r['deal_type'] !== 'rent')),
            'rent' => count(array_filter($rows, fn ($r) => $r['deal_type'] === 'rent')),
            'price_min' => $sale ? $fmt($sale[0]) : null,
            'price_median' => $median ? $fmt($median) : null,
            'price_max' => $sale ? $fmt($sale[count($sale) - 1]) : null,
            'year_min' => $years ? min($years) : null,
            'year_max' => $years ? max($years) : null,
            'hours_avg' => $hours ? Util::num(Money::jsRound(array_sum($hours) / count($hours) / 100) * 100) : null,
            'power_hp' => $power ? Util::num(Money::jsRound(array_sum($power) / count($power))) : null,
        ];
    }
}
