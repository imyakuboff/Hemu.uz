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
    /** Ommaviy push: har bir odamga bildirishnoma yoziladi, ochiq ilovalarga darhol boradi. Nechta odamga ketgani qaytadi. $at berilsa — o'sha vaqtda */
    public static function broadcast(int $by, string $to, string $title, string $text, string $at = ''): int {
        if (Db::val('SELECT 1 FROM broadcasts WHERE title=? AND text=? AND audience=? AND status<2 AND at>? LIMIT 1', [$title, $text, $to, now(-120)])) fail('already'); // ikki marta bosilsa
        $t = $at === '' ? 0 : strtotime($at); if ($t === false || ($t && ($t < time() - 60 || $t > time() + 86400 * 60))) fail('bad_time');
        return Db::tx(function () use ($by, $to, $title, $text, $t) {
            $id = Db::insert('broadcasts', ['title' => $title, 'text' => $text, 'audience' => $to, 'user_id' => $by, 'status' => 0, 'send_at' => $t ? gmdate('Y-m-d H:i:s', $t) : null]); Auth::audit($by, 'push', "$to" . ($t ? ' ' . gmdate('Y-m-d H:i', $t) : '') . ": $title");
            return $t > time() ? 0 : self::spread($id);
        });
    }
    private static function spread(int $id): int {
        if (!Db::update('broadcasts', ['status' => 1], 'id=? AND status=0', [$id])) return 0; $b = Db::one('SELECT * FROM broadcasts WHERE id=?', [$id]);
        $roles = $b['audience'] === 'all' ? ['client', 'driver', 'courier'] : [$b['audience']]; $in = implode(',', array_fill(0, count($roles), '?'));
        $n = Db::run("INSERT INTO notices (user_id,title,text) SELECT id,?,? FROM users WHERE role IN ($in) AND blocked=0 AND deleted_at IS NULL", [$b['title'], $b['text'], ...$roles])->rowCount(); Db::update('broadcasts', ['cnt' => $n], 'id=?', [$id]);
        foreach ($roles as $r) self::push("role:$r", 'notice', ['title' => $b['title'], 'text' => $b['text'], 'ride_id' => null]);
        return $n;
    }
    /** Rejali push vaqti keldi */
    public static function due(): int { $n = 0; foreach (Db::all('SELECT id FROM broadcasts WHERE status=0 AND send_at<=? ORDER BY id LIMIT 20', [now()]) as $b) { Db::tx(fn() => self::spread((int)$b['id'])); $n++; } return $n; }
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
