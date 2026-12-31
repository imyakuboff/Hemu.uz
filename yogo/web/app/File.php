<?php
declare(strict_types=1);
/** Yuklangan rasm qayta kodlanadi (ichidagi begona kod va EXIF joylashuvi yo'qoladi) va ochiq papkadan tashqarida saqlanadi */
final class File {
    public static function save(string $field): string {
        $f = $_FILES[$field] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10485760) fail('bad_file');
        $i = @getimagesize($f['tmp_name']); if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $i[0] * $i[1] > 50000000) fail('bad_file');
        $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name'])); if (!$im) fail('bad_file');
        if (max($i[0], $i[1]) > 1800) $im = imagescale($im, (int)($i[0] * 1800 / max($i[0], $i[1])));
        $n = token(32) . '.jpg'; imagejpeg($im, self::dir() . "/$n", 84); return $n;
    }
    private static function dir(): string { return env('STORAGE_DIR', dirname(__DIR__) . '/storage'); }
    public static function out(string $n): never { $p = self::dir() . '/' . basename($n); if (!is_file($p)) fail('not_found', 404); header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=600'); readfile($p); exit; }
}
