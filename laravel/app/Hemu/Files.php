<?php

namespace App\Hemu;

// Yuklangan fayllar manzili (src/lib/listings.js fileUrl/thumbUrl)
class Files
{
    public static function url(?string $p): ?string
    {
        if (!$p) return null;
        if (preg_match('#^https?://#', $p) || str_starts_with($p, '/')) return $p;
        return Cfg::get('publicUrl') . "/uploads/$p";
    }
}
