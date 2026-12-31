<?php

// src/routes/chat.js — suhbatlar, xabarlar, bildirishnomalar, real vaqt
use App\Hemu\{ApiError, Auth, Chat, Ctx, Db, Http, I18n, Notify, Stream, Upload, Util};
use Illuminate\Support\Facades\Route;

Route::get('/conversations', function () {
    $me = Auth::requireAuth()['id'];
    $items = array_map([Chat::class, 'convView'], Db::all('SELECT * FROM conversations WHERE buyer_id = ? OR seller_id = ? ORDER BY last_message_at DESC, id DESC LIMIT 200', $me, $me));
    $q = Ctx::query();
    if (!empty($q['q'])) {
        $n = I18n::normalizeSearch($q['q']);
        $items = array_values(array_filter($items, fn ($c) => str_contains(I18n::normalizeSearch(($c['with']['name'] ?? '') . ' ' . ($c['with']['company']['name'] ?? '') . ' ' . ($c['listing']['title'] ?? '') . ' ' . ($c['last_message']['body'] ?? '')), $n)));
    }
    if (($q['unread'] ?? null) === '1') $items = array_values(array_filter($items, fn ($c) => $c['unread'] > 0));
    return ['items' => $items, 'unread_total' => array_sum(array_column($items, 'unread')), 'unread_conversations' => count(array_filter($items, fn ($c) => $c['unread']))];
});

Route::post('/conversations/direct', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('conv', 3600000, 60, (string) $u['id']);
    $v = Http::validate(Ctx::body(), ['user_id' => ['type' => 'int', 'required' => true], 'body' => ['type' => 'string', 'min' => 1, 'max' => 4000, 'required' => true], 'context' => ['type' => 'string', 'max' => 160]]);
    if ($v['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    if (!Db::get('SELECT 1 FROM users WHERE id = ? AND blocked = 0', $v['user_id'])) ApiError::notFound();
    if (Db::get('SELECT 1 FROM specialists WHERE user_id = ? AND demo = 1', $v['user_id'])) ApiError::fail(409, 'err.demo_profile');
    $conv = Db::get("SELECT * FROM conversations WHERE listing_id IS NULL AND buyer_id = ? AND seller_id = ? AND COALESCE(context, '') = ?", $u['id'], $v['user_id'], ($v['context'] ?? null) ?: '');
    if (!$conv) {
        $id = Db::insert('conversations', ['buyer_id' => $u['id'], 'seller_id' => $v['user_id'], 'context' => $v['context'] ?? null]);
        $conv = Db::get('SELECT * FROM conversations WHERE id = ?', $id);
    }
    Chat::postMessage($conv, $u, $v['body'], null);
    return response()->json(Chat::convView(Db::get('SELECT * FROM conversations WHERE id = ?', $conv['id'])), 201);
});

Route::post('/conversations', function () {
    $u = Auth::requireAuth();
    Auth::rateLimit('conv', 3600000, 60, (string) $u['id']);
    $v = Http::validate(Ctx::body(), ['listing_id' => ['type' => 'int', 'required' => true], 'body' => ['type' => 'string', 'min' => 1, 'max' => 4000, 'required' => true]]);
    $l = Db::get('SELECT * FROM listings WHERE id = ?', $v['listing_id']);
    if (!$l || $l['status'] !== 'active') ApiError::notFound();
    if ((int) $l['user_id'] === (int) $u['id']) ApiError::fail(409, 'err.own_listing');
    if (!$l['accept_messages']) ApiError::forbidden();
    $conv = Chat::ensureConversation($l, (int) $u['id']);
    Chat::postMessage($conv, $u, $v['body'], null);
    return response()->json(Chat::convView(Db::get('SELECT * FROM conversations WHERE id = ?', $conv['id'])), 201);
});

Route::get('/conversations/{id}', function ($id) {
    Auth::requireAuth();
    return Chat::convView(Chat::loadConv($id));
})->where('id', '[0-9]+');

Route::get('/conversations/{id}/messages', function ($id) {
    Auth::requireAuth();
    $c = Chat::loadConv($id);
    $q = Ctx::query();
    $limit = min(100, (int) ($q['limit'] ?? 0) ?: 50);
    $before = (int) ($q['before'] ?? 0) ?: PHP_INT_MAX;
    $rows = Db::all('SELECT * FROM messages WHERE conversation_id = ? AND id < ? ORDER BY id DESC LIMIT ?', $c['id'], $before, $limit);
    return ['items' => array_map([Chat::class, 'messageView'], array_reverse($rows)), 'has_more' => count($rows) === $limit];
});

Route::post('/conversations/{id}/messages', function ($id) {
    $u = Auth::requireAuth();
    Auth::rateLimit('msg', 60000, 30, (string) $u['id']);
    $c = Chat::loadConv($id);
    $files = Upload::take('file', 'docs', Upload::DOCS, 1);
    $file = $files[0] ?? null;
    $attachment = $file ? "docs/{$file['filename']}" : null;
    $b = Ctx::body();
    $body = is_string($b['body'] ?? null) ? mb_substr(trim($b['body']), 0, 4000) : '';
    if ($body === '' && !$attachment) ApiError::fail(422, 'err.validation', ['body' => 'required']);
    return response()->json(Chat::postMessage($c, $u, $body !== '' ? $body : null, $attachment, ['file' => $file]), 201);
});

Route::post('/conversations/{id}/read', function ($id) {
    $u = Auth::requireAuth();
    $c = Chat::loadConv($id);
    $n = Db::run('UPDATE messages SET read_at = ? WHERE conversation_id = ? AND sender_id != ? AND read_at IS NULL', Util::now(), $c['id'], $u['id']);
    $other = (int) $c['buyer_id'] === (int) $u['id'] ? (int) $c['seller_id'] : (int) $c['buyer_id'];
    if ($n) Stream::push($other, 'read', ['conversation_id' => (int) $c['id']]);
    return ['marked' => $n];
});

// ---------- Bildirishnomalar ----------
Route::get('/notifications', function () {
    $u = Auth::requireAuth();
    $limit = min(100, (int) (Ctx::query()['limit'] ?? 0) ?: 30);
    $rows = Db::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ?', $u['id'], $limit);
    $unread = (int) Db::val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', $u['id']);
    return ['items' => array_map(fn ($x) => Notify::render($x, Ctx::$lang), $rows), 'unread' => $unread];
});

Route::post('/notifications/read', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $ids = is_array($b['ids'] ?? null) ? array_values(array_filter(array_map('intval', $b['ids']))) : null;
    if ($ids) Db::run('UPDATE notifications SET read_at = ? WHERE user_id = ? AND id IN (' . Db::in($ids) . ')', Util::now(), $u['id'], $ids);
    else Db::run('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', Util::now(), $u['id']);
    return ['ok' => true];
});

