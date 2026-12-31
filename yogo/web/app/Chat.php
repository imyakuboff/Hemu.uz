<?php
declare(strict_types=1);
/** Xonalar: ride:{id}, desk:{haydovchi}, ticket:{id} */
final class Chat {
    public static function check(string $room, array $u): array {
        [$k, $id] = array_pad(explode(':', $room, 2), 2, '0'); $id = (int)$id; $me = (int)$u['id'];
        if ($k === 'ride') { Settings::need('chat'); $r = Db::one('SELECT client_id,driver_id,status,done_at FROM rides WHERE id=?', [$id]); if ($r && (in_array($me, [(int)$r['client_id'], (int)$r['driver_id']], true) || Auth::can($u, 'rides'))) return [(int)$r['client_id'], (int)$r['driver_id'], !in_array($r['status'], ['accepted', 'arrived', 'started', 'scheduled'], true) && !($r['status'] === 'done' && $r['done_at'] > now(-86400))]; }
        if ($k === 'desk') { Settings::need('desk_chat'); if ($me === $id && Db::val('SELECT 1 FROM drivers WHERE user_id=?', [$me]) || Auth::can($u, 'desk')) return [$id, 0, false]; }
        if ($k === 'ticket') { $t = Db::one('SELECT * FROM tickets WHERE id=?', [$id]); if ($t && ((int)$t['user_id'] === $me || Auth::can($u, 'support'))) return [(int)$t['user_id'], 0, $t['status'] === 'closed']; }
        fail('not_found', 404);
    }
    public static function list(string $room, array $u, int $after = 0): array { self::check($room, $u); return Db::all('SELECT m.id,m.user_id,m.text,m.at,u.name,u.role FROM messages m JOIN users u ON u.id=m.user_id WHERE room=? AND m.id>? ORDER BY m.id LIMIT 300', [$room, $after]); }
    public static function post(string $room, int $uid, string $text): array {
        $u = Db::one('SELECT * FROM users WHERE id=?', [$uid]); [$a, $b, $closed] = self::check($room, $u); if ($closed) fail('chat_closed', 409); if (trim($text) === '') fail('need_field', 422, ['field' => 'text']);
        $m = ['room' => $room, 'user_id' => $uid, 'text' => mb_substr(trim($text), 0, 1000)]; $m['id'] = Db::insert('messages', $m); $m['name'] = $u['name'];
        foreach (array_filter([$a, $b]) as $w) if ($w !== $uid) {
            Notify::push("user:$w", 'message', $m);
            Notify::later(function () use ($w, $m) { foreach (Db::all("SELECT * FROM bot_chats WHERE user_id=? AND channel IN ('telegram','whatsapp')", [$w]) as $c) Bot::send($c['channel'], $c['chat_id'], "💬 {$m['name']}: {$m['text']}"); });
        }
        Notify::push('staff', 'message', $m);
        if (str_starts_with($room, 'ticket:')) Db::update('tickets', ['status' => $u['role'] === 'staff' ? 'answered' : 'new'], 'id=?', [(int)substr($room, 7)]);
        return $m;
    }
}
