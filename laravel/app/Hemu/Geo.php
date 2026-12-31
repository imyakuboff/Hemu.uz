<?php

namespace App\Hemu;

// src/geo.js ning PHP nusxasi
class Geo
{
    private static ?array $country = null;
    private static ?array $regionIndex = null;

    public static function countries(): array
    {
        return Data::get('countries');
    }

    public static function country(?string $code = null)
    {
        if (self::$country === null) {
            self::$country = [];
            foreach (self::countries() as $c) self::$country[$c['code']] = $c;
        }
        return $code === null ? self::$country : (self::$country[$code] ?? null);
    }

    public static function currencies(): array
    {
        return Data::get('currencies');
    }

    public static function currencyCodes(): array
    {
        return array_column(self::currencies(), 'code');
    }

    public static function regions(): array
    {
        return Data::get('regions');
    }

    private static function regionIndex(): array
    {
        if (self::$regionIndex === null) {
            self::$regionIndex = [];
            foreach (self::regions() as $cc => $list) foreach ($list as $r) self::$regionIndex["$cc:{$r['code']}"] = $r;
        }
        return self::$regionIndex;
    }

    public static function countryName(?string $code, string $lang): ?string
    {
        if (!$code) return null;
        return Data::get('names')['country'][$lang][$code] ?? $code;
    }

    public static function currencyName(string $code, string $lang): string
    {
        return Data::get('names')['currency'][$lang][$code] ?? $code;
    }

    public static function regionName(?string $country, ?string $region, string $lang): ?string
    {
        $r = self::regionIndex()["$country:$region"] ?? null;
        return $r ? I18n::pick($r['names'], $lang) : null;
    }

    public static function isValidRegion(?string $country, ?string $region): bool
    {
        return isset(self::regionIndex()["$country:$region"]);
    }

    // Telefonni E.164 ga keltirish: ['e164' => ..., 'country' => ...] yoki null
    public static function normalizePhone($raw, ?string $countryHint = null): ?array
    {
        if ($raw === null || $raw === '') return null;
        $digits = preg_replace('/[^\d+]/', '', (string) $raw);
        $hasPlus = str_starts_with($digits, '+');
        $digits = str_replace('+', '', $digits);
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        $sorted = self::countries();
        usort($sorted, fn ($a, $b) => strlen($b['dial']) <=> strlen($a['dial']));
        $try = function (string $d) use ($sorted) {
            foreach ($sorted as $c) {
                if (!str_starts_with($d, $c['dial'])) continue;
                $nsn = substr($d, strlen($c['dial']));
                if (!in_array(strlen($nsn), $c['nsn'], true)) continue;
                if ($c['nsnPrefix'] && !preg_match('/' . $c['nsnPrefix'] . '/', $nsn)) continue;
                return ['e164' => "+$d", 'country' => $c['code']];
            }
            return null;
        };
        if ($hasPlus) return $try($digits);
        $c = $countryHint ? self::country($countryHint) : null;
        if ($c) {
            $local = $digits;
            if ($c['dial'] === '7' && strlen($local) === 11 && str_starts_with($local, '8')) $local = substr($local, 1);
            elseif (str_starts_with($local, '0')) $local = substr($local, 1);
            $m = $try($c['dial'] . $local);
            if ($m) return $m;
        }
        return $try($digits);
    }

    public static function maskPhone(?string $e164): ?string
    {
        if (!$e164) return null;
        return substr($e164, 0, strlen($e164) - 7) . ' *** ** ' . substr($e164, -2);
    }
}
