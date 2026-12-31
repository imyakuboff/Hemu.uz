<?php

namespace App\Hemu;

// resources/hemu/data.json — tillar, matnlar, mamlakatlar, katalog, rekvizitlar (Node manbasidan eksport).
// Tezlik uchun PHP massiv fayliga (opcache) aylantiriladi: storage/framework/hemu-data.php
class Data
{
    private static ?array $d = null;

    public static function get(string $key)
    {
        if (self::$d === null) {
            $json = resource_path('hemu/data.json');
            $php = storage_path('framework/hemu-data.php');
            if (!is_file($php) || filemtime($php) < filemtime($json)) {
                $arr = json_decode(file_get_contents($json), true);
                $tmp = $php . '.' . getmypid();
                file_put_contents($tmp, '<?php return ' . var_export($arr, true) . ';');
                rename($tmp, $php);
                self::$d = $arr;
            } else {
                self::$d = require $php;
            }
        }
        return self::$d[$key] ?? null;
    }
}
