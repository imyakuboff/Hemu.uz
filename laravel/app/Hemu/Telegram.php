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
        if ($method === 'sendMessage' && Outbox::push(['kind' => 'telegram', 'token' => $token, 'method' => $method, 'body' => $body])) return ['ok' => true, 'queued' => true];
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

    // Bot nomi (getMe) — kunda bir marta so'raladi
    public static function username(): ?string
    {
        if (!Cfg::get('telegramToken') || Cfg::get('isTest')) return null;
        return \Illuminate\Support\Facades\Cache::remember('tg:username:' . substr(sha1(Cfg::get('telegramToken')), 0, 8), 86400, fn () => self::call('getMe', [])['result']['username'] ?? null);
    }

    public static function info(int $userId): array
    {
        $l = Db::get('SELECT username, linked_at FROM telegram_links WHERE user_id = ?', $userId);
        $u = Db::get('SELECT notify_telegram FROM users WHERE id = ?', $userId);
        $bot = self::username();
        return ['enabled' => (bool) $bot, 'bot' => $bot, 'linked' => (bool) $l, 'username' => $l['username'] ?? null, 'notify' => (bool) ($u['notify_telegram'] ?? 0)];
    }

    public static function newLinkCode(int $userId): array
    {
        $code = rtrim(strtr(base64_encode(random_bytes(9)), '+/', '-_'), '=');
        Db::run('DELETE FROM telegram_codes WHERE user_id = ? OR expires_at < ?', $userId, Util::ms());
        Db::insert('telegram_codes', ['code' => $code, 'user_id' => $userId, 'expires_at' => Util::ms() + 15 * 60000]);
        $bot = self::username();
        return ['code' => $code, 'url' => $bot ? "https://t.me/$bot?start=$code" : null, 'bot' => $bot];
    }

    public static function handleUpdate(array $u): void
    {
        $msg = $u['message'] ?? null;
        if (!$msg || empty($msg['text'])) return;
        $chatId = (string) $msg['chat']['id'];
        $lang = ['uz' => 'uz', 'ru' => 'ru', 'en' => 'en', 'kk' => 'kk', 'ky' => 'ky', 'tg' => 'tg', 'tk' => 'tk', 'az' => 'az', 'fa' => 'prs', 'ps' => 'ps'][substr((string) ($msg['from']['language_code'] ?? ''), 0, 2)] ?? 'ru';
        $parts = preg_split('/\s+/', trim($msg['text']));
        [$cmd, $arg] = [$parts[0] ?? '', $parts[1] ?? null];
        $send = fn ($text) => self::call('sendMessage', ['chat_id' => $chatId, 'text' => $text]);
        if ($cmd === '/start' && $arg) {
            $row = Db::get('SELECT * FROM telegram_codes WHERE code = ? AND expires_at > ?', $arg, Util::ms());
            if (!$row) { $send(I18n::t($lang, 'tg.bad_code')); return; }
            Db::run('DELETE FROM telegram_codes WHERE code = ?', $arg);
            Db::upsert('telegram_links', ['user_id' => $row['user_id'], 'chat_id' => $chatId, 'username' => $msg['from']['username'] ?? null, 'linked_at' => Util::now()], ['user_id']);
            Db::run('UPDATE users SET notify_telegram = 1 WHERE id = ?', $row['user_id']);
            $user = Db::get('SELECT name, lang FROM users WHERE id = ?', $row['user_id']);
            $send(I18n::t($user['lang'], 'tg.linked', ['name' => $user['name'] ?: '']));
            return;
        }
        if ($cmd === '/stop') {
            $link = Db::get('SELECT user_id FROM telegram_links WHERE chat_id = ?', $chatId);
            if ($link) Db::run('UPDATE users SET notify_telegram = 0 WHERE id = ?', $link['user_id']);
            $send(I18n::t($lang, 'tg.stopped'));
            return;
        }
        $send(I18n::t($lang, 'tg.welcome'));
    }

    // Uzun so'rov (long polling) — `php artisan hemu:telegram` jarayoni (supervisor/systemd)
    public static function poll(int $seconds = 25): int
    {
        $offset = (int) \Illuminate\Support\Facades\Cache::get('tg:offset', 0);
        $token = Cfg::get('telegramToken');
        $res = H::timeout($seconds + 10)->post("https://api.telegram.org/bot$token/getUpdates", ['offset' => $offset, 'timeout' => $seconds, 'allowed_updates' => ['message']])->json();
        $n = 0;
        foreach ($res['result'] ?? [] as $u) {
            $offset = $u['update_id'] + 1;
            \Illuminate\Support\Facades\Cache::forever('tg:offset', $offset);
            try { self::handleUpdate($u); } catch (\Throwable $e) { logger()->warning('[telegram] ' . $e->getMessage()); }
            $n++;
        }
        return $n;
    }
}
