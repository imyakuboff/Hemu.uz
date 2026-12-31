<?php

namespace App\Hemu;

// src/lib/money.js
class Money
{
    private static ?array $rates = null;

    public static function loadRates(): array
    {
        $r = [];
        foreach (Db::all('SELECT code, per_usd FROM currency_rates') as $x) $r[$x['code']] = (float) $x['per_usd'];
        foreach (Geo::currencies() as $c) if (empty($r[$c['code']])) $r[$c['code']] = $c['rate'];
        return self::$rates = $r;
    }

    public static function getRates(): array
    {
        return self::$rates ?? self::loadRates();
    }

    public static function toUsd($amount, ?string $cur)
    {
        if ($amount === null) return null;
        $r = self::getRates()[$cur] ?? null;
        return $r ? $amount / $r : null;
    }

    public static function fromUsd($usd, ?string $cur)
    {
        if ($usd === null) return null;
        $r = self::getRates()[$cur] ?? null;
        return $r ? $usd * $r : null;
    }

    public static function convert($amount, ?string $from, ?string $to)
    {
        if ($from === $to) return $amount;
        return self::fromUsd(self::toUsd($amount, $from), $to);
    }

    private static function decimals(?string $cur): int
    {
        foreach (Geo::currencies() as $c) if ($c['code'] === $cur) return $c['decimals'];
        return 2;
    }

    // JS Math.round (yarim — yuqoriga)
    public static function jsRound($n)
    {
        return floor($n + 0.5);
    }

    public static function roundNice($n, ?string $cur)
    {
        if ($n === null) return null;
        if ($n >= 100000) return Util::num(self::jsRound($n / 1000) * 1000);
        if ($n >= 1000) return Util::num(self::jsRound($n / 10) * 10);
        return Util::num(round($n, self::decimals($cur)));
    }

    // Intl.NumberFormat(locale, {style:'currency', currencyDisplay:'narrowSymbol'}) — Node namunalaridan
    public static function formatAmount($amount, ?string $cur, string $lang): ?string
    {
        if ($amount === null) return null;
        $all = Data::get('money_fmt');
        $L = $all[$lang] ?? $all['en'];
        $f = $L[$cur] ?? null;
        if (!$f) return Util::jsString($amount) . ' ' . $cur;
        $digits = self::chars($L['_digits']); // "1234567890" mahalliy raqamlarda
        $dmap = [];
        foreach (str_split('1234567890') as $i => $d) $dmap[$d] = $digits[$i];
        $isDigit = fn ($ch) => in_array($ch, $digits, true);
        // Namuna a: 1234567 (kasrsiz) -> shablon va guruh ajratuvchisi
        $a = self::chars($f['a']);
        $first = null; $last = null;
        foreach ($a as $i => $ch) if ($isDigit($ch)) { $first ??= $i; $last = $i; }
        $prefix = implode('', array_slice($a, 0, $first));
        $suffix = implode('', array_slice($a, $last + 1));
        $num = array_slice($a, $first, $last - $first + 1);
        $group = '';
        for ($i = 1; $i < count($num) && !$isDigit($num[$i]); $i++) $group .= $num[$i];
        // Namuna c: 12.25 -> kasr ajratuvchisi
        $c = self::chars($f['c']);
        $dec = '.';
        foreach ($c as $i => $ch) {
            if ($i > 0 && !$isDigit($ch) && $isDigit($c[$i - 1]) && isset($c[$i + 1]) && $isDigit($c[$i + 1])) { $dec = $ch; break; }
        }
        // Namuna b: 1234.5 -> 4 xonali son guruhlanadimi
        $group4 = count(array_filter(self::chars($f['b']), $isDigit)) < count(self::chars($f['b'])) - mb_strlen($prefix . $suffix);
        $fd = $amount >= 1000 ? 0 : 2;
        $neg = $amount < 0;
        $abs = abs($amount);
        $s = $fd ? rtrim(rtrim(number_format($abs, $fd, '.', ''), '0'), '.') : number_format(round($abs), 0, '.', '');
        [$int, $frac] = array_pad(explode('.', $s), 2, '');
        if (strlen($int) > 4 || (strlen($int) === 4 && $group4)) {
            $int = strrev(implode(',', str_split(strrev($int), 3)));
        }
        $out = strtr($int, $dmap + [',' => $group]) . ($frac !== '' ? $dec . strtr($frac, $dmap) : '');
        $res = ($neg ? '-' : '') . $prefix . $out . $suffix;
        return $res;
    }

