<?php
declare(strict_types=1);
/** Kichik router va so'rov/javob yordamchilari */
final class Http {
    private static array $routes = [];
    private static ?array $body = null;
    public static function on(string $method, string $path, callable $f): void { self::$routes[] = [$method, '#^' . preg_replace('/\{(\w+)\}/', '(?<$1>[\w.-]+)', $path) . '$#', $f]; }
    public static function run(string $method, string $path): bool {
        foreach (self::$routes as [$m, $re, $f]) {
            if ($m !== $method || !preg_match($re, $path, $g)) continue;
            self::json(['ok' => true, 'data' => $f(array_filter($g, 'is_string', ARRAY_FILTER_USE_KEY))]);
            return true;
        }
        return false;
    }
    public static function json(array $d, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    public static function raw(): string { return (string)file_get_contents('php://input'); }
    public static function body(): array {
        if (self::$body !== null) return self::$body;
        if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $j = json_decode(self::raw(), true);
            return self::$body = is_array($j) ? $j : [];
        }
        return self::$body = $_POST;
    }
    public static function str(string $k, int $max = 200, bool $need = false): string {
        $v = self::body()[$k] ?? '';
        $v = is_scalar($v) ? trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string)$v) ?? '') : '';
        if ($need && $v === '') fail('need_field', 422, ['field' => $k]);
        if (mb_strlen($v) > $max) fail('too_long', 422, ['field' => $k]);
        return $v;
    }
    public static function int(string $k, int $min, int $max, ?int $def = null): int {
        $v = self::body()[$k] ?? null;
        if ($v === null || $v === '') { if ($def === null) fail('need_field', 422, ['field' => $k]); return $def; }
        if (!is_numeric($v) || $v < $min || $v > $max) fail('bad_field', 422, ['field' => $k]);
        return (int)$v;
    }
    public static function bool(string $k): bool { return filter_var(self::body()[$k] ?? false, FILTER_VALIDATE_BOOL); }
    public static function arr(string $k): array { $v = self::body()[$k] ?? []; return is_array($v) ? $v : []; }
    public static function enum(string $k, array $ok, ?string $def = null): string { $v = self::body()[$k] ?? $def; if (!in_array($v, $ok, true)) fail('bad_field', 422, ['field' => $k]); return $v; }
    public static function phone(string $raw): string {
        $d = preg_replace('/\D/', '', $raw);
        if (strlen($d) === 9) $d = '998' . $d;
        if (strlen($d) < 10 || strlen($d) > 15) fail('bad_phone');
        return '+' . $d;
    }
    public static function email(string $raw): string { $e = mb_strtolower(trim($raw)); if (strlen($e) > 120 || !filter_var($e, FILTER_VALIDATE_EMAIL)) fail('bad_email'); return $e; }
    public static function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '-'; }
    public static function limit(string $k, int $max, int $sec): void {
        if ((int)Db::val('SELECT COUNT(*) FROM rate_hits WHERE k=? AND at>?', [$k, now(-$sec)]) >= $max) fail('too_many', 429);
        Db::insert('rate_hits', ['k' => $k, 'at' => now()]);
    }
    /** Tashqi HTTP. Xato bo'lsa null — xizmat tashqi servissiz ham ishlashda davom etadi */
    public static function fetch(string $url, ?array $json = null, array $headers = [], int $timeout = 5): ?array {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Yogo/1.0']);
        if ($json !== null) { curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE)); $headers[] = 'Content-Type: application/json'; }
        curl_setopt($c, CURLOPT_HTTPHEADER, $headers);
        $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        if ($r === false || $code >= 400) return null;
        $j = json_decode((string)$r, true);
        return is_array($j) ? $j : ['raw' => $r];
    }
}
