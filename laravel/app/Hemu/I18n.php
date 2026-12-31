<?php

namespace App\Hemu;

// src/i18n.js ning PHP nusxasi. Matnlar resources/hemu/data.json dan (scripts/export-data.cjs)
class I18n
{
    const ALIASES = ['fa' => 'prs', 'fa-af' => 'prs', 'dari' => 'prs', 'uz-latn' => 'uz', 'uz-cyrl' => 'uz', 'tj' => 'tg', 'kz' => 'kk', 'kg' => 'ky', 'tm' => 'tk'];

    private static ?array $byCode = null;

    public static function languages(): array
    {
        return Data::get('languages');
    }

    public static function langs(): array
    {
        return array_column(self::languages(), 'code');
    }

    public static function byCode(?string $c = null)
    {
        if (self::$byCode === null) {
            self::$byCode = [];
            foreach (self::languages() as $l) self::$byCode[$l['code']] = $l;
        }
        return $c === null ? self::$byCode : (self::$byCode[$c] ?? null);
    }

    public static function normalizeLang($code): ?string
    {
        if ($code === null || $code === '') return null;
        $c = strtolower(trim((string) $code));
        if (self::byCode($c)) return $c;
        if (isset(self::ALIASES[$c])) return self::ALIASES[$c];
        $base = preg_split('/[-_]/', $c)[0];
        if (self::byCode($base)) return $base;
        return self::ALIASES[$base] ?? null;
    }

    public static function pickFromAcceptLanguage($header): ?string
    {
        if (!$header) return null;
        $parts = [];
        foreach (explode(',', (string) $header) as $i => $p) {
            $x = explode(';q=', trim($p));
            $parts[] = ['tag' => $x[0], 'q' => isset($x[1]) ? (float) $x[1] : 1.0, 'i' => $i];
        }
        usort($parts, fn ($a, $b) => $b['q'] <=> $a['q'] ?: $a['i'] <=> $b['i']);
        foreach ($parts as $p) {
            $l = self::normalizeLang($p['tag']);
            if ($l) return $l;
        }
        return null;
    }

    // Ko'p tilli obyektdan ({uz, ru, ...}) kerakli tilni olish
    public static function pick($names, string $lang)
    {
        if (!$names) return null;
        if (is_string($names)) return $names;
        $names = (array) $names;
        if (!empty($names[$lang])) return $names[$lang];
        foreach (self::byCode($lang)['fallback'] ?? [] as $f) if (!empty($names[$f])) return $names[$f];
        return ($names['en'] ?? null) ?: (($names['ru'] ?? null) ?: (array_values($names)[0] ?? null));
    }

    // [uz, ru, en, ...] massivini obyektga
    public static function L(array $arr): array
    {
        $o = [];
        foreach (self::langs() as $i => $code) if (isset($arr[$i])) $o[$code] = $arr[$i];
        return $o;
    }

    public static function t(?string $lang, string $key, ?array $params = null): string
    {
        $s = self::pick(Data::get('messages')[$key] ?? null, $lang ?: 'uz') ?? $key;
        if (!$params) return $s;
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => isset($params[$m[1]]) ? (is_bool($params[$m[1]]) ? ($params[$m[1]] ? 'true' : 'false') : (string) $params[$m[1]]) : '', $s);
    }

    const CYR = ['а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'j', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'x', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh',
        'ъ' => '', 'ы' => 'i', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        'ә' => 'a', 'ғ' => 'g', 'қ' => 'q', 'ң' => 'n', 'ө' => 'o', 'ұ' => 'u', 'ү' => 'u', 'һ' => 'h', 'і' => 'i', 'ҳ' => 'h', 'ҷ' => 'j', 'ӣ' => 'i', 'ӯ' => 'u', 'ў' => 'o',
        'ə' => 'a', 'ı' => 'i', 'ä' => 'a', 'ž' => 'j', 'ç' => 'ch', 'ş' => 'sh', 'ğ' => 'g', 'ň' => 'n', 'ý' => 'y', 'ö' => 'o', 'ü' => 'u'];

    public static function normalizeSearch($s): string
    {
        if ($s === null || $s === '') return '';
        $s = strtr(mb_strtolower((string) $s, 'UTF-8'), self::CYR);
        if (class_exists(\Normalizer::class)) $s = \Normalizer::normalize($s, \Normalizer::FORM_D);
        $s = preg_replace('/[\x{0300}-\x{036f}]/u', '', $s);
        $s = preg_replace("/['`‘’ʻʼ\"]/u", '', $s);
        $s = str_replace(['kh', 'shch', 'ts', 'x', 'q'], ['x', 'sh', 's', 'h', 'k'], $s);
        $s = str_replace('x', 'h', $s);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        return trim($s);
    }

    private static ?array $syn = null;

    public static function searchVariants(string $tok): array
    {
        if (self::$syn === null) {
            $raw = [['pogruzchik', 'yuklagich', 'loader'], ['frontalniy', 'frontal'], ['ekskavator', 'excavator', 'ekskovator', 'eskavator'],
                ['avtokran', 'kran', 'crane'], ['buldozer', 'bulldozer'], ['samosval', 'dump truck', 'kamaz'], ['sedelniy', 'tyagach', 'shatak'],
                ['zapchast', 'zapchas', 'ehtiyot', 'detal', 'spare part'], ['filtr', 'filter'], ['dvigatel', 'motor', 'engine'],
                ['shina', 'balon', 'pokrishka', 'tire', 'tyre', 'gildirak'], ['gidravlik', 'hydraulic'], ['nasos', 'pump'], ['akkumulyator', 'akumulyator', 'battery'],
                ['arenda', 'ijara', 'prokat', 'rent'], ['prodaja', 'prodam', 'sotuv', 'sotiladi', 'sale'], ['remont', 'tamir', 'repair'],
                ['mehanik', 'usta', 'master', 'mechanic'], ['voditel', 'haydovchi', 'operator', 'mashinist', 'driver'], ['katok', 'roller'],
                ['traktor', 'tractor'], ['manipulyator', 'manipulator'], ['avtovishka', 'vishka', 'kotarma'], ['betonomeshalka', 'miksher', 'mikser', 'mixer'],
                ['generator', 'dizel generator', 'elektrostansiya'], ['kompressor', 'compressor'], ['pricep', 'tirkama', 'trailer'],
                ['toshkent', 'tashkent'], ['samarkand'], ['buhoro', 'buhara', 'bukhara'], ['fargona', 'fergana'], ['andijon', 'andijan'],
                ['kokon', 'kokand'], ['termiz', 'termez'], ['horazm', 'horezm', 'urganch', 'urgench'], ['navoiy', 'navoi'], ['jizzah', 'jizah', 'djizak', 'jizak'],
                ['guliston', 'gulistan'], ['karshi'], ['nukus'], ['chirchik'], ['olmalik', 'almalik'], ['angren'], ['shahrisabz', 'shahrizabz']];
            self::$syn = array_map(fn ($g) => array_values(array_unique(array_map([self::class, 'normalizeSearch'], $g))), $raw);
        }
        $out = [$tok => true];
        foreach (self::$syn as $g) {
            $hit = false;
            foreach ($g as $w) if (str_contains($tok, $w) || (mb_strlen($tok) >= 4 && str_starts_with($w, $tok))) { $hit = true; break; }
            if ($hit) foreach ($g as $w) $out[$w] = true;
        }
        return array_slice(array_keys($out), 0, 8);
    }
}
