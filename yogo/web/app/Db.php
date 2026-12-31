<?php
declare(strict_types=1);
final class Db {
    private static ?PDO $pdo = null;
    public static function pdo(): PDO {
        return self::$pdo ??= new PDO(env('DB_DSN'), env('DB_USER'), env('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+00:00', sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'",
        ]);
    }
    public static function run(string $sql, array $p = []): PDOStatement { $s = self::pdo()->prepare($sql); $s->execute(array_map(fn($v) => is_bool($v) ? (int)$v : $v, $p)); return $s; }
    public static function all(string $sql, array $p = []): array { return self::run($sql, $p)->fetchAll(); }
    public static function one(string $sql, array $p = []): ?array { return self::run($sql, $p)->fetch() ?: null; }
    public static function val(string $sql, array $p = []): mixed { $v = self::run($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
    /** Ustun nomlari faqat koddan keladi, hech qachon foydalanuvchi kiritmasidan emas */
    public static function insert(string $t, array $row): int {
        $c = array_keys($row);
        self::run("INSERT INTO $t (`" . implode('`,`', $c) . '`) VALUES (' . rtrim(str_repeat('?,', count($c)), ',') . ')', array_values($row));
        return (int)self::pdo()->lastInsertId();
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
                if ($e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1213, 1205], true) && $i < 3) { usleep(40000 * $i); continue; }
                throw $e;
            }
        }
    }
}
