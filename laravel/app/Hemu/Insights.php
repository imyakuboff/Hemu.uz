<?php

namespace App\Hemu;

// src/lib/insights.js — e'lon tahlili, maslahatlar, haftalik hisobot
class Insights
{
    private static function day(int $n): string
    {
        return Util::today("-$n days");
    }

    public static function weekStats(array $ids): array
    {
        if (!$ids) return ['views' => 0, 'phones' => 0, 'favs' => 0, 'prev_views' => 0, 'prev_phones' => 0];
        $in = Db::in($ids);
        $q = fn ($from, $to) => Db::get("SELECT COALESCE(SUM(views), 0) AS v, COALESCE(SUM(phone_reveals), 0) AS p, COALESCE(SUM(favorites), 0) AS f FROM listing_stats WHERE listing_id IN ($in) AND day > ? AND day <= ?", $ids, self::day($from), self::day($to));
        $a = $q(7, 0);
        $b = $q(14, 7);
        return ['views' => (int) $a['v'], 'phones' => (int) $a['p'], 'favs' => (int) $a['f'], 'prev_views' => (int) $b['v'], 'prev_phones' => (int) $b['p']];
    }

    private static function subIs($v): array
    {
        return $v === null ? ['subcategory_id IS NULL', []] : ['subcategory_id = ?', [$v]];
    }

    public static function similarPrices(array $l): ?array
    {
        $base = "SELECT price_usd FROM listings WHERE status = 'active' AND id != ? AND deal_type = ? AND kind = ? AND price_usd > 0 AND COALESCE(price_unit, 'total') = ?";
        $unit = $l['price_unit'] ?: 'total';
        [$sc, $sp] = self::subIs($l['subcategory_id']);
        $tries = [];
        if ($l['brand'] && $l['model']) $tries[] = ["$base AND $sc AND LOWER(brand) = LOWER(?) AND LOWER(model) = LOWER(?)", [...$sp, $l['brand'], $l['model']], 'model'];
        if ($l['brand']) $tries[] = ["$base AND $sc AND LOWER(brand) = LOWER(?)", [...$sp, $l['brand']], 'brand'];
        $tries[] = ["$base AND $sc", $sp, 'category'];
        foreach ($tries as [$sql, $extra, $level]) {
            $rows = array_map(fn ($r) => (float) $r['price_usd'], Db::all("$sql LIMIT 400", $l['id'], $l['deal_type'], $l['kind'], $unit, $extra));
            sort($rows);
            if (count($rows) >= 3) return ['prices' => $rows, 'level' => $level];
        }
        return null;
    }

