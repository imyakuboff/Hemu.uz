<?php

namespace App\Hemu;

use Illuminate\Http\UploadedFile;

// src/lib/upload.js — fayllarni qabul qilish (turi va "sehrli baytlar" tekshiriladi)
class Upload
{
    const IMAGE = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp'];
    const DOCS = self::IMAGE + ['application/pdf' => '.pdf'];
    const MAX = 10 * 1024 * 1024;

    public static function dir(string $sub = ''): string
    {
        $d = rtrim(Cfg::get('uploadDir'), '/') . ($sub ? "/$sub" : '');
        if (!is_dir($d)) @mkdir($d, 0775, true);
        return $d;
    }

    private static function magic(string $ext, string $b): bool
    {
        return match ($ext) {
            '.jpg' => strlen($b) >= 3 && $b[0] === "\xff" && $b[1] === "\xd8" && $b[2] === "\xff",
            '.png' => str_starts_with($b, "\x89PNG\r\n\x1a\n"),
            '.webp' => substr($b, 0, 4) === 'RIFF' && substr($b, 8, 4) === 'WEBP',
            '.pdf' => str_starts_with($b, '%PDF-'),
            default => false,
        };
    }

    // Formadagi fayllar: $field — 'files' (bir nechta) yoki 'file'. Natija: [['filename','path','size','originalname','mimetype']]
    public static function take(string $field, string $sub, array $types, int $maxFiles = 15): array
    {
        $req = Ctx::$req;
        $raw = $req?->file($field);
        if ($raw === null) return [];
        $list = is_array($raw) ? $raw : [$raw];
        if (count($list) > $maxFiles) ApiError::fail(422, 'err.photo_limit', ['code' => 'LIMIT_FILE_COUNT']);
        $saved = [];
        $dir = self::dir($sub);
        foreach ($list as $f) {
            /** @var UploadedFile $f */
            $mime = $f->getClientMimeType();
            if (!$f->isValid() || !isset($types[$mime]) || $f->getSize() > self::MAX) {
                foreach ($saved as $s) @unlink($s['path']);
                ApiError::fail(422, 'err.file_type');
            }
            $ext = $types[$mime];
            $head = (string) @file_get_contents($f->getRealPath(), false, null, 0, 12);
            if (!self::magic($ext, $head)) {
                foreach ($saved as $s) @unlink($s['path']);
                ApiError::fail(422, 'err.file_type');
            }
            $name = bin2hex(random_bytes(12)) . $ext;
            $f->move($dir, $name);
            $saved[] = ['filename' => $name, 'path' => "$dir/$name", 'size' => filesize("$dir/$name"), 'originalname' => $f->getClientOriginalName(), 'mimetype' => $mime];
        }
        return $saved;
    }

    public static function remove(?string $rel): void
    {
        if (!$rel || preg_match('#^https?:#', $rel) || str_starts_with($rel, '/')) return;
        $root = rtrim(Cfg::get('uploadDir'), '/');
        $full = realpath("$root/$rel");
        if (!$full || !str_starts_with($full, realpath($root) ?: $root)) return;
        @unlink($full);
        $t = Images::thumbOf($rel);
        if ($t) @unlink("$root/$t");
    }
}
