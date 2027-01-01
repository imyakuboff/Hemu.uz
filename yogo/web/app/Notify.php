<?php
declare(strict_types=1);
/** Real vaqt (Go), ichki bildirishnoma, bot va SMS. Tranzaksiya ichida navbatga yig'iladi, commit bo'lgach yuboriladi. */
final class Notify {
    private static array $q = [];
    public static function push(string $ch, string $event, array $data = []): void { self::$q[] = fn() => self::rt($ch, $event, $data); self::maybe(); }
    public static function later(callable $f): void { self::$q[] = $f; self::maybe(); }
    private static function maybe(): void { if (!Db::pdo()->inTransaction()) self::flush(); }
    public static function drop(): void { self::$q = []; }
    public static function flush(): void { while ($f = array_shift(self::$q)) { try { $f(); } catch (Throwable $e) { error_log('notify: ' . $e->getMessage()); } } }
    private static function rt(string $ch, string $event, array $data): void {
        if (env('RT_INTERNAL') === '') return;
        Http::fetch(env('RT_INTERNAL') . '/internal/publish', ['channel' => $ch, 'event' => $event, 'data' => $data ?: new stdClass], ['X-Internal: ' . env('INTERNAL_SECRET')], 1);
    }
    public static function user(int $id, string $title, string $text = '', ?int $ride = null): void {
        Db::insert('notices', ['user_id' => $id, 'title' => $title, 'text' => $text, 'ride_id' => $ride]);
        self::push("user:$id", 'notice', ['title' => $title, 'text' => $text, 'ride_id' => $ride]);
        self::later(function () use ($id, $title, $text) {
            foreach (Db::all('SELECT * FROM bot_chats WHERE user_id=?', [$id]) as $c) if ($c['channel'] !== 'sms') Bot::send($c['channel'], $c['chat_id'], trim("$title\n$text"));
        });
    }
    /** Ommaviy push: har bir odamga bildirishnoma yoziladi, ochiq ilovalarga darhol boradi. Nechta odamga ketgani qaytadi */
    public static function broadcast(int $by, string $to, string $title, string $text): int {
        if (Db::val('SELECT 1 FROM broadcasts WHERE title=? AND text=? AND audience=? AND at>? LIMIT 1', [$title, $text, $to, now(-120)])) fail('already'); // ikki marta bosilsa
        $roles = $to === 'all' ? ['client', 'driver', 'courier'] : [$to]; $in = implode(',', array_fill(0, count($roles), '?'));
        return Db::tx(function () use ($by, $to, $title, $text, $roles, $in) {
            $n = Db::run("INSERT INTO notices (user_id,title,text) SELECT id,?,? FROM users WHERE role IN ($in) AND blocked=0 AND deleted_at IS NULL", [$title, $text, ...$roles])->rowCount();
            Db::insert('broadcasts', ['title' => $title, 'text' => $text, 'audience' => $to, 'cnt' => $n, 'user_id' => $by]); Auth::audit($by, 'push', "$to $n: $title");
            foreach ($roles as $r) self::push("role:$r", 'notice', ['title' => $title, 'text' => $text, 'ride_id' => null]);
            return $n;
        });
    }
    /** Resend. Lokalda (kalit "test") xat yuborilmaydi, logga yoziladi */
    public static function mail(string $to, string $subject, string $text): bool {
        if (is_dev() && env('RESEND_API_KEY') === 'test') { error_log("MAIL $to: $subject"); return true; }
        return Http::fetch('https://api.resend.com/emails', ['from' => env('MAIL_FROM', 'Yogo <onboarding@resend.dev>'), 'to' => [$to], 'subject' => $subject, 'text' => $text], ['Authorization: Bearer ' . env('RESEND_API_KEY')], 10) !== null;
    }
    public static function sms(string $phone, string $text): void {
        if (Settings::get('sms_provider') === 'eskiz' && Settings::get('eskiz_token')) {
            Http::fetch('https://notify.eskiz.uz/api/message/sms/send', ['mobile_phone' => ltrim($phone, '+'), 'message' => $text, 'from' => Settings::get('sms_from')], ['Authorization: Bearer ' . Settings::get('eskiz_token')]);
        } elseif (is_dev()) error_log("SMS $phone: $text");
    }
}
