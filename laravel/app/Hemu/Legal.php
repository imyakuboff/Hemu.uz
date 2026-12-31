<?php

namespace App\Hemu;

// src/lib/legal.js — kompaniya rekvizitlari (spec Node'dan tayyor eksport qilingan)
class Legal
{
    private static function countries(): array
    {
        return Data::get('legal')['countries'];
    }

    public static function formOf(?string $country, ?string $code): ?array
    {
        foreach (self::countries()[$country]['forms'] ?? [] as $f) if ($f['code'] === $code) return $f;
        return null;
    }

    public static function spec(?string $country, string $lang): array
    {
        $s = Data::get('legal')['spec'];
        return ($s[$country] ?? $s['UZ'])[$lang] ?? ($s[$country] ?? $s['UZ'])['en'];
    }

    private static function isMainForm(array $forms, int $i): bool
    {
        if ($i === 0) return true;
        foreach ($forms as $j => $f) if (empty($f['individual'])) return $j === $i;
        return false;
    }

    public static function certRequired(?string $country, ?string $code): bool
    {
        $forms = (self::countries()[$country] ?? self::countries()['UZ'])['forms'];
        foreach ($forms as $i => $f) if ($f['code'] === $code) return self::isMainForm($forms, $i);
        return false;
    }

    public static function validateRequisites(?string $country, ?string $form, $body): array
    {
        $body = is_array($body) ? $body : [];
        $f = self::formOf($country, $form);
        if (!$f) return ['errors' => ['legal_form' => 'invalid'], 'values' => []];
        $s = null;
        foreach (self::spec($country, 'en')['forms'] as $x) if ($x['code'] === $form) $s = $x;
        $errors = [];
        $values = [];
        foreach ($s['fields'] as $fld) {
            $k = $fld['key'];
            if (!array_key_exists($k, $body) || $body[$k] === null) continue;
            $v = trim(Util::jsString($body[$k]));
            if (!in_array($k, ['director', 'legal_address', 'bank_name'], true)) $v = mb_strtoupper(preg_replace('/\s+/u', '', $v));
            if ($v === '') { $values[$k] = null; continue; }
            if (mb_strlen($v) > 200) { $errors[$k] = 'too_long'; continue; }
            if ($k === 'reg_date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $errors[$k] = 'invalid'; continue; }
            if ($fld['pattern'] && !preg_match('/' . str_replace('/', '\/', $fld['pattern']) . '/u', $v)) { $errors[$k] = 'invalid'; continue; }
            $values[$k] = $v;
        }
        return ['errors' => $errors, 'values' => $values, 'form' => $f];
    }

    public static function docName(?string $type, string $lang): ?string
    {
        $d = Data::get('legal')['docs'];
        return I18n::pick($d[$type] ?? $d['reg_cert'], $lang);
    }
}