    public static function categoryAvgViews(array $l): ?float
    {
        $cond = $l['subcategory_id'] === null ? 'l.subcategory_id IS NULL' : 'l.subcategory_id = ?';
        $r = Db::get("SELECT COUNT(DISTINCT l.id) AS n, COALESCE(SUM(s.views), 0) AS v FROM listings l LEFT JOIN listing_stats s ON s.listing_id = l.id AND s.day > ?
            WHERE l.status = 'active' AND $cond AND l.deal_type = ?", self::day(7), $l['subcategory_id'] === null ? [] : [$l['subcategory_id']], $l['deal_type']);
        return $r['n'] >= 3 ? $r['v'] / $r['n'] : null;
    }

    public static function listingInsight(array $l, string $lang = 'uz', string $currency = 'USD'): array
    {
        $week = self::weekStats([(int) $l['id']]);
        $photos = (int) Db::val('SELECT COUNT(*) FROM listing_photos WHERE listing_id = ?', $l['id']);
        $fmt = function ($usd) use ($currency, $lang) { $v = Money::fromUsd($usd, $currency); return $v === null ? null : Money::formatAmount(Money::roundNice($v, $currency), $currency, $lang); };
        $r = fn ($x) => (int) Money::jsRound($x);
        $market = null;
        $pu = (float) $l['price_usd'];
        if ($pu > 0) {
            $sim = self::similarPrices($l);
            if ($sim) {
                $p = $sim['prices'];
                $median = $p[intdiv(count($p), 2)];
                $cheaper = count(array_filter($p, fn ($x) => $x < $pu));
                $market = ['n' => count($p), 'level' => $sim['level'], 'median' => $fmt($median), 'min' => $fmt($p[0]), 'max' => $fmt($p[count($p) - 1]),
                    'pct' => $r(($pu - $median) / $median * 100), 'cheaper_than_pct' => $r((count($p) - $cheaper) / count($p) * 100)];
            }
        }
        $avg = self::categoryAvgViews($l);
        $ms = fn ($s) => Util::parseMs(str_replace(' ', 'T', $s) . 'Z');
        $age = $l['published_at'] ? (int) floor((Util::ms() - $ms($l['published_at'])) / 86400000) : 0;
        $bumped = $l['bumped_at'] ? (int) floor((Util::ms() - $ms($l['bumped_at'])) / 86400000) : $age;
        $tips = [];
        if ($market && $market['pct'] >= 10) $tips[] = ['key' => 'tip_price_high', 'params' => ['pct' => $market['pct'], 'median' => $market['median']], 'level' => 'warn'];
        if (!(float) $l['price'] && $l['deal_type'] !== 'service') $tips[] = ['key' => 'tip_no_price', 'level' => 'warn'];
        if ($l['kind'] === 'part' ? $photos < 2 : $photos < 3) $tips[] = ['key' => $l['kind'] === 'part' ? 'tip_photos_part' : 'tip_photos', 'params' => ['n' => $photos], 'level' => 'warn'];
        elseif ($photos < 6 && $l['kind'] === 'equipment') $tips[] = ['key' => 'tip_more_photos', 'params' => ['n' => $photos]];
        if ($week['views'] >= 15 && $week['phones'] === 0) $tips[] = ['key' => 'tip_no_calls', 'params' => ['n' => $week['views']]];
        if ($avg !== null && $week['views'] < $avg * 0.5 && $bumped >= 3) $tips[] = ['key' => 'tip_bump', 'params' => ['avg' => $r($avg)]];
        if (mb_strlen(trim((string) $l['description'])) < 80) $tips[] = ['key' => 'tip_desc'];
        if ($l['kind'] === 'equipment' && (!$l['year'] || !$l['brand'])) $tips[] = ['key' => 'tip_specs'];
        if ($market && $market['pct'] <= -15) $tips[] = ['key' => 'tip_price_low', 'params' => ['pct' => -$market['pct']], 'level' => 'good'];
        if (!$tips) $tips[] = ['key' => 'tip_all_good', 'level' => 'good'];
        return [
            'listing_id' => (int) $l['id'], 'week' => $week,
            'trend' => $week['prev_views'] ? $r(($week['views'] - $week['prev_views']) / $week['prev_views'] * 100) : null,
            'avg_views' => $avg === null ? null : $r($avg), 'photos' => $photos, 'age_days' => $age, 'market' => $market, 'tips' => array_slice($tips, 0, 4),
        ];
    }

    public static function sellerSummary(int $uid, string $lang, string $currency): array
    {
        $rows = Db::all("SELECT * FROM listings WHERE user_id = ? AND status = 'active' ORDER BY bumped_at DESC, id DESC LIMIT 60", $uid);
        $week = self::weekStats(array_map(fn ($l) => (int) $l['id'], $rows));
        $items = array_map(fn ($l) => self::listingInsight($l, $lang, $currency) + ['title' => $l['title']], $rows);
        $warn = fn ($x) => count(array_filter($x['tips'], fn ($t) => ($t['level'] ?? null) === 'warn'));
        $att = array_values(array_filter($items, fn ($x) => $warn($x) > 0));
        usort($att, fn ($a, $b) => $warn($b) - $warn($a) ?: $b['week']['views'] - $a['week']['views']);
        $byId = [];
        foreach ($items as $x) $byId[$x['listing_id']] = ['views' => $x['week']['views'], 'phones' => $x['week']['phones'], 'pct' => $x['market']['pct'] ?? null, 'warn' => $warn($x)];
        return [
            'active' => count($rows), 'week' => $week,
            'trend' => $week['prev_views'] ? (int) Money::jsRound(($week['views'] - $week['prev_views']) / $week['prev_views'] * 100) : null,
            'counts' => [
                'pricey' => count(array_filter($items, fn ($x) => $x['market'] && $x['market']['pct'] >= 10)),
                'few_photos' => count(array_filter($items, fn ($x) => (bool) array_filter($x['tips'], fn ($t) => str_starts_with($t['key'], 'tip_photos')))),
                'no_calls' => count(array_filter($items, fn ($x) => $x['week']['views'] >= 15 && $x['week']['phones'] === 0)),
            ],
            'attention' => array_map(fn ($x) => ['listing_id' => $x['listing_id'], 'title' => $x['title'], 'tip' => $x['tips'][0]], array_slice($att, 0, 5)),
            'by_id' => $byId ?: (object) [],
        ];
    }

    public static function isoWeek(\DateTimeImmutable $d): string
    {
        return $d->format('o-\WW');
    }

    public static function weeklyReports(bool $force = false): int
    {
        $tash = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('+5 hours');
        if (!$force && ((int) $tash->format('w') !== 1 || (int) $tash->format('G') < 9)) return 0;
        $week = self::isoWeek($tash);
        $n = 0;
        foreach (Db::all("SELECT DISTINCT user_id FROM listings WHERE status = 'active' AND demo = 0") as $s) {
            $uid = (int) $s['user_id'];
            if (!Db::insertOrIgnore('reminders_sent', ['kind' => 'weekly_report', 'ref_id' => $uid, 'until' => $week])) continue;
            $u = Db::get('SELECT lang, currency FROM users WHERE id = ? AND blocked = 0', $uid);
            if (!$u) continue;
            $sum = self::sellerSummary($uid, $u['lang'] ?: 'uz', $u['currency'] ?: 'UZS');
            if (!$sum['active']) continue;
            $c = $sum['counts'];
            $key = $c['pricey'] ? 'wr_tip_pricey' : ($c['few_photos'] ? 'wr_tip_photos' : ($c['no_calls'] ? 'wr_tip_calls' : 'wr_tip_ok'));
            Notify::notify($uid, 'weekly_report', ['views' => $sum['week']['views'], 'phones' => $sum['week']['phones'], 'favs' => $sum['week']['favs'], 'tip_key' => $key, 'tip_n' => $c['pricey'] ?: ($c['few_photos'] ?: ($c['no_calls'] ?: 0))], '/my/insights');
            $n++;
        }
        return $n;
    }
}
