<?php

namespace App\Hemu;

// src/lib/company.js
class Company
{
    const ACTIVITIES = ['equipment_sale', 'equipment_rent', 'parts', 'repair'];

    public static function companyFor(int $userId): ?array
    {
        $own = Db::get('SELECT * FROM companies WHERE owner_id = ?', $userId);
        if ($own) return $own + ['member_role' => 'owner'];
        return Db::get('SELECT c.*, m.role AS member_role FROM company_members m JOIN companies c ON c.id = m.company_id WHERE m.user_id = ? ORDER BY m.id LIMIT 1', $userId);
    }

    public static function linkMembership(array $user): void
    {
        Db::run('UPDATE company_members SET user_id = ? WHERE phone = ? AND user_id IS NULL', $user['id'], $user['phone']);
    }

    public static function canManageListing(?array $user, array $l): bool
    {
        if (!$user) return false;
        if ((int) $user['id'] === (int) $l['user_id'] || $user['role'] === 'admin') return true;
        if (!$l['company_id']) return false;
        $c = self::companyFor((int) $user['id']);
        return (bool) ($c && (int) $c['id'] === (int) $l['company_id'] && in_array($c['member_role'], ['owner', 'manager'], true));
    }
}
