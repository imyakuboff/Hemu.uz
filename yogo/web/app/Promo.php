<?php
declare(strict_types=1);
final class Promo {
    public static function best(int $user, int $class, int $price, string $code = ''): ?array {
        if (!Settings::on('promos')) return null;
        $best = null;
        foreach (Db::all('SELECT * FROM promos WHERE active=1 AND (auto=1 OR code=?) AND (until_at IS NULL OR until_at>?)', [mb_strtoupper($code), now()]) as $p) {
            $s = self::sum($p, $user, $class, $price); if ($s && (!$best || $s > $best['sum'])) $best = ['id' => $p['id'], 'sum' => $s];
        }
        return $best;
    }
    public static function sum(array $p, int $user, int $class, int $price): int {
        if ($p['class_ids'] && !in_array($class, json_decode($p['class_ids'], true))) return 0;
        $used = "FROM rides WHERE promo_id=? AND status NOT IN ('cancelled','no_car')";
        if ($p['uses_total'] && (int)Db::val("SELECT COUNT(*) $used", [$p['id']]) >= $p['uses_total']) return 0;
        if ($p['uses_user'] && (int)Db::val("SELECT COUNT(*) $used AND client_id=?", [$p['id'], $user]) >= $p['uses_user']) return 0;
        if ($p['first_only'] && Db::val("SELECT 1 FROM rides WHERE client_id=? AND status NOT IN ('cancelled','no_car') LIMIT 1", [$user])) return 0;
        $s = $p['kind'] === 'pct' ? intdiv($price * $p['value'], 100) : $p['value'];
        if ($p['max_sum']) $s = min($s, $p['max_sum']);
        return max(0, min($s, $price));
    }
}