    private static function chars(string $s): array
    {
        return preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    }

    public static function priceView(array $row, string $lang, ?string $display): array
    {
        if (!isset($row['price']) || $row['price'] === null) {
            return ['amount' => null, 'currency' => $row['currency'] ?? null, 'negotiable' => true, 'formatted' => null];
        }
        $price = Util::num($row['price']);
        $cur = $display && in_array($display, Geo::currencyCodes(), true) ? $display : $row['currency'];
        $amount = $cur === $row['currency'] ? $price : self::roundNice(self::convert($price, $row['currency'], $cur), $cur);
        $unit = !empty($row['price_unit']) && $row['price_unit'] !== 'total' ? I18n::t($lang, "unit.{$row['price_unit']}") : null;
        $formatted = self::formatAmount($amount, $cur, $lang);
        if ($unit) $formatted .= " / $unit";
        if (!empty($row['price_from'])) {
            $from = I18n::t($lang, 'price.from');
            $formatted = in_array($lang, ['uz', 'kk', 'ky', 'tk', 'az'], true) ? "$formatted $from" : "$from $formatted";
        }
        return [
            'amount' => $amount,
            'currency' => $cur,
            'unit' => ($row['price_unit'] ?? null) ?: 'total',
            'unit_label' => $unit,
            'from' => (bool) ($row['price_from'] ?? false),
            'negotiable' => (bool) ($row['negotiable'] ?? false),
            'formatted' => $formatted,
            'converted' => $cur !== $row['currency'],
            'original' => ['amount' => $price, 'currency' => $row['currency'], 'formatted' => self::formatAmount($price, $row['currency'], $lang)],
        ];
    }

    public static function defaultCurrencyFor(?string $country): string
    {
        return Geo::country($country)['currency'] ?? 'USD';
    }

    public static function setRate(string $code, $perUsd, string $source = 'admin'): void
    {
        Db::upsert('currency_rates', ['code' => $code, 'per_usd' => $perUsd, 'updated_at' => Util::now(), 'source' => $source], ['code']);
    }

    public static function recomputeUsdPrices(): void
    {
        foreach (self::loadRates() as $code => $r) {
            Db::run('UPDATE listings SET price_usd = price / ? WHERE currency = ? AND price IS NOT NULL', $r, $code);
        }
    }

    // O'zbekiston Markaziy banki kurslari
    public static function syncFromCbu(): array
    {
        $r = \Illuminate\Support\Facades\Http::timeout(10)->get(Cfg::get('ratesUrl'));
        if (!$r->successful()) throw new \RuntimeException('CBU HTTP ' . $r->status());
        $uzs = [];
        foreach ($r->json() ?? [] as $x) $uzs[$x['Ccy']] = (float) $x['Rate'] / (float) (($x['Nominal'] ?? null) ?: 1);
        if (empty($uzs['USD'])) throw new \RuntimeException('CBU: USD kursi topilmadi');
        $up = [];
        Db::tx(function () use ($uzs, &$up) {
            self::setRate('UZS', $uzs['USD'], 'cbu.uz');
            $up['UZS'] = $uzs['USD'];
            foreach (Geo::currencyCodes() as $c) {
                if ($c === 'USD' || $c === 'UZS' || empty($uzs[$c])) continue;
                $v = $uzs['USD'] / $uzs[$c];
                self::setRate($c, $v, 'cbu.uz');
                $up[$c] = $v;
            }
        });
        self::recomputeUsdPrices();
        return $up;
    }
}
