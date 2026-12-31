<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Http as H;

// src/lib/telegram.js — foydalanuvchiga xabar (bot tokeni bo'lsa)
class Telegram
{
    public static function call(string $method, array $body): ?array
    {
        $token = Cfg::get('telegramToken');
        if (!$token || Cfg::get('isTest')) return null;
        try {
            return H::timeout(10)->post("https://api.telegram.org/bot$token/$method", $body)->json();
        } catch (\Throwable $e) {
            logger()->warning('[telegram] ' . $e->getMessage());
            return null;
        }
    }

    public static function sendToUser(int $userId, string $text, ?string $link = null): bool
    {
        if (!Cfg::get('telegramToken') || Cfg::get('isTest')) return false;
        $l = Db::get('SELECT tl.chat_id, u.lang, u.notify_telegram FROM telegram_links tl JOIN users u ON u.id = tl.user_id WHERE tl.user_id = ?', $userId);
        if (!$l || !$l['notify_telegram']) return false;
        $body = ['chat_id' => $l['chat_id'], 'text' => $text];
        if ($link && str_starts_with(Cfg::get('siteUrl'), 'https://')) {
            $body['reply_markup'] = ['inline_keyboard' => [[['text' => I18n::t($l['lang'], 'tg.open'), 'url' => Cfg::get('siteUrl') . $link]]]];
        }
        self::call('sendMessage', $body);
        return true;
    }
}
