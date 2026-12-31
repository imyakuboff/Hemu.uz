<?php

namespace App\Hemu;

// src/lib/banners.js — bosh sahifa karuseli
class Banners
{
    const MAX = 6;
    const THEMES = ['yellow', 'navy', 'blue', 'dark'];
    const DEFAULTS = [
        ['id' => 1, 'uid' => 'def00001', 'slot' => 1, 'title' => '', 'text' => '', 'cta' => '', 'link' => '/plans', 'image' => '/img/demo/jcb.jpg', 'theme' => 'yellow', 'active' => true],
        ['id' => 2, 'uid' => 'def00002', 'slot' => 2, 'title' => '', 'text' => '', 'cta' => '', 'link' => '/about#safe', 'image' => '/img/demo/crane.jpg', 'theme' => 'navy', 'active' => true],
        ['id' => 3, 'uid' => 'def00003', 'slot' => 3, 'title' => '', 'text' => '', 'cta' => '', 'link' => '/create', 'image' => '/img/demo/kamaz.jpg', 'theme' => 'blue', 'active' => true],
    ];

    public static function all(): array
    {
        return array_map(fn ($b) => array_merge($b, ['uid' => ($b['uid'] ?? null) ?: substr("old{$b['id']}0000", 0, 8)]), Settings::getRaw('banners') ?: self::DEFAULTS);
    }

    public static function active(): array
    {
        return array_values(array_filter(self::all(), fn ($b) => !empty($b['active'])));
    }

    private static function safePath($v, string $f): string
    {
        $s = trim(Util::jsString($v ?? ''));
        if ($s !== '' && !preg_match('#^/(?!/)[^\s"\'<>]*$#', $s) && !preg_match('#^https://[^\s"\'<>]+$#', $s)) ApiError::fail(422, 'err.validation', [$f => 'invalid']);
        return $s;
    }

    private static function str($v, int $max, string $f): string
    {
        $s = trim(Util::jsString($v ?? ''));
        if (mb_strlen($s) > $max) ApiError::fail(422, 'err.validation', [$f => 'too_long']);
        return $s;
    }

    public static function save($list): array
    {
        if (!is_array($list) || !array_is_list($list) || count($list) > self::MAX) ApiError::fail(422, 'err.validation', ['banners' => 'max_' . self::MAX]);
        $clean = [];
        foreach ($list as $i => $b) {
            $clean[] = [
                'id' => $i + 1, 'uid' => preg_match('/^[a-z0-9]{8}$/', $b['uid'] ?? '') ? $b['uid'] : bin2hex(random_bytes(4)),
                'slot' => in_array($b['slot'] ?? null, [1, 2, 3], true) ? $b['slot'] : null,
                'title' => self::str($b['title'] ?? '', 120, 'title'), 'text' => self::str($b['text'] ?? '', 240, 'text'), 'cta' => self::str($b['cta'] ?? '', 40, 'cta'),
                'link' => self::safePath($b['link'] ?? '', 'link') ?: '/', 'image' => self::safePath($b['image'] ?? '', 'image'),
                'theme' => in_array($b['theme'] ?? null, self::THEMES, true) ? $b['theme'] : 'yellow', 'active' => ($b['active'] ?? null) !== false,
            ];
        }
        Settings::setRaw('banners', $clean);
        return $clean;
    }
}
