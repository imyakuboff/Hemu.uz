<?php

namespace App\Hemu;

// resources/hemu/data.json — tillar, matnlar, mamlakatlar, katalog (Node manbasidan eksport)
class Data
{
    private static ?array $d = null;

    public static function get(string $key)
    {
        if (self::$d === null) {
            self::$d = json_decode(file_get_contents(resource_path('hemu/data.json')), true);
        }
        return self::$d[$key] ?? null;
    }
}
