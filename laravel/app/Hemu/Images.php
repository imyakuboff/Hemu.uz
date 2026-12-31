<?php

namespace App\Hemu;

// src/lib/images.js — rasmlarni WebP ga siqish (vipsthumbnail bo'lsa u, bo'lmasa GD), EXIF olib tashlanadi
class Images
{
    const PRESETS = [
        'listings' => ['max' => 1600, 'thumb' => 480, 'quality' => 80],
        'avatars' => ['max' => 512, 'thumb' => 0, 'quality' => 82],
        'banners' => ['max' => 1920, 'thumb' => 0, 'quality' => 82],
    ];

    public static function thumbOf(?string $rel): ?string
    {
        return $rel && preg_match('/-o\.webp$/', $rel) ? preg_replace('/-o\.webp$/', '-o.t.webp', $rel) : null;
    }

    private static function vips(): ?string
    {
        static $v = false;
        if ($v !== false) return $v;
        $out = @shell_exec('vipsthumbnail --vips-version 2>/dev/null');
        if (!$out || !preg_match('/(\d+)\.(\d+)/', $out, $m)) return $v = null;
        return $v = ((int) $m[1] > 8 || ((int) $m[1] === 8 && (int) $m[2] >= 15)) ? 'keep=none' : 'strip';
    }

    private static function convert(string $src, string $dest, int $max, int $quality): void
    {
        if ($strip = self::vips()) {
            $cmd = 'vipsthumbnail ' . escapeshellarg($src) . ' --size ' . escapeshellarg("{$max}x{$max}>") . ' -o ' . escapeshellarg("{$dest}[Q=$quality,$strip]") . ' 2>&1';
            exec($cmd, $o, $code);
            if ($code !== 0 || !is_file($dest)) throw new \RuntimeException('vipsthumbnail: ' . ($o[0] ?? ''));
            return;
        }
        $info = @getimagesize($src);
        if (!$info || $info[0] * $info[1] > 50e6) throw new \RuntimeException('rasm o\'qilmadi');
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            IMAGETYPE_WEBP => @imagecreatefromwebp($src),
            default => false,
        };
        if (!$img) throw new \RuntimeException('rasm o\'qilmadi');
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (@exif_read_data($src)['Orientation'] ?? 1);
            $img = match ((int) $o) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $k = min(1, $max / max($w, $h));
        if ($k < 1) {
            $nw = max(1, (int) round($w * $k));
            $nh = max(1, (int) round($h * $k));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $img = $dst;
        }
        if (!imageistruecolor($img)) imagepalettetotruecolor($img);
        imagewebp($img, $dest, $quality);
    }

    // Bitta faylni siqish: ['filename', 'path', 'size', 'thumb'] yoki null
    public static function optimizeFile(string $full, string $preset): ?array
    {
        $p = self::PRESETS[$preset] ?? null;
        if (!$p) return null;
        $dir = dirname($full);
        $base = preg_replace('/(-o)?(\.t)?\.[a-z0-9]+$/i', '', basename($full));
        $out = "$dir/$base-o.webp";
        $tmp = "$dir/$base-o.tmp.webp";
        try {
            self::convert($full, $tmp, $p['max'], $p['quality']);
            rename($tmp, $out);
            $thumb = null;
            if ($p['thumb']) {
                $tp = "$dir/$base-o.t.webp";
                self::convert($out, $tp, $p['thumb'], $p['quality'] - 5);
                $thumb = basename($tp);
            }
            if ($out !== $full) @unlink($full);
            return ['filename' => basename($out), 'path' => $out, 'size' => filesize($out), 'thumb' => $thumb];
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
    }

    // $files: [['filename','path','size', ...]] — siqilganlari yangilanadi
    public static function optimize(array $files, string $preset): array
    {
        foreach ($files as $i => $f) {
            if (!preg_match('/\.(jpe?g|png|webp)$/i', $f['filename'])) continue;
            try {
                $r = self::optimizeFile($f['path'], $preset);
                if ($r) $files[$i] = array_merge($f, $r, ['mimetype' => 'image/webp']);
            } catch (\Throwable $e) {
                if (!Cfg::get('isTest')) logger()->warning("[images] {$f['filename']}: " . $e->getMessage());
            }
        }
        return $files;
    }
}
