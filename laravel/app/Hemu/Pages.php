<?php

namespace App\Hemu;

// src/lib/pages.js — oferta, maxfiylik, savol-javob matnlari
class Pages
{
    const KEYS = ['terms', 'privacy', 'faq'];
    const LANGS = ['uz', 'ru', 'en'];
    const FALLBACK = ['kk' => 'ru', 'ky' => 'ru', 'tg' => 'ru', 'tk' => 'ru', 'az' => 'ru', 'prs' => 'en', 'ps' => 'en'];

    private static function stored(): array
    {
        return Settings::getRaw('pages') ?: [];
    }

    private static function raw(string $key, string $lang): string
    {
        return (self::stored()[$key][$lang] ?? null) ?: Data::get('pages_defaults')[$key][$lang];
    }

    private static function fill(string $text): string
    {
        $v = [
            'company' => Cfg::get('legalName') ?: 'HEMU.UZ', 'tin' => Cfg::get('legalTin') ?: '—', 'address' => Cfg::get('legalAddress') ?: '—',
            'phone' => Cfg::get('supportPhone') ?: '—', 'email' => Cfg::get('supportEmail') ?: '—',
            'site' => preg_replace('#^https?://#', '', (string) Cfg::get('siteUrl')) ?: 'hemu.uz',
        ];
        return preg_replace_callback('/\{(company|tin|address|phone|email|site)\}/', fn ($m) => $v[$m[1]], $text);
    }

    public static function get(string $key, string $lang): ?array
    {
        if (!in_array($key, self::KEYS, true)) return null;
        $l = in_array($lang, self::LANGS, true) ? $lang : (self::FALLBACK[$lang] ?? 'ru');
        $s = self::stored()[$key] ?? [];
        return ['key' => $key, 'lang' => $l, 'text' => self::fill(self::raw($key, $l)), 'custom' => !empty($s[$l]), 'updated_at' => ($s['updated_at'] ?? null) ?: null];
    }

    public static function all(): array
    {
        $s = self::stored();
        $o = [];
        foreach (self::KEYS as $k) foreach (self::LANGS as $l) $o[$k][$l] = ['text' => self::raw($k, $l), 'custom' => !empty($s[$k][$l])];
        return $o;
    }

    public static function save(string $key, string $lang, $text): void
    {
        $s = self::stored();
        $s[$key] = $s[$key] ?? [];
        $v = trim(Util::jsString($text ?? ''));
        if ($v !== '' && $v !== Data::get('pages_defaults')[$key][$lang]) $s[$key][$lang] = mb_substr($v, 0, 60000);
        else unset($s[$key][$lang]);
        $s[$key]['updated_at'] = Util::iso();
        Settings::setRaw('pages', $s);
    }
}
