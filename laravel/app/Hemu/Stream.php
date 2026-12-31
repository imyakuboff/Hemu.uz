<?php

namespace App\Hemu;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Real vaqt hodisalari (Node'dagi SSE push o'rniga): stream_events jadvali, /stream uni so'rab turadi
class Stream
{
    private static bool $ready = false;

    public static function ensure(): void
    {
        if (self::$ready) return;
        if (!Schema::hasTable('stream_events')) {
            try {
                Schema::create('stream_events', function (Blueprint $t) {
                    $t->id();
                    $t->bigInteger('user_id');
                    $t->string('event', 40);
                    $t->text('data');
                    $t->bigInteger('at');
                    $t->index(['user_id', 'id'], 'stream_events_user');
                });
            } catch (\Throwable $e) {
                // boshqa so'rov allaqachon yaratgan bo'lishi mumkin
            }
        }
        self::$ready = true;
    }

    public static function push(int $userId, string $event, $data): void
    {
        self::ensure();
        Db::insert('stream_events', ['user_id' => $userId, 'event' => $event, 'data' => Db::json(Util::jsonify($data)), 'at' => Util::ms()]);
        Realtime::publish($userId, $event, $data);
        // Eski hodisalar (10 daqiqadan eski) tozalanadi
        if (random_int(1, 50) === 1) Db::run('DELETE FROM stream_events WHERE at < ?', Util::ms() - 600000);
    }

    public static function since(int $userId, int $afterId): array
    {
        self::ensure();
        return Db::all('SELECT id, event, data FROM stream_events WHERE user_id = ? AND id > ? ORDER BY id LIMIT 100', $userId, $afterId);
    }

    public static function lastId(): int
    {
        self::ensure();
        return (int) (Db::val('SELECT MAX(id) FROM stream_events') ?? 0);
    }
}
