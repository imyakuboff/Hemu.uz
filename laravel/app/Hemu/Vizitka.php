<?php

namespace App\Hemu;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\Cache;

// src/lib/vizitka.js — elektron vizitka: QR, vizitka (90×50 mm), stiker (A6). PNG — rsvg-convert yoki vips
class Vizitka
{
    const NAVY = '#0E3352';
    const BLUE = '#0B6FCF';
    const YELLOW = '#FFC61A';
    const INK = '#111827';
    const FONT = 'DejaVu Sans, Arial, Helvetica, sans-serif';
    const KIND = ['mechanic' => 'Mexanik usta', 'driver' => 'Haydovchi / operator'];

    private static function esc($s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES);
    }

    public static function qrPath(string $text, float $size): string
    {
        $m = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $n = $m->getWidth();
        $k = $size / $n;
        $f = fn ($x) => number_format($x, 2, '.', '');
        $d = '';
        for ($r = 0; $r < $n; $r++) for ($c = 0; $c < $n; $c++) if ($m->get($c, $r) === 1) $d .= 'M' . $f($c * $k) . ' ' . $f($r * $k) . 'h' . $f($k) . 'v' . $f($k) . 'h-' . $f($k) . 'z';
        return $d;
    }

    public static function qrSvg(string $url, int $size = 300, string $color = self::INK): string
    {
        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $size $size\" width=\"$size\" height=\"$size\"><rect width=\"$size\" height=\"$size\" fill=\"#fff\"/><path d=\"" . self::qrPath($url, $size) . "\" fill=\"$color\"/></svg>";
    }

    private static function shortUrl(string $slug): string
    {
        return preg_replace('#^https?://#', '', (string) Cfg::get('siteUrl')) . "/u/$slug";
    }

    private static function fullUrl(string $slug): string
    {
        return Cfg::get('siteUrl') . "/u/$slug";
    }

    private static function fit($s, int $px, int $maxW): string
    {
        $n = (int) floor($maxW / ($px * 0.56));
        $s = (string) $s;
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s;
    }

    private static function stripe($x, $y, $w, $h, $a = self::YELLOW, $b = self::INK): string
    {
        $h2 = $h * 2;
        return "<defs><pattern id=\"hz\" width=\"$h2\" height=\"$h\" patternUnits=\"userSpaceOnUse\" patternTransform=\"rotate(-45)\"><rect width=\"$h\" height=\"$h\" fill=\"$a\"/><rect x=\"$h\" width=\"$h\" height=\"$h\" fill=\"$b\"/></pattern></defs><rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" fill=\"url(#hz)\"/>";
    }

    private static function logo($x, $y, $s = 1): string
    {
        $F = self::FONT;
        return "<g transform=\"translate($x $y) scale($s)\"><path d=\"M10 0h168l-10 56H0z\" fill=\"" . self::YELLOW . "\"/><text x=\"18\" y=\"43\" font-family=\"$F\" font-weight=\"bold\" font-style=\"italic\" font-size=\"40\" fill=\"" . self::INK . "\">HEMU</text><path d=\"M172 0h76l-10 56h-76z\" fill=\"" . self::NAVY . "\"/><text x=\"178\" y=\"41\" font-family=\"$F\" font-weight=\"bold\" font-style=\"italic\" font-size=\"30\" fill=\"#fff\">.UZ</text></g>";
    }

    private static function info(array $s, bool $withPhone): array
    {
        $u = Db::get('SELECT name, phone FROM users WHERE id = ?', $s['user_id']) ?? [];
        $brands = json_decode($s['brands'] ?: '[]', true) ?: [];
        $place = implode(', ', array_unique(array_filter([$s['city'], Geo::regionName($s['country'], $s['region'], 'uz')])));
        $rate = $s['rate'] ? Money::formatAmount(Util::num($s['rate']), $s['currency'], 'uz') . ' / ' . (['hour' => 'soat', 'day' => 'kun', 'shift' => 'smena', 'job' => 'ish', 'month' => 'oy'][$s['rate_unit']] ?? 'soat') : '';
        $phone = $withPhone && !empty($u['phone']) && !preg_match('/^\+0+/', $u['phone']) ? $u['phone'] : '';
        return ['name' => $u['name'] ?? '', 'phone' => $phone, 'headline' => $s['headline'] ?: '', 'kind' => self::KIND[$s['kind']] ?? '', 'brands' => implode(' · ', array_slice($brands, 0, 5)), 'place' => $place, 'rate' => $rate, 'years' => $s['experience_years']];
    }

    public static function cardSvg(array $s, bool $withPhone = false): string
    {
        [$W, $H] = [1063, 591];
        $i = self::info($s, $withPhone);
        $F = self::FONT;
        $e = fn ($x) => self::esc($x);
        $by = $i['brands'] ? 385 : 340;
        $line = implode(' · ', array_filter([$i['place'], $i['years'] ? "{$i['years']} yil tajriba" : '']));
        $qx = $W - 56 - 300;
        $tx = $W - 56 - 150;
        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$W\" height=\"$H\" viewBox=\"0 0 $W $H\">
  <rect width=\"$W\" height=\"$H\" fill=\"#fff\"/><rect width=\"$W\" height=\"150\" fill=\"" . self::NAVY . "\"/>" . self::logo(56, 46, 1) . "
  <text x=\"" . ($W - 56) . "\" y=\"92\" text-anchor=\"end\" font-family=\"$F\" font-weight=\"bold\" font-size=\"30\" fill=\"" . self::YELLOW . "\">" . $e(mb_strtoupper($i['kind'])) . "</text>
  <text x=\"56\" y=\"232\" font-family=\"$F\" font-weight=\"bold\" font-size=\"54\" fill=\"" . self::INK . "\">" . $e(self::fit($i['name'], 54, 620)) . "</text>
  <text x=\"56\" y=\"285\" font-family=\"$F\" font-size=\"30\" fill=\"#374151\">" . $e(self::fit($i['headline'], 30, 640)) . "</text>
  " . ($i['brands'] ? "<text x=\"56\" y=\"335\" font-family=\"$F\" font-weight=\"bold\" font-size=\"28\" fill=\"" . self::BLUE . "\">" . $e(self::fit($i['brands'], 28, 640)) . '</text>' : '') . "
  <text x=\"56\" y=\"$by\" font-family=\"$F\" font-size=\"28\" fill=\"#4b5563\">" . $e(self::fit($line, 28, 640)) . "</text>
  <text x=\"56\" y=\"480\" font-family=\"$F\" font-weight=\"bold\" font-size=\"" . ($i['phone'] ? 40 : 30) . "\" fill=\"" . self::INK . "\">" . $e($i['phone'] ?: 'Telefon raqami — saytda') . "</text>
  <text x=\"56\" y=\"528\" font-family=\"$F\" font-size=\"26\" fill=\"" . self::BLUE . "\">" . $e(self::shortUrl($s['slug'])) . "</text>
  <g transform=\"translate($qx 190)\"><path d=\"" . self::qrPath(self::fullUrl($s['slug']), 300) . "\" fill=\"" . self::INK . "\"/></g>
  <text x=\"$tx\" y=\"525\" text-anchor=\"middle\" font-family=\"$F\" font-size=\"22\" fill=\"#6b7280\">Sharhlar va narxlar</text>
  " . self::stripe(0, $H - 22, $W, 22) . "
