<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Cache;

// src/lib/staffguard.js — admin/moderator kirishini himoyalash
class StaffGuard
{
    const WINDOW = 3600000;
    const MAX_FAILS = 10;
    const WARN_AT = 5;

    public static function isStaff(?array $u): bool
    {
        return Auth::isStaff($u);
    }

    private static function recent(int $uid): array
    {
        return Db::get('SELECT COUNT(*) AS n, MAX(at) AS last FROM staff_login_failures WHERE user_id = ? AND at > ?', $uid, Util::ms() - self::WINDOW);
    }

    public static function lockedFor(array $user): int
    {
        if (!self::isStaff($user)) return 0;
        $r = self::recent((int) $user['id']);
        if ($r['n'] < self::MAX_FAILS) return 0;
        return max(0, (int) ceil(($r['last'] + self::WINDOW - Util::ms()) / 1000));
    }

    private static function who(array $u): string
    {
        return ($u['username'] ? "«{$u['username']}»" : "#{$u['id']}") . ($u['role'] === 'moderator' ? ' (moderator)' : ' (admin)');
    }

    public static function recordFailure(array $user): void
    {
        if (!self::isStaff($user)) return;
        $ip = Ctx::ip();
        Db::run('INSERT INTO staff_login_failures (user_id, ip, at) VALUES (?, ?, ?)', $user['id'], $ip, Util::ms());
        Db::run('DELETE FROM staff_login_failures WHERE at < ?', Util::ms() - 7 * 86400000);
        $n = (int) self::recent((int) $user['id'])['n'];
        if ($n === self::WARN_AT) self::alert("fail5:{$user['id']}", 'HEMU.UZ: ' . self::who($user) . " hisobiga 1 soatda $n marta noto'g'ri parol kiritildi. IP: $ip");
        if ($n === self::MAX_FAILS) self::alert("lock:{$user['id']}", 'HEMU.UZ: ' . self::who($user) . " hisobi 1 soatga yopildi — $n marta noto'g'ri parol. Oxirgi IP: $ip. Agar bu siz bo'lmasangiz, parolni almashtiring.");
    }

    public static function clearFailures(array $user): void
    {
        if (self::isStaff($user)) Db::run('DELETE FROM staff_login_failures WHERE user_id = ?', $user['id']);
    }

    public static function loginSucceeded(array $user, string $how = 'parol'): void
    {
        if (!self::isStaff($user)) return;
        self::clearFailures($user);
        $ip = Ctx::ip();
        $known = Db::get('SELECT 1 FROM sessions WHERE user_id = ? AND ip = ? AND created_at > ?', $user['id'], $ip, Util::now('-30 days'));
        if (!$known) self::alert("login:{$user['id']}:$ip", 'HEMU.UZ: ' . self::who($user) . " hisobiga yangi IP dan kirildi ($how). IP: $ip. Qurilma: " . mb_substr((string) Ctx::header('user-agent'), 0, 60) . ". Agar bu siz bo'lmasangiz, darhol parolni almashtiring.");
    }

    public static function alert(string $key, string $text): void
    {
        if (!Cache::add("staffguard:$key", 1, 1800)) return;
        $box = Cache::get('staffguard:outbox', []);
        $box[] = ['at' => Util::iso(), 'text' => $text];
        Cache::forever('staffguard:outbox', array_slice($box, -50));
        $admins = Db::all("SELECT u.id, u.phone, tl.chat_id FROM users u LEFT JOIN telegram_links tl ON tl.user_id = u.id WHERE u.role = 'admin' AND u.blocked = 0");
        foreach ($admins as $a) {
            try { Notify::notify((int) $a['id'], 'security', ['text' => $text], '/admin/log'); } catch (\Throwable $e) { logger()->error('[staffguard] ' . $e->getMessage()); }
        }
        if (Cfg::get('isTest')) return;
        foreach ($admins as $a) {
            if ($a['phone'] && !(Cfg::get('telegramToken') && $a['chat_id'])) {
                try { Sms::send($a['phone'], mb_substr($text, 0, 300)); } catch (\Throwable $e) { logger()->error('[staffguard] ' . $e->getMessage()); }
            }
        }
    }

    public static function outbox(): array
    {
        return Cache::get('staffguard:outbox', []);
    }
}
