<?php

namespace App\Hemu;

// src/lib/notify.js — bildirishnomalar (baza + Telegram + Web Push)
class Notify
{
    const PREF = [
        'message' => 'notify_messages', 'lead' => 'notify_messages', 'offer' => 'notify_messages',
        'order_new' => 'notify_orders', 'order_status' => 'notify_orders', 'price_changed' => 'notify_prices', 'saved_search' => 'notify_prices',
        'booking_new' => 'notify_orders', 'booking_status' => 'notify_orders', 'escrow' => 'notify_orders', 'payment_paid' => 'notify_orders',
        'inspection_status' => 'notify_orders', 'request_repair' => 'notify_orders', 'job_new' => 'notify_orders', 'expiring' => 'notify_orders',
        'weekly_report' => 'notify_orders',
    ];

    const NEW_LISTING = ['uz' => "🚜 Yangi e'lon", 'ru' => '🚜 Новое объявление', 'en' => '🚜 New listing'];

    public static function pushTitle(string $type): ?array
    {
        return [
            'interest' => self::NEW_LISTING, 'saved_search' => self::NEW_LISTING, 'company_new_listing' => self::NEW_LISTING,
            'request_repair' => ['uz' => '🔧 Yangi buyurtma', 'ru' => '🔧 Новый заказ', 'en' => '🔧 New job'],
            'request_match' => ['uz' => "📋 Yangi so'rov", 'ru' => '📋 Новая заявка', 'en' => '📋 New request'],
            'urgent_call' => ['uz' => '⚡ Shoshilinch', 'ru' => '⚡ Срочно', 'en' => '⚡ Urgent'],
            'weekly_report' => ['uz' => '📊 Haftalik hisobot', 'ru' => '📊 Отчёт за неделю', 'en' => '📊 Weekly report'],
            'message' => ['uz' => '💬 Yangi xabar', 'ru' => '💬 Новое сообщение', 'en' => '💬 New message'],
        ][$type] ?? null;
    }

    public static function pushExtras(int $userId, string $type, array $params): array
    {
        $out = ['tag' => "$type-" . ($params['listing_id'] ?? $params['request_id'] ?? $params['conversation_id'] ?? $params['call_id'] ?? '')];
        if (!empty($params['listing_id'])) {
            $ph = Db::get('SELECT path FROM listing_photos WHERE listing_id = ? ORDER BY sort, id LIMIT 1', $params['listing_id']);
            $url = $ph ? Files::url($ph['path']) : null;
            if ($url) $out['image'] = preg_match('/^https?:/', $url) ? $url : Cfg::get('siteUrl') . $url;
        }
        $out['count'] = (int) Db::val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', $userId);
        return $out;
    }

    public static function notify(int $userId, string $type, array $params = [], ?string $link = null): void
    {
        $u = Db::get('SELECT id, lang, notify_messages, notify_orders, notify_prices, notify_news FROM users WHERE id = ?', $userId);
        if (!$u) return;
        $id = Db::insert('notifications', ['user_id' => $userId, 'type' => $type, 'params' => $params ?: (object) [], 'link' => $link]);
        if (isset(self::PREF[$type]) && !$u[self::PREF[$type]]) return;
        Stream::push($userId, 'notification', ['id' => $id, 'type' => $type, 'params' => $params ?: (object) [], 'link' => $link]);
        $lang = $u['lang'] ?: 'ru';
        $text = self::render(Db::get('SELECT * FROM notifications WHERE id = ?', $id), $lang)['text'];
        Telegram::sendToUser($userId, $text, $link);
        $t = self::pushTitle($type);
        WebPush::sendToUser($userId, self::pushExtras($userId, $type, $params) + [
            'title' => $type === 'broadcast' ? ($params['title'] ?? null) : (($t[$lang] ?? $t['ru'] ?? null) ?: 'HEMU.UZ'),
            'body' => $type === 'broadcast' ? ($params['body'] ?? null) : $text,
            'link' => $link,
        ]);
    }

    public static function render(array $row, string $lang): array
    {
        $params = Http::parseJson($row['params'], []) ?: [];
        if (!empty($params['status_key'])) $params['status'] = I18n::t($lang, $params['status_key']);
        if (array_key_exists('price_amount', $params)) $params['price'] = $params['amount'] = Money::formatAmount($params['price_amount'], $params['price_currency'] ?? null, $lang);
        if (!empty($params['purpose_key'])) $params['purpose'] = I18n::t($lang, $params['purpose_key']);
        if (!empty($params['reason_key'])) $params['reason'] = I18n::t($lang, $params['reason_key']);
        if (!empty($params['what_key'])) $params['what'] = I18n::t($lang, $params['what_key']);
        if (!empty($params['tip_key'])) $params['tip'] = I18n::t($lang, $params['tip_key'], ['n' => $params['tip_n'] ?? null]);
        if (!empty($params['category_slug'])) {
            $c = Categories::bySlug($params['category_slug']);
            if ($c) $params['category'] = I18n::pick($c['names'], $lang);
        }
        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'text' => I18n::t($lang, "n.{$row['type']}", $params),
            'params' => $params ?: (object) [],
            'link' => $row['link'],
            'read' => (bool) $row['read_at'],
            'created_at' => $row['created_at'],
        ];
    }
}
