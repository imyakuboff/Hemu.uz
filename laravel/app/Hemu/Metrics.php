<?php

namespace App\Hemu;

// src/lib/metrics.js — server holati (yengil: so'rovlar hisoblanmaydi, faqat tizim ko'rsatkichlari)
class Metrics
{
    public static function snapshot(): array
    {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : [0, 0, 0];
        $cores = (int) (@shell_exec('nproc') ?: 1) ?: 1;
        $mem = ['total' => 0, 'free' => 0, 'used' => 0, 'pct' => 0];
        if (is_readable('/proc/meminfo')) {
            $m = [];
            foreach (file('/proc/meminfo') as $line) if (preg_match('/^(\w+):\s+(\d+)/', $line, $x)) $m[$x[1]] = (int) $x[2] * 1024;
            $total = $m['MemTotal'] ?? 0;
            $free = $m['MemAvailable'] ?? ($m['MemFree'] ?? 0);
            $mem = ['total' => $total, 'free' => $free, 'used' => $total - $free, 'pct' => $total ? (int) round(($total - $free) / $total * 100) : 0];
        }
        $root = base_path();
        $dt = @disk_total_space($root) ?: 0;
        $df = @disk_free_space($root) ?: 0;
        $up = is_readable('/proc/uptime') ? (int) explode(' ', file_get_contents('/proc/uptime'))[0] : 0;
        return [
            'cpu' => ['now' => min(100, (int) round($load[0] / $cores * 100)), 'load' => $load, 'cores' => $cores],
            'memory' => $mem,
            'disk' => ['total' => $dt, 'free' => $df, 'used' => $dt - $df, 'pct' => $dt ? (int) round(($dt - $df) / $dt * 100) : 0],
            'process' => ['uptime_sec' => $up, 'rss' => memory_get_usage(true)],
            'requests' => ['per_min_5' => null, 'totals' => ['err5' => null]],
        ];
    }
}
