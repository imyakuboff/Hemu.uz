<?php

namespace App\Hemu;

// src/lib/webpush.js — brauzer push (VAPID). To'liq yuborish keyingi bosqichda (minishlink/web-push)
class WebPush
{
    public static function sendToUser(int $userId, array $msg): int
    {
        if (Cfg::get('isTest')) return 0;
        $subs = Db::all('SELECT * FROM push_subscriptions WHERE user_id = ?', $userId);
        if (!$subs) return 0;
        // TODO: VAPID bilan yuborish
        return 0;
    }
}