</svg>";
    }

    public static function stickerSvg(array $s, bool $withPhone = false): string
    {
        [$W, $H] = [1240, 1748];
        $i = self::info($s, $withPhone);
        $F = self::FONT;
        $e = fn ($x) => self::esc($x);
        $title = $s['kind'] === 'driver' ? 'HAYDOVCHI' : 'MEXANIK';
        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$W\" height=\"$H\" viewBox=\"0 0 $W $H\">
  <rect width=\"$W\" height=\"$H\" fill=\"" . self::YELLOW . "\"/>" . self::stripe(0, 0, $W, 40, self::NAVY, self::INK) . self::logo(80, 100, 1.4) . "
  <text x=\"80\" y=\"340\" font-family=\"$F\" font-weight=\"bold\" font-size=\"150\" fill=\"" . self::INK . "\">$title</text>
  <text x=\"80\" y=\"430\" font-family=\"$F\" font-weight=\"bold\" font-size=\"56\" fill=\"" . self::NAVY . "\">" . $e(self::fit($i['name'], 56, 1080)) . "</text>
  <text x=\"80\" y=\"500\" font-family=\"$F\" font-size=\"40\" fill=\"" . self::INK . "\">" . $e(self::fit($i['headline'], 40, 1080)) . "</text>
  <rect x=\"" . (($W - 940) / 2) . "\" y=\"550\" width=\"940\" height=\"940\" rx=\"40\" fill=\"#fff\"/>
  <g transform=\"translate(" . (($W - 820) / 2) . " 610)\"><path d=\"" . self::qrPath(self::fullUrl($s['slug']), 820) . "\" fill=\"" . self::INK . "\"/></g>
  <text x=\"" . ($W / 2) . "\" y=\"1580\" text-anchor=\"middle\" font-family=\"$F\" font-weight=\"bold\" font-size=\"" . ($i['phone'] ? 64 : 46) . "\" fill=\"" . self::INK . "\">" . $e($i['phone'] ?: 'Kamerani tuting — profil va raqam') . "</text>
  <text x=\"" . ($W / 2) . "\" y=\"1660\" text-anchor=\"middle\" font-family=\"$F\" font-size=\"40\" fill=\"" . self::NAVY . "\">" . $e(self::shortUrl($s['slug'])) . "</text>
  " . self::stripe(0, $H - 40, $W, 40, self::NAVY, self::INK) . "
</svg>";
    }

    public static function toPng(string $svg): ?string
    {
        $dir = sys_get_temp_dir() . '/viz-' . bin2hex(random_bytes(6));
        @mkdir($dir);
        $in = "$dir/a.svg";
        $out = "$dir/a.png";
        file_put_contents($in, $svg);
        try {
            foreach (['rsvg-convert -o ' . escapeshellarg($out) . ' ' . escapeshellarg($in), 'vips copy ' . escapeshellarg($in) . ' ' . escapeshellarg($out)] as $cmd) {
                @exec($cmd . ' 2>/dev/null', $o, $code);
                if ($code === 0 && is_file($out)) return file_get_contents($out);
            }
            return null;
        } finally {
            @unlink($in);
            @unlink($out);
            @rmdir($dir);
        }
    }

    // Natija kesh: bir xil vizitka qayta-qayta chizilmaydi (serverga yuk kamayadi)
    public static function render(string $slug, string $what, string $format, bool $withPhone): ?array
    {
        $s = Db::get("SELECT * FROM specialists WHERE slug = ? AND status = 'active'", $slug);
        if (!$s) return null;
        $key = 'viz:' . md5("$slug|$what|$format|" . (int) $withPhone . "|{$s['updated_at']}");
        $hit = Cache::get($key);
        if ($hit) return ['type' => $hit['type'], 'body' => base64_decode($hit['body'])];
        $svg = $what === 'qr' ? self::qrSvg(self::fullUrl($slug), 300) : ($what === 'stiker' ? self::stickerSvg($s, $withPhone) : self::cardSvg($s, $withPhone));
        if ($format === 'svg') $out = ['type' => 'image/svg+xml', 'body' => $svg];
        else { $png = self::toPng($svg); $out = $png ? ['type' => 'image/png', 'body' => $png] : null; }
        if ($out) Cache::put($key, ['type' => $out['type'], 'body' => base64_encode($out['body'])], 86400);
        return $out;
    }
}
