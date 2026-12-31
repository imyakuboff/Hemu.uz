<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Http as H;

// src/server.js startJobs() — fon vazifalari. Laravel rejalashtiruvchisi orqali (routes/console.php):
// serverda bitta cron qatori: * * * * * php artisan schedule:run
class Jobs
{
    const ESCROW_AUTO_DAYS = 7;
    const ESCROW_SHIPPED_DAYS = 21;

    // Soatda bir: muddati o'tgan e'lonlar, so'rovlar, shoshilinch chaqiruvlar, eski loglar va sessiyalar
    public static function expire(): array
    {
        $now = Util::now();
        $out = [
            'listings' => Db::run("UPDATE listings SET status = 'archived' WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < ?", $now),
            'requests' => Db::run("UPDATE requests SET status = 'closed' WHERE status = 'open' AND expires_at IS NOT NULL AND expires_at < ?", $now),
            'urgent' => Db::run("UPDATE urgent_calls SET status = 'expired' WHERE status = 'open' AND expires_at < ?", $now),
            'view_log' => Db::run('DELETE FROM listing_view_log WHERE day < ?', Util::today('-2 days')),
            'sessions' => Db::run('DELETE FROM sessions WHERE expires_at < ?', Util::iso()),
            'push_gone' => Outbox::drainGone(),
        ];
        return $out;
    }

    // Soatda bir: reklama muddati, to'lanmagan to'lovlar, 30 kunlik o'chirilganlar, yopilgan ishlar
    public static function cleanup(): void
    {
        $now = Util::now();
        Db::run('UPDATE listings SET promoted_until = NULL WHERE promoted_until < ?', $now);
        Db::run('UPDATE listings SET highlighted_until = NULL WHERE highlighted_until < ?', $now);
        // "To'ladim" bosilgan admin to'lovlari admin tasdiqlaguncha saqlanadi
        foreach (Db::all("SELECT id, provider, meta FROM payments WHERE status = 'pending' AND created_at < ?", Util::now('-2 days')) as $p) {
            if ($p['provider'] === 'admin' && !empty((Http::parseJson($p['meta'], []) ?: [])['claimed_at'])) continue;
            Db::run("UPDATE payments SET status = 'cancelled' WHERE id = ?", $p['id']);
        }
        foreach (Db::all("SELECT id FROM listings WHERE status = 'deleted' AND deleted_at < ?", Util::now('-30 days')) as $l) {
            foreach (Db::all('SELECT path FROM listing_photos WHERE listing_id = ?', $l['id']) as $ph) Upload::remove($ph['path']);
            Db::run('DELETE FROM listings WHERE id = ?', $l['id']);
        }
        Db::run("UPDATE jobs SET status = 'closed' WHERE status = 'open' AND expires_at < ?", $now);
    }

    private static function remindOnce(string $kind, int $refId, $until): bool
    {
        return Db::insertOrIgnore('reminders_sent', ['kind' => $kind, 'ref_id' => $refId, 'until' => (string) $until]) > 0;
    }

    public static function escrowAutoComplete(): int
    {
        $rows = Db::all(
            "SELECT * FROM orders WHERE escrow = 1 AND escrow_status = 'held' AND ((status = 'delivered' AND updated_at < ?) OR (status = 'shipped' AND updated_at < ?))",
            Util::now('-' . self::ESCROW_AUTO_DAYS . ' days'), Util::now('-' . self::ESCROW_SHIPPED_DAYS . ' days'),
        );
        foreach ($rows as $o) {
            Db::tx(function () use ($o) {
                Db::run("UPDATE orders SET status = 'completed', escrow_status = 'released', updated_at = ? WHERE id = ?", Util::now(), $o['id']);
                Db::insert('order_events', ['order_id' => $o['id'], 'status' => 'completed', 'actor_id' => null, 'note' => 'auto']);
            });
            Notify::notify((int) $o['seller_id'], 'escrow', ['number' => $o['number'], 'status_key' => 'es.released', 'order_id' => (int) $o['id']], "/orders/{$o['id']}");
            Notify::notify((int) $o['buyer_id'], 'escrow', ['number' => $o['number'], 'status_key' => 'es.auto_released', 'order_id' => (int) $o['id']], "/orders/{$o['id']}");
        }
        $warn = Db::all(
            "SELECT * FROM orders WHERE escrow = 1 AND escrow_status = 'held' AND status = 'delivered' AND updated_at < ? AND updated_at >= ?",
            Util::now('-' . (self::ESCROW_AUTO_DAYS - 2) . ' days'), Util::now('-' . self::ESCROW_AUTO_DAYS . ' days'),
        );
        foreach ($warn as $o) {
            if (!self::remindOnce('escrow', (int) $o['id'], $o['updated_at'])) continue;
            Notify::notify((int) $o['buyer_id'], 'escrow', ['number' => $o['number'], 'status_key' => 'es.auto_soon', 'order_id' => (int) $o['id']], "/orders/{$o['id']}");
        }
        return count($rows);
    }

