<?php

namespace App\Hemu;

use Illuminate\Support\Facades\DB as LDB;

// src/db.js ga o'xshash yordamchilar: natijalar assotsiativ massiv.
// SQL portativ yozilishi kerak (SQLite va MySQL): datetime('now') o'rniga Util::now() parametr sifatida.
class Db
{
    private static function rows(array $r): array
    {
        return array_map(fn ($x) => (array) $x, $r);
    }

    public static function all(string $sql, ...$p): array
    {
        return self::rows(LDB::select($sql, self::flat($p)));
    }

    public static function get(string $sql, ...$p): ?array
    {
        $r = LDB::selectOne($sql, self::flat($p));
        return $r === null ? null : (array) $r;
    }

    public static function val(string $sql, ...$p)
    {
        $r = self::get($sql, ...$p);
        return $r === null ? null : array_values($r)[0];
    }

    // UPDATE/DELETE/INSERT — o'zgargan qatorlar soni
    public static function run(string $sql, ...$p): int
    {
        return LDB::affectingStatement($sql, self::flat($p));
    }

    public static function insert(string $table, array $row): int
    {
        return (int) LDB::table($table)->insertGetId(self::withDefaults($table, self::clean($row)));
    }

    public static function insertOrIgnore(string $table, array $row): int
    {
        return LDB::table($table)->insertOrIgnore(self::withDefaults($table, self::clean($row)));
    }

    private static ?array $defaults = null;

    // SQLite DEFAULT qiymatlari (datetime('now'), '[]' ...) — MySQL'da ham bir xil natija
    public static function withDefaults(string $table, array $row): array
    {
        self::$defaults ??= require database_path('hemu/defaults.php');
        foreach (self::$defaults[$table] ?? [] as $col => $v) {
            if (array_key_exists($col, $row) && $row[$col] !== null) continue;
            $row[$col] = $v === '@now' ? Util::now() : ($v === '@today' ? Util::today() : $v);
        }
        return $row;
    }

    public static function update(string $table, int|string $id, array $row): int
    {
        if (!$row) return 0;
        return LDB::table($table)->where('id', $id)->update(self::clean($row));
    }

    public static function upsert(string $table, array $row, array $unique, ?array $update = null): void
    {
        $row = self::withDefaults($table, self::clean($row));
        LDB::table($table)->upsert([$row], $unique, $update ?? array_values(array_diff(array_keys($row), $unique)));
    }

    public static function tx(callable $fn)
    {
        return LDB::transaction($fn);
    }

    // IN (?, ?, ?) uchun
    public static function in(array $ids): string
    {
        return $ids ? implode(',', array_fill(0, count($ids), '?')) : 'NULL';
    }

    private static function clean(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_bool($v)) $row[$k] = $v ? 1 : 0;
            elseif (is_array($v) || is_object($v)) $row[$k] = self::json($v);
        }
        return $row;
    }

    private static function flat(array $p): array
    {
        $out = [];
        array_walk_recursive($p, function ($v) use (&$out) { $out[] = is_bool($v) ? ($v ? 1 : 0) : $v; });
        return $out;
    }

    // JSON.stringify bilan bir xil
    public static function json($v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION * 0);
    }

    public static function driver(): string
    {
        return LDB::connection()->getDriverName();
    }

    // Tasodifiy tartib
    public static function rand(): string
    {
        return self::driver() === 'mysql' ? 'RAND()' : 'random()';
    }

    // Matnli sana ustunidan (UTC 'YYYY-MM-DD HH:MM:SS') Unix soniyalar — SQL ifoda
    public static function epoch(string $col): string
    {
        return match (self::driver()) {
            'sqlite' => "((julianday($col) - 2440587.5) * 86400.0)",
            'pgsql' => "EXTRACT(EPOCH FROM CAST($col AS timestamp))",
            default => "UNIX_TIMESTAMP($col)",
        };
    }

    public static function isMysql(): bool
    {
        return LDB::connection()->getDriverName() === 'mysql';
    }
}
