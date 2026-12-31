<?php
declare(strict_types=1);
// Yuklash: .env, autoload, umumiy yordamchilar.
date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', '0');
spl_autoload_register(function (string $c): void {
    if (preg_match('/^[A-Za-z]+$/', $c) && is_file($f = __DIR__ . "/$c.php")) require $f;
});
(function () {
    $f = getenv('YOGO_ENV') ?: dirname(__DIR__, 2) . '/.env';
    if (!is_file($f)) return;
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        if ($l[0] === '#' || !str_contains($l, '=')) continue;
        [$k, $v] = explode('=', $l, 2);
        if (getenv(trim($k)) === false) putenv(trim($k) . '=' . trim($v));
    }
})();
function env(string $k, string $d = ''): string { $v = getenv($k); return $v === false ? $d : $v; }
function is_dev(): bool { return env('APP_ENV', 'prod') === 'dev'; }
function now(int $shift = 0): string { return gmdate('Y-m-d H:i:s', time() + $shift); }
function token(int $len): string { return substr(bin2hex(random_bytes($len)), 0, $len); }
/** O'qish oson kod: 0/O, 1/I/L yo'q */
function short_code(int $len = 7): string { $a = 'abcdefghjkmnpqrstuvwxyz23456789'; $s = ''; while (strlen($s) < $len) $s .= $a[random_int(0, 30)]; return $s; }
function som(int $n): string { return number_format($n, 0, '', ' ') . " so'm"; }

/** Foydalanuvchiga ko'rsatiladigan xato: kod lang/*.json dagi "err.<kod>" ga tarjima qilinadi */
class Fail extends RuntimeException {
    public function __construct(public string $err, public int $status = 422, public array $vars = []) { parent::__construct($err); }
}
function fail(string $code, int $status = 422, array $vars = []): never { throw new Fail($code, $status, $vars); }
