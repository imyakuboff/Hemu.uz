<?php

namespace App\Hemu;

// src/routes/chat.js yordamchilari — suhbatlar va xabarlar
class Chat
{
    public static function ensureConversation(array $listing, int $buyerId): array
    {
        Db::insertOrIgnore('conversations', ['listing_id' => $listing['id'], 'buyer_id' => $buyerId, 'seller_id' => $listing['user_id']]);
        return Db::get('SELECT * FROM conversations WHERE listing_id = ? AND buyer_id = ? AND seller_id = ?', $listing['id'], $buyerId, $listing['user_id']);
    }

    public static function messageView(array $m): array
    {
        $att = $m['attachment'] ? Cfg::get('publicUrl') . "/api/v1/files/{$m['attachment']}" : null;
        return ['id' => (int) $m['id'], 'conversation_id' => (int) $m['conversation_id'], 'sender_id' => (int) $m['sender_id'], 'body' => $m['body'], 'attachment' => $att,
            'attachment_name' => $m['attachment_name'], 'attachment_size' => $m['attachment_size'], 'read' => (bool) $m['read_at'], 'created_at' => $m['created_at']];
    }

    public static function postMessage(array $conv, array $sender, ?string $body, ?string $attachment, array $o = []): array
    {
        $file = $o['file'] ?? null;
        $id = Db::insert('messages', ['conversation_id' => $conv['id'], 'sender_id' => $sender['id'], 'body' => $body, 'attachment' => $attachment,
            'attachment_name' => $file ? mb_substr((string) $file['originalname'], 0, 120) : null, 'attachment_size' => $file['size'] ?? null]);
        Db::run('UPDATE conversations SET last_message_at = ? WHERE id = ?', Util::now(), $conv['id']);
        $msg = self::messageView(Db::get('SELECT * FROM messages WHERE id = ?', $id));
        $to = (int) $sender['id'] === (int) $conv['buyer_id'] ? (int) $conv['seller_id'] : (int) $conv['buyer_id'];
        Stream::push($to, 'message', $msg);
        Stream::push((int) $sender['id'], 'message', $msg);
        if (empty($o['silent'])) {
            $title = $conv['listing_id'] ? Db::val('SELECT title FROM listings WHERE id = ?', $conv['listing_id']) : ($conv['context'] ?? '');
            Notify::notify($to, 'message', ['name' => ($sender['name'] ?? null) ?: $sender['phone'], 'title' => $title, 'conversation_id' => (int) $conv['id']], "/messages/{$conv['id']}");
        }
        if ((int) $sender['id'] === (int) $conv['buyer_id']) {
            $c = Db::get('SELECT auto_replied FROM conversations WHERE id = ?', $conv['id']);
            $seller = Db::get('SELECT id, name, phone, auto_reply, auto_reply_on FROM users WHERE id = ?', $conv['seller_id']);
            if (!$c['auto_replied'] && $seller['auto_reply_on'] && $seller['auto_reply']) {
                Db::run('UPDATE conversations SET auto_replied = 1 WHERE id = ?', $conv['id']);
                self::postMessage($conv, $seller, $seller['auto_reply'], null);
            }
        }
        return $msg;
    }

    public static function loadConv($id): array
    {
        $c = Db::get('SELECT * FROM conversations WHERE id = ?', (int) $id);
        if (!$c) ApiError::notFound();
        $me = Ctx::uid();
        if ((int) $c['buyer_id'] !== $me && (int) $c['seller_id'] !== $me) ApiError::forbidden();
        return $c;
    }

    public static function partyView(int $userId): array
    {
        $u = Db::get('SELECT id, name, avatar, last_seen_at FROM users WHERE id = ?', $userId);
        $c = Db::get('SELECT id, name, verification FROM companies WHERE owner_id = ?', $userId);
        return [
            'user_id' => $userId, 'name' => $u['name'] ?? null,
            'company' => $c ? ['id' => (int) $c['id'], 'name' => $c['name'], 'verified' => $c['verification'] === 'verified'] : null,
            'avatar' => Files::url($u['avatar'] ?? null), 'last_seen_at' => $u['last_seen_at'] ?? null,
        ];
    }

    public static function convView(array $c): array
    {
        $me = Ctx::uid();
        $other = (int) $c['buyer_id'] === $me ? (int) $c['seller_id'] : (int) $c['buyer_id'];
        $l = $c['listing_id'] ? Db::get('SELECT * FROM listings WHERE id = ?', $c['listing_id']) : null;
        $last = Db::get('SELECT * FROM messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 1', $c['id']);
        $unread = (int) Db::val('SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND sender_id != ? AND read_at IS NULL', $c['id'], $me);
        $cover = $l ? Db::val('SELECT path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id LIMIT 1', $l['id']) : null;
        return [
            'id' => (int) $c['id'],
            'role' => (int) $c['buyer_id'] === $me ? 'buyer' : 'seller',
            'with' => self::partyView($other),
            'listing' => $l ? ['id' => (int) $l['id'], 'title' => $l['title'], 'price' => Money::priceView($l, Ctx::$lang, Ctx::$currency), 'cover' => Files::url($cover), 'status' => $l['status']] : null,
            'context' => ($c['context'] ?? null) ?: null,
            'last_message' => $last ? self::messageView($last) : null,
            'unread' => $unread,
            'last_message_at' => $c['last_message_at'],
        ];
    }
}
