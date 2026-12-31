<?php
declare(strict_types=1);
final class Db {
    private static ?PDO $pdo = null;
    private static bool $pg = false;
    private static array $done = [];
    public static function pdo(): PDO {
        if (self::$pdo) return self::$pdo;
        self::$pg = str_starts_with(env('DB_DSN'), 'pgsql:'); $o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
        if (!self::$pg) $o[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET time_zone='+00:00', sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'";
        // Uzoqdagi baza (Supabase): so'rov bitta borish-kelishda, ulanish so'rovlar orasida saqlanadi
        else $o += [PDO::PGSQL_ATTR_DISABLE_PREPARES => true, PDO::ATTR_PERSISTENT => PHP_SAPI !== 'cli'];
        $p = new PDO(env('DB_DSN'), env('DB_USER'), env('DB_PASS'), $o);
        // Jadvallar alohida "yogo" sxemasida: Supabase ochiq API faqat "public" ni ko'rsatadi
        if (self::$pg) $p->exec("SET TIME ZONE 'UTC'; SET search_path TO yogo");
        return self::$pdo = $p;
    }
    public static function pg(): bool { self::pdo(); return self::$pg; }
    /** REPLACE uchun kalitlar va ko'rsatilmasa boshlang'ich holatga qaytadigan ustunlar */
    private const KEYS = ['settings' => ['k', 'k,v,secret', ''], 'auth_codes' => ['phone', 'phone,code_hash,tries,expires_at', ''], 'bot_chats' => ['channel,chat_id', '', ''], 'tips_hidden' => ['code', 'code,until_at', ''], 'pages' => ['slug,lang', '', 'at'], 'documents' => ['driver_id,kind', '', 'status,reason,reminded']];
    /** Kod MySQL tilida yozilgan; Postgres (Supabase) uchun shu yerda o'giriladi */
    private static function sql(string $q): string {
        if (!self::pg()) return $q;
        if (isset(self::$done[$q])) return self::$done[$q];
        $s = str_replace('`', '"', $q);
        if (preg_match('/^\s*REPLACE INTO (\w+)\s*(?:\(([^)]*)\))?\s*(VALUES.*)$/s', $s, $m)) {
            [$k, $all, $reset] = self::KEYS[$m[1]]; $c = array_map('trim', explode(',', $m[2] ?: $all)); $set = array_map(fn($x) => "$x=EXCLUDED.$x", array_diff($c, explode(',', $k)));
            foreach (array_diff(array_filter(explode(',', $reset)), $c) as $x) $set[] = "$x=DEFAULT";
            $s = "INSERT INTO $m[1] (" . implode(',', $c) . ") $m[3] ON CONFLICT ($k) DO UPDATE SET " . implode(',', $set);
        }
        if (str_contains($s, 'INSERT IGNORE INTO')) $s = str_replace('INSERT IGNORE INTO', 'INSERT INTO', $s) . ' ON CONFLICT DO NOTHING';
        $s = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT (ride_id,driver_id) DO UPDATE SET', $s); // faqat offers
        $s = preg_replace(['/\bTIMESTAMPDIFF\(MINUTE,/', '/INTERVAL (-?\d+) (HOUR|DAY|MINUTE)\b/', '/\bLIKE\b/', '/\bGET_LOCK\(([^,]+),0\)/', '/\bRELEASE_LOCK\(([^)]+)\)/', '/\bHOUR\(/', '/\bFIELD\(/', '/\b(ORDER BY [^()]*?)(\w+(?:\.\w+)?) IS NULL DESC/'],
            ['min_diff(', "INTERVAL '$1 $2'", 'ILIKE', 'pg_try_advisory_lock(hashtext($1))', 'pg_advisory_unlock(hashtext($1))', 'hour_of(', 'field_no(', '$1($2 IS NULL) DESC'], $s);
        return self::$done[$q] = $s;
    }
    public static function isDuplicate(PDOException $e): bool { return self::$pg ? ($e->errorInfo[0] ?? '') === '23505' : ($e->errorInfo[1] ?? 0) === 1062; }
    /** Noto'g'ri, uzun yoki yetishmagan qiymat */
    public static function isBadValue(PDOException $e): bool { return self::$pg ? in_array(substr((string)($e->errorInfo[0] ?? ''), 0, 2), ['22', '23'], true) : in_array($e->errorInfo[1] ?? 0, [1265, 1364, 1366, 1406, 1264, 1048, 1292], true); }
    private static function isBusy(PDOException $e): bool { return self::$pg ? in_array($e->errorInfo[0] ?? '', ['40P01', '40001', '55P03'], true) : in_array($e->errorInfo[1] ?? 0, [1213, 1205], true); }
    public static function run(string $sql, array $p = []): PDOStatement { $s = self::pdo()->prepare(self::sql($sql)); $s->execute(array_map(fn($v) => is_bool($v) ? (int)$v : $v, $p)); return $s; }
    public static function all(string $sql, array $p = []): array { return array_map(self::fix(...), self::run($sql, $p)->fetchAll()); }
    public static function one(string $sql, array $p = []): ?array { $r = self::run($sql, $p)->fetch(); return $r ? self::fix($r) : null; }
    public static function val(string $sql, array $p = []): mixed { $r = self::run($sql, $p)->fetch(PDO::FETCH_NUM); $v = $r ? $r[0] : null; return is_bool($v) ? (int)$v : $v; }
    /** Postgres koordinatani matn, shartni bool qilib qaytaradi; MySQL dagidek son bo'lsin */
    private static function fix(array $r): array { if (self::$pg) foreach ($r as $k => &$v) { if (is_bool($v)) $v = (int)$v; elseif (is_string($v) && preg_match('/(^|_)(lat|lng)$/', (string)$k)) $v = (float)$v; } return $r; }
    /** Ustun nomlari faqat koddan keladi, hech qachon foydalanuvchi kiritmasidan emas */
    public static function insert(string $t, array $row): int {
        $c = array_keys($row);
        $s = self::run("INSERT INTO $t (`" . implode('`,`', $c) . '`) VALUES (' . rtrim(str_repeat('?,', count($c)), ',') . ')' . (self::pg() ? ' RETURNING *' : ''), array_values($row));
        return self::$pg ? (int)($s->fetch()['id'] ?? 0) : (int)self::pdo()->lastInsertId();
    }
    public static function update(string $t, array $set, string $where, array $p = []): int {
        return self::run("UPDATE $t SET " . implode(',', array_map(fn($c) => "`$c`=?", array_keys($set))) . " WHERE $where", [...array_values($set), ...$p])->rowCount();
    }
    /** Tranzaksiya. Ichma-ich chaqirilsa tashqarisiga qo'shiladi. Deadlock bo'lsa 3 martagacha qaytaradi. */
    public static function tx(callable $f): mixed {
        if (self::pdo()->inTransaction()) return $f();
        for ($i = 1;; $i++) {
            self::pdo()->beginTransaction();
            try { $r = $f(); self::pdo()->commit(); Notify::flush(); return $r; }
            catch (Throwable $e) {
                if (self::pdo()->inTransaction()) self::pdo()->rollBack();
                Notify::drop();
                if ($e instanceof PDOException && self::isBusy($e) && $i < 3) { usleep(40000 * $i); continue; }
                throw $e;
            }
        }
    }
}
