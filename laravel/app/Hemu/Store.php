<?php

namespace App\Hemu;

// src/lib/store.js — diler "Do'kon" tarifi
class Store
{
    const SLUG_RE = '/^[a-z0-9](?:[a-z0-9-]{1,28})[a-z0-9]$/';
    const RESERVED = ['admin', 'api', 'hemu', 'hemuuz', 'support', 'help', 'login', 'store', 'shop', 'stores', 'business', 'company', 'test', 'official', 'moderator',
        'catalog', 'feed', 'filters', 'categories', 'listing', 'listings', 'create', 'request', 'requests', 'orders', 'aksiya', 'work', 'terms', 'privacy', 'contact', 'prices',
        'sellers', 'favorites', 'notifications', 'register', 'forgot', 'transportsale', 'transportrental', 'sparepart', 'transport-repair', 'driver', 'mechanic', 'resume',
        'app', 'application', 'specialist', 'models', 'model', 'zapchast-topish', 'about', 'messages', 'profile', 'dashboard', 'payments', 'plans', 'verified', 'urgent',
        'compare', 'analytics', 'crm', 'uploads', 'sitemap', 'robots', 'health', 'search', 'ads', 'elonlar', 'history', 'tarix', 'xarita', 'servis', 'map', 'vendor', 'img', 'css', 'js'];
    const COLORS = ['#0e3352', '#0b6fcf', '#1f8a4c', '#c0392b', '#e67e22', '#7a4b00', '#6c3fc5', '#111111'];

    public static function isActive(?array $c): bool
    {
        return (bool) ($c && !empty($c['store_until']) && $c['store_until'] > Util::now());
    }

    public static function companyOfListing(array $l): ?array
    {
        return $l['company_id'] ? Db::get('SELECT * FROM companies WHERE id = ?', $l['company_id']) : null;
    }

    public static function apply(int $userId, $months): void
    {
        $c = Db::get('SELECT * FROM companies WHERE owner_id = ?', $userId);
        if (!$c) return;
        $base = max((string) ($c['store_until'] ?? ''), Util::now());
        $d = (new \DateTimeImmutable($base, new \DateTimeZone('UTC')))->modify('+' . ((int) $months ?: 1) . ' months');
        Db::run('UPDATE companies SET store_until = ? WHERE id = ?', $d->format('Y-m-d H:i:s'), $c['id']);
    }

    public static function pinnedIds(array $c): array
    {
        return array_slice(array_values(array_filter(Http::parseJson($c['store_pinned'] ?? null, []) ?: [], 'is_int')), 0, 6);
    }
}
