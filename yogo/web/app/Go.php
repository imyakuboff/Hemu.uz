<?php
declare(strict_types=1);
/** Yogo Go: haydovchi maqsad, obuna va ulashish uchun yig'adi, komissiyasiz kunga almashtiradi. Pulga aylanmaydi. */
final class Go {
    /** Kunda bir martadan */
    private const SHARES = ['friends_sms', 'friends_tg', 'drivers_sms', 'drivers_tg'];
    public static function balance(int $driver): int { return Ledger::balance('user', $driver, 'go'); }
    private static function handle(string $k): string { return preg_replace('~^(https?://)?(www\.)?(t\.me|telegram\.me|instagram\.com)/|^@|[/?].*$~i', '', trim(Settings::get($k))) ?? ''; }
    private static function key(int $driver, string $task): string { return "go:$task:$driver" . (in_array($task, self::SHARES, true) ? ':' . gmdate('Ymd', time() + 3600 * (int)Settings::get('tz_offset')) : ''); }
    /** @return array<string,array{sum:int,url:string}> */
    private static function tasks(int $driver): array {
        $o = []; $sub = (int)Settings::num('go_sub'); $sh = (int)Settings::num('go_share');
        if ($sub > 0 && ($n = self::handle('go_tg'))) $o['telegram'] = ['sum' => $sub, 'url' => 'https://t.me/' . rawurlencode($n)];
        if ($sub > 0 && ($n = self::handle('go_ig'))) $o['instagram'] = ['sum' => $sub, 'url' => 'https://www.instagram.com/' . rawurlencode($n)];
        if ($sh > 0) {
            $ref = (string)Db::val('SELECT ref_code FROM users WHERE id=?', [$driver]); $b = Settings::get('brand_name');
            foreach (['friends' => ["$b — taksi va yetkazib berish. Birinchi safaringizni sinab ko'ring:", '/?ref='], 'drivers' => ["$b haydovchilarni taklif qiladi: buyurtma oling, Go yig'ing va komissiyasiz ishlang:", '/drive?ref=']] as $k => [$t, $p]) {
                $u = env('APP_URL') . $p . $ref;
                $o["{$k}_sms"] = ['sum' => $sh, 'url' => 'sms:?body=' . rawurlencode("$t $u")]; $o["{$k}_tg"] = ['sum' => $sh, 'url' => 'https://t.me/share/url?url=' . rawurlencode($u) . '&text=' . rawurlencode($t)];
            }
        }
        return $o;
    }
    public static function view(int $driver): array {
        $o = []; foreach (self::tasks($driver) as $k => $x) $o[] = ['id' => $k, 'daily' => in_array($k, self::SHARES, true), 'done' => (bool)Db::val('SELECT 1 FROM ledger WHERE idem=?', [self::key($driver, $k)])] + $x;
        $s = Db::val('SELECT sub_until FROM drivers WHERE user_id=?', [$driver]);
        return ['balance' => self::balance($driver), 'price' => self::price(), 'free_until' => $s && $s > now() ? $s : null, 'tasks' => $o];
    }
    private static function price(): int { return max(1, (int)Settings::num('go_day_price')); }
    /** Ulashishni va Instagram obunasini tashqaridan tekshirib bo'lmaydi, shuning uchun soni cheklangan; Telegram bot orqali tekshiriladi */
    public static function claim(int $driver, string $task): array {
        Settings::need('goals'); $t = self::tasks($driver)[$task] ?? fail('not_found', 404); $key = self::key($driver, $task);
        if (Db::val('SELECT 1 FROM ledger WHERE idem=?', [$key])) return self::view($driver);
        if ($task === 'telegram' && Settings::get('tg_token')) self::member($driver);
        Ledger::add('user', $driver, $t['sum'], 'go_task', $key, null, 'go', $task); return self::view($driver);
    }
    private static function member(int $driver): void {
        $chat = Db::val("SELECT chat_id FROM bot_chats WHERE channel='telegram' AND user_id=? LIMIT 1", [$driver]) ?? fail('go_bot');
        $r = Http::fetch('https://api.telegram.org/bot' . Settings::get('tg_token') . '/getChatMember', ['chat_id' => '@' . self::handle('go_tg'), 'user_id' => (int)$chat]);
        if (!in_array($r['result']['status'] ?? '', ['member', 'administrator', 'creator'], true)) fail('go_not_member');
    }
    /** Go evaziga 24 soat komissiyasiz; amaldagi obuna bo'lsa ustiga qo'shiladi */
    public static function exchange(int $driver): array {
        Settings::need('goals');
        Db::tx(function () use ($driver) {
            $d = Db::one('SELECT sub_until FROM drivers WHERE user_id=? FOR UPDATE', [$driver]) ?? fail('not_driver'); if (self::balance($driver) < self::price()) fail('no_go');
            Ledger::add('user', $driver, -self::price(), 'go_day', null, null, 'go', '', 0);
            Db::update('drivers', ['sub_until' => gmdate('Y-m-d H:i:s', max(time(), $d['sub_until'] ? strtotime($d['sub_until'] . ' UTC') : 0) + 86400)], 'user_id=?', [$driver]);
        });
        return self::view($driver);
    }
}
