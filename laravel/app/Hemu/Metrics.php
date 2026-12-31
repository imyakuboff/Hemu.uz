<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Cache;

// src/lib/metrics.js — server holati: CPU, xotira, disk, so'rovlar soni, javob vaqti, oxirgi xatolar.
// PHP jarayonlari qisqa yashaydi, shuning uchun hisoblagichlar keshda (Redis bo'lsa — juda arzon).
class Metrics
{
    const MINUTES = 60;

    // Har API so'rovidan keyin (javob yuborilgach) chaqiriladi
    public static function record(int $status, float $ms): void
    {
        try {
            $t = intdiv(Util::ms(), 60000) * 60000;
            $b = Cache::get("m:b:$t") ?? ['t' => $t, 'count' => 0, 'err4' => 0, 'err5' => 0, 'ms' => 0];
            $tot = Cache::get('m:tot') ?? ['count' => 0, 'err4' => 0, 'err5' => 0];
            $b['count']++; $b['ms'] += $ms; $tot['count']++;
            if ($status >= 500) { $b['err5']++; $tot['err5']++; } elseif ($status >= 400) { $b['err4']++; $tot['err4']++; }
            Cache::put("m:b:$t", $b, self::MINUTES * 60 + 120);
            Cache::forever('m:tot', $tot);
        } catch (\Throwable) { /* monitoring hech qachon so'rovni buzmaydi */ }
    }