    public static function expiryReminders(): int
    {
        $n = 0;
        $now = Util::now();
        foreach ([['+1 days', 'd1'], ['+3 days', 'd3']] as [$win, $tag]) {
            $to = Util::now($win);
            foreach (Db::all("SELECT id, user_id, title, expires_at FROM listings WHERE status = 'active' AND demo = 0 AND expires_at > ? AND expires_at <= ?", $now, $to) as $l) {
                if (!self::remindOnce("listing_$tag", (int) $l['id'], $l['expires_at'])) continue;
                Notify::notify((int) $l['user_id'], 'expiring', ['what_key' => 'exp.listing', 'title' => $l['title'], 'until' => substr($l['expires_at'], 0, 10), 'listing_id' => (int) $l['id']], '/my/listings');
                $n++;
            }
            foreach (Db::all("SELECT id, user_id, title, tier, tier_until FROM listings WHERE status = 'active' AND tier IS NOT NULL AND tier_until > ? AND tier_until <= ?", $now, $to) as $l) {
                if (!self::remindOnce("tier_$tag", (int) $l['id'], $l['tier_until'])) continue;
                Notify::notify((int) $l['user_id'], 'expiring', ['what_key' => 'exp.tier', 'title' => $l['title'], 'until' => substr($l['tier_until'], 0, 10), 'listing_id' => (int) $l['id']], "/listing/{$l['id']}");
                $n++;
            }
            foreach (Db::all('SELECT id, badge_until FROM users WHERE badge_until > ? AND badge_until <= ?', $now, $to) as $u) {
                if (!self::remindOnce("badge_$tag", (int) $u['id'], $u['badge_until'])) continue;
                Notify::notify((int) $u['id'], 'expiring', ['what_key' => 'exp.badge', 'title' => '✔', 'until' => substr($u['badge_until'], 0, 10)], '/verified');
                $n++;
            }
            foreach (Db::all('SELECT id, owner_id, name, store_until FROM companies WHERE store_until > ? AND store_until <= ?', $now, $to) as $c) {
                if (!self::remindOnce("store_$tag", (int) $c['id'], $c['store_until'])) continue;
                Notify::notify((int) $c['owner_id'], 'expiring', ['what_key' => 'exp.store', 'title' => $c['name'], 'until' => substr($c['store_until'], 0, 10)], '/plans');
                $n++;
            }
        }
        Db::run('DELETE FROM reminders_sent WHERE created_at < ?', Util::now('-90 days'));
        return $n;
    }

    // Kunlik zaxira: SQLite — VACUUM INTO, PostgreSQL — pg_dump (gzip, 14 kun saqlanadi; xohlansa adminlarga Telegram'da)
    public static function backup(): ?string
    {
        $dir = Cfg::env('BACKUP_DIR') ?: storage_path('backups');
        @mkdir($dir, 0700, true);
        $stamp = gmdate('Y-m-d-H-i');
        $driver = Db::driver();
        $gz = null;
        if ($driver === 'sqlite') {
            $raw = "$dir/hemu-$stamp.db";
            @unlink($raw);
            Db::run("VACUUM INTO '" . str_replace("'", "''", $raw) . "'");
            $gz = "$raw.gz";
            file_put_contents($gz, gzencode((string) file_get_contents($raw), 9));
            @unlink($raw);
        } elseif ($driver === 'pgsql') {
            $c = config('database.connections.pgsql');
            $gz = "$dir/hemu-$stamp.sql.gz";
            $cmd = sprintf('PGPASSWORD=%s pg_dump -h %s -p %s -U %s %s | gzip -9 > %s', escapeshellarg((string) $c['password']), escapeshellarg((string) $c['host']), escapeshellarg((string) $c['port']), escapeshellarg((string) $c['username']), escapeshellarg((string) $c['database']), escapeshellarg($gz));
            exec($cmd, $o, $code);
            if ($code !== 0) { @unlink($gz); return null; }
        } else return null;
        @chmod($gz, 0600);
        $old = array_slice(array_reverse(glob("$dir/hemu-*.gz") ?: []), 14);
        foreach ($old as $f) @unlink($f);
        self::sendBackup($gz);
        return $gz;
    }

    private static function sendBackup(string $file): void
    {
        $token = Cfg::get('telegramToken');
        if (!$token || !Cfg::get('backupTelegram') || filesize($file) > 45 * 1024 * 1024) return;
        foreach (Db::all("SELECT tl.chat_id FROM telegram_links tl JOIN users u ON u.id = tl.user_id WHERE u.role = 'admin' AND u.blocked = 0") as $c) {
            try {
                H::timeout(120)->attach('document', fopen($file, 'r'), basename($file))->post("https://api.telegram.org/bot$token/sendDocument", ['chat_id' => (string) $c['chat_id'], 'caption' => 'HEMU.UZ zaxira: ' . basename($file) . ' (' . round(filesize($file) / 1024) . ' KB)']);
            } catch (\Throwable $e) { logger()->warning('[backup] ' . $e->getMessage()); }
        }
    }

    // Kunlik: barcha sahifalarni Yandex va Bing'ga (IndexNow)
    public static function indexNowAll(): int
    {
        $site = Cfg::get('siteUrl');
        if (!str_starts_with($site, 'https://') || preg_match('/localhost|127\.0\.0\.1/', $site)) return 0;
        $urls = [];
        foreach (Seo::sitemapUrls() as $u) { $urls[] = $site . $u[0]; $urls[] = $site . Seo::withLang($u[0], 'uz'); $urls[] = $site . Seo::withLang($u[0], 'ru'); }
        $body = ['host' => parse_url($site, PHP_URL_HOST), 'key' => Misc::indexNowKey(), 'keyLocation' => "$site/" . Misc::indexNowKey() . '.txt', 'urlList' => array_slice($urls, 0, 10000)];
        foreach (['https://yandex.com/indexnow', 'https://api.indexnow.org/indexnow'] as $ep) {
            try { H::timeout(15)->post($ep, $body); } catch (\Throwable) {}
        }
        return count($urls);
    }
}
