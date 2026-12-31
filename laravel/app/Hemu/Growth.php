<?php

namespace App\Hemu;

// src/lib/growth.js — ulashish orqali TOP
class Growth
{
    const SHARE_STEP = 5;
    const SHARE_HOURS = 24;
    const SHARE_MAX_DAYS = 7;
    const CHANNELS = ['telegram', 'whatsapp', 'facebook', 'vk', 'viber', 'email', 'copy', 'native', 'qr', 'link'];
    const BOT = '/bot|crawler|spider|preview|facebookexternalhit|whatsapp|telegram|slack|discord|vkshare|curl|wget|python|headless/i';

    public static function visitor(): string
    {
        return Ctx::$user ? 'u' . Ctx::$user['id'] : 'a' . substr(sha1(Ctx::ip() . '|' . (Ctx::header('user-agent') ?? '')), 0, 16);
    }

    public static function recordShareVisit(?array $l, $channelRaw): array
    {
        if (!$l || $l['status'] !== 'active') return ['counted' => false];
        if (Ctx::$user && (int) Ctx::$user['id'] === (int) $l['user_id']) return ['counted' => false];
        if (preg_match(self::BOT, Ctx::header('user-agent') ?? '')) return ['counted' => false];
        $ch = in_array((string) $channelRaw, self::CHANNELS, true) ? (string) $channelRaw : 'link';
        if (!Db::insertOrIgnore('listing_share_visits', ['listing_id' => $l['id'], 'visitor' => self::visitor(), 'channel' => $ch])) return ['counted' => false];
        Db::run('UPDATE listings SET share_count = share_count + 1 WHERE id = ?', $l['id']);
        $n = (int) Db::val('SELECT share_count FROM listings WHERE id = ?', $l['id']);
        $earned = 0;
        if ($n % self::SHARE_STEP === 0) {
            $cur = (string) (Db::val('SELECT share_until FROM listings WHERE id = ?', $l['id']) ?? '');
            $base = max($cur, Util::now());
            $next = (new \DateTimeImmutable($base, new \DateTimeZone('UTC')))->modify('+' . self::SHARE_HOURS . ' hours')->format('Y-m-d H:i:s');
            Db::run('UPDATE listings SET share_until = ? WHERE id = ?', min($next, Util::now('+' . self::SHARE_MAX_DAYS . ' days')), $l['id']);
            $earned = self::SHARE_HOURS;
            Notify::notify((int) $l['user_id'], 'share_top', ['title' => $l['title'], 'listing_id' => (int) $l['id'], 'n' => $n, 'hours' => self::SHARE_HOURS], "/listing/{$l['id']}");
        }
        return ['counted' => true, 'share_count' => $n, 'earned_hours' => $earned];
    }

    public static function shareStatus(array $l): array
    {
        $row = Db::get('SELECT share_count, share_until FROM listings WHERE id = ?', $l['id']);
        $n = (int) ($row['share_count'] ?? 0);
        $active = ($row['share_until'] ?? '') > Util::now();
        return [
            'count' => $n, 'step' => self::SHARE_STEP, 'hours' => self::SHARE_HOURS, 'to_next' => self::SHARE_STEP - ($n % self::SHARE_STEP),
            'top_until' => $active ? $row['share_until'] : null,
            'week' => (int) Db::val('SELECT COUNT(*) FROM listing_share_visits WHERE listing_id = ? AND created_at > ?', $l['id'], Util::now('-7 days')),
        ];
    }
}