    public static function recordError(string $method, string $path, \Throwable $e): void
    {
        try {
            $list = Cache::get('m:errors') ?? [];
            array_unshift($list, ['time' => Util::iso(), 'method' => $method, 'path' => mb_substr($path, 0, 200), 'message' => mb_substr($e->getMessage(), 0, 500), 'stack' => implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 4))]);
            Cache::forever('m:errors', array_slice($list, 0, 50));
        } catch (\Throwable) {}
    }

    private static function cpuTimes(): ?array
    {
        $l = @file('/proc/stat');
        if (!$l || !preg_match('/^cpu\s+(.+)$/', $l[0], $m)) return null;
        $v = array_map('intval', preg_split('/\s+/', trim($m[1])));
        return ['idle' => ($v[3] ?? 0) + ($v[4] ?? 0), 'total' => array_sum(array_slice($v, 0, 8))];
    }

    // CPU foizi: oldingi o'lchovdan beri (keshda), birinchi marta — yarim soniyalik o'lchov
    private static function cpuNow(int $memPct10): array
    {
        $now = self::cpuTimes();
        $prev = Cache::get('m:cpu:prev');
        if ($now && (!$prev || $now['total'] - $prev['total'] <= 0)) { usleep(200000); $prev = $now; $now = self::cpuTimes(); }
        $sys = 0;
        if ($now && $prev) {
            $dt = $now['total'] - $prev['total'];
            $sys = $dt > 0 ? round((1 - ($now['idle'] - $prev['idle']) / $dt) * 1000) / 10 : 0;
        }
        if ($now) Cache::put('m:cpu:prev', $now, 3600);
        $s = ['t' => Util::ms(), 'sys' => $sys, 'proc' => 0, 'mem' => $memPct10 / 10];
        $series = Cache::get('m:cpu:series') ?? [];
        $series[] = $s;
        Cache::put('m:cpu:series', array_slice($series, -60), 3600);
        return [$s, array_slice($series, -60)];
    }

    private static function fileSize(?string $f): int
    {
        return $f && is_file($f) ? (int) filesize($f) : 0;
    }

    private static function dirSize(string $dir, int $depth = 0): array
    {
        $n = 0; $files = 0;
        foreach (@scandir($dir) ?: [] as $e) {
            if ($e === '.' || $e === '..') continue;
            $p = "$dir/$e";
            if (is_dir($p) && $depth < 3) { $s = self::dirSize($p, $depth + 1); $n += $s['bytes']; $files += $s['files']; }
            elseif (is_file($p)) { $n += (int) filesize($p); $files++; }
        }
        return ['bytes' => $n, 'files' => $files];
    }

    public static function snapshot(): array
    {
        $mem = ['total' => 0, 'free' => 0];
        if (is_readable('/proc/meminfo')) {
            $m = [];
            foreach (file('/proc/meminfo') as $line) if (preg_match('/^(\w+):\s+(\d+)/', $line, $x)) $m[$x[1]] = (int) $x[2] * 1024;
            $mem = ['total' => $m['MemTotal'] ?? 0, 'free' => $m['MemAvailable'] ?? ($m['MemFree'] ?? 0)];
        }
        $cpus = 1; $model = null;
        foreach (@file('/proc/cpuinfo') ?: [] as $line) {
            if (str_starts_with($line, 'processor')) $cpus = max($cpus, (int) trim(explode(':', $line)[1]) + 1);
            if (!$model && str_starts_with($line, 'model name')) $model = trim(explode(':', $line, 2)[1]);
        }
        $load = function_exists('sys_getloadavg') ? (sys_getloadavg() ?: [0, 0, 0]) : [0, 0, 0];
        $up = is_readable('/proc/uptime') ? (int) round((float) explode(' ', file_get_contents('/proc/uptime'))[0]) : 0;
        [$cpuNow, $cpuSeries] = self::cpuNow($mem['total'] ? (int) round(($mem['total'] - $mem['free']) / $mem['total'] * 1000) : 0);

        $now = intdiv(Util::ms(), 60000) * 60000;
        $series = []; $last = [];
        for ($i = 29; $i >= 0; $i--) {
            $t = $now - $i * 60000;
            $b = Cache::get("m:b:$t");
            if ($b && $i < 5) $last[] = $b;
            $series[] = ['t' => $t, 'count' => $b['count'] ?? 0, 'err' => $b['err5'] ?? 0, 'avg_ms' => !empty($b['count']) ? round($b['ms'] / $b['count'] * 10) / 10 : 0];
        }
        $reqs = array_sum(array_column($last, 'count'));
        $ms = array_sum(array_column($last, 'ms'));

        $dbFile = Db::driver() === 'sqlite' ? (string) config('database.connections.sqlite.database') : null;
        $root = $dbFile ? dirname($dbFile) : base_path();
        $dt = @disk_total_space($root);
        $df = @disk_free_space($root);
        return [
            'time' => Util::iso(),
            'host' => ['hostname' => gethostname(), 'platform' => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')', 'cpus' => $cpus, 'cpu_model' => $model, 'loadavg' => $load, 'uptime_sec' => $up],
            'process' => ['pid' => getmypid(), 'node' => 'PHP ' . PHP_VERSION, 'uptime_sec' => $up, 'rss' => memory_get_usage(true), 'heap_used' => memory_get_usage(), 'heap_total' => memory_get_peak_usage(true)],
            'memory' => $mem,
            'cpu' => ['now' => $cpuNow, 'series' => $cpuSeries],
            'disk' => $dt ? ['total' => $dt, 'free' => $df] : null,
            'storage' => ['db' => $dbFile ? self::fileSize($dbFile) : (Db::driver() === 'pgsql' ? (int) Db::val('SELECT pg_database_size(current_database())') : (int) Db::val('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()')), 'wal' => self::fileSize($dbFile ? "$dbFile-wal" : null), 'uploads' => self::dirSize((string) Cfg::get('uploadDir'))],
            'requests' => ['per_min_5' => round($reqs / max(1, count($last)) * 10) / 10, 'avg_ms_5' => $reqs ? round($ms / $reqs * 10) / 10 : 0, 'totals' => Cache::get('m:tot') ?? ['count' => 0, 'err4' => 0, 'err5' => 0], 'series' => $series],
            'errors' => array_slice(Cache::get('m:errors') ?? [], 0, 20),
        ];
    }
}