Route::get('/badges', function () {
    $me = Auth::requireAuth()['id'];
    return [
        'messages' => (int) Db::val('SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id = m.conversation_id WHERE (c.buyer_id = ? OR c.seller_id = ?) AND m.sender_id != ? AND m.read_at IS NULL', $me, $me, $me),
        'notifications' => (int) Db::val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', $me),
        'favorites' => (int) Db::val('SELECT COUNT(*) FROM favorites WHERE user_id = ?', $me),
        'new_leads' => (int) Db::val("SELECT COUNT(*) FROM leads WHERE seller_id = ? AND status = 'new'", $me),
        'new_orders' => (int) Db::val("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'new'", $me),
    ];
});

// Reverb (WebSocket) kanaliga obuna imzosi: faqat o'z shaxsiy kanaliga
Route::post('/realtime/auth', function () {
    $u = Auth::requireAuth();
    $b = Ctx::body();
    $sig = \App\Hemu\Realtime::authorize((int) $u['id'], (string) ($b['socket_id'] ?? ''), (string) ($b['channel_name'] ?? ''));
    if (!$sig) ApiError::forbidden();
    return ['auth' => $sig];
});

Route::post('/stream/key', function () {
    Auth::requireAuth();
    return ['key' => Auth::streamKey(Ctx::$sessionId)];
});

// Real vaqt (SSE): stream_events jadvalidan yangi voqealar
Route::get('/stream', function () {
    $u = Auth::requireAuth();
    $uid = (int) $u['id'];
    $last = (int) (Ctx::header('last-event-id') ?? 0) ?: Stream::lastId();
    // Qisqa ulanish (~4 s): voqealarni beradi va yopiladi, brauzer 8 soniyadan keyin o'zi qayta ulanadi
    // (Last-Event-ID bilan — hech narsa yo'qolmaydi). PHP ishchisi uzoq band bo'lmaydi; keyin Reverb.
    return response()->stream(function () use ($uid, $last) {
        echo "retry: 8000\n";
        echo "event: hello\ndata: " . json_encode(['user_id' => $uid]) . "\n\n";
        @ob_flush(); flush();
        $end = microtime(true) + 4;
        do {
            foreach (Stream::since($uid, $last) as $e) {
                $last = (int) $e['id'];
                echo "id: $last\nevent: {$e['event']}\ndata: {$e['data']}\n\n";
            }
            @ob_flush(); flush();
            if (microtime(true) >= $end || connection_aborted()) break;
            usleep(500000);
        } while (true);
        echo "id: $last\n\n";
        Db::run('UPDATE users SET last_seen_at = ? WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < ?)', Util::now(), $uid, Util::now('-1 minute'));
    }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
});
