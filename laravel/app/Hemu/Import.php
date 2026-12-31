<?php

namespace App\Hemu;

use Illuminate\Support\Facades\Cache;

// src/lib/importmap.js + src/routes/tools.js (import qismi): ustun nomlarini tanish, narxni o'qish,
// rubrikani nomdan topish, Excel/Word/CSV fayllardan e'lonlar yaratish
class Import
{
    const FIELDS = ['deal_type', 'category', 'subcategory', 'title', 'description', 'price', 'currency', 'price_unit', 'condition', 'brand', 'model', 'year', 'hours', 'power_hp', 'part_number', 'manufacturer', 'stock_qty', 'warranty_months', 'compatibility', 'negotiable', 'leasing', 'with_operator', 'country', 'region', 'city', 'address', 'serial_number', 'analogs', 'mileage_km', 'weight_kg', 'capacity_t', 'external_id', 'photos'];
    const ALIASES = [
        'title' => ['nomi', 'nom', 'nomlanishi', 'mahsulot', 'mahsulot nomi', 'tovar', 'tovar nomi', 'sarlavha', "e'lon nomi", 'texnika', 'texnika nomi', 'qism nomi', 'название', 'наименование', 'наименование товара', 'товар', 'название товара', 'заголовок', 'name', 'product', 'product name', 'item', 'title'],
        'description' => ['tavsif', 'tavsifi', 'izoh', 'batafsil', 'описание', 'примечание', 'комментарий', 'description', 'details', 'notes'],
        'price' => ['narx', 'narxi', 'bahosi', 'sotuv narxi', 'цена', 'стоимость', 'цена продажи', 'price', 'cost'],
        'currency' => ['valyuta', 'pul birligi', 'валюта', 'currency'],
        'price_unit' => ['narx birligi', 'birlik', "o'lchov birligi", 'единица', 'ед изм', 'единица измерения', 'unit', 'price unit'],
        'condition' => ['holati', 'holat', 'состояние', 'condition'],
        'brand' => ['marka', 'markasi', 'brend', 'brand', 'марка', 'бренд', 'make'],
        'model' => ['model', 'modeli', 'модель'],
        'year' => ['yil', 'yili', 'ishlab chiqarilgan yili', 'chiqarilgan yili', 'год', 'год выпуска', 'year'],
        'hours' => ['motosoat', 'moto soat', 'motor soat', 'ish soati', 'моточасы', 'наработка', 'hours', 'engine hours'],
        'power_hp' => ['quvvat', 'quvvati', 'ot kuchi', 'мощность', 'power', 'hp'],
        'part_number' => ['artikul', 'artikuli', 'kod', 'katalog raqami', 'detal raqami', 'oem', 'артикул', 'код', 'каталожный номер', 'номер детали', 'номер', 'part number', 'part no', 'part', 'pn', 'sku'],
        'manufacturer' => ['ishlab chiqaruvchi', 'zavod', 'производитель', 'manufacturer', 'maker'],
        'stock_qty' => ['soni', 'miqdor', 'miqdori', 'qoldiq', 'omborda', 'ombordagi soni', 'количество', 'кол-во', 'кол во', 'остаток', 'наличие', 'на складе', 'qty', 'quantity', 'stock', 'in stock'],
        'warranty_months' => ['kafolat', 'kafolat muddati', 'гарантия', 'warranty'],
        'compatibility' => ['mos texnika', 'moslik', 'mosligi', 'qaysi texnikaga', 'совместимость', 'применяемость', 'подходит для', 'применимость', 'compatibility', 'compatible with', 'fits'],
        'analogs' => ['analog', 'analoglar', 'аналог', 'аналоги', 'кроссы', 'analogs', 'cross'],
        'category' => ['kategoriya', "bo'lim", 'категория', 'раздел', 'category'],
        'subcategory' => ['rubrika', 'turi', 'tur', 'рубрика', 'подкатегория', 'тип', 'вид', 'subcategory', 'type'],
        'deal_type' => ['bitim turi', 'bitim', 'тип сделки', 'сделка', 'deal type', 'deal'],
        'negotiable' => ['kelishiladi', 'kelishuv', 'торг', 'negotiable'],
        'leasing' => ['lizing', 'лизинг', 'leasing'],
        'with_operator' => ['operator bilan', 'с оператором', 'with operator'],
        'country' => ['mamlakat', 'davlat', 'страна', 'country'],
        'region' => ['viloyat', 'hudud', 'регион', 'область', 'region'],
        'city' => ['shahar', 'tuman', 'город', 'населенный пункт', 'city'],
        'address' => ['manzil', 'адрес', 'address'],
        'serial_number' => ['seriya raqami', 'zavod raqami', 'vin', 'серийный номер', 'заводской номер', 'serial', 'serial number'],
        'mileage_km' => ['probeg', 'yurgan masofa', 'пробег', 'mileage'],
        'weight_kg' => ['vazn', "og'irligi", 'вес', 'масса', 'weight'],
        'capacity_t' => ["yuk ko'tarish", "yuk ko'tarishi", 'грузоподъемность', 'capacity'],
        'photos' => ['rasm', 'rasmlar', 'rasm havolasi', 'surat', 'foto', 'фото', 'фотографии', 'ссылка на фото', 'изображение', 'photo', 'photos', 'image', 'images', 'picture'],
        'external_id' => ['id', 'external id'],
    ];

    const COLS = ['deal_type', 'category', 'subcategory', 'title', 'description', 'price', 'currency', 'price_unit', 'condition', 'brand', 'model', 'year', 'hours', 'power_hp', 'part_number', 'manufacturer', 'stock_qty', 'warranty_months', 'compatibility', 'region', 'city', 'address', 'serial_number'];
    const COL_LABELS = [
        'uz' => ['deal_type' => 'Bitim turi *', 'category' => 'Kategoriya *', 'subcategory' => 'Rubrika *', 'title' => 'Nomi *', 'description' => 'Tavsif', 'price' => 'Narx', 'currency' => 'Valyuta', 'price_unit' => 'Narx birligi', 'condition' => 'Holati', 'brand' => 'Marka', 'model' => 'Model', 'year' => 'Yil', 'hours' => 'Moto-soat', 'power_hp' => 'Quvvat, o.k.', 'part_number' => 'Artikul', 'manufacturer' => 'Ishlab chiqaruvchi', 'stock_qty' => 'Omborda, dona', 'warranty_months' => 'Kafolat, oy', 'compatibility' => 'Mos texnika (; bilan)', 'negotiable' => "Kelishiladi (ha/yo'q)", 'leasing' => "Lizing (ha/yo'q)", 'with_operator' => "Operator bilan (ha/yo'q)", 'country' => 'Mamlakat (UZ)', 'region' => 'Viloyat', 'city' => 'Shahar', 'address' => 'Manzil', 'serial_number' => 'Seriya raqami', 'photos' => "Rasm (katakchaga qo'ying yoki havola)"],
        'ru' => ['deal_type' => 'Тип сделки *', 'category' => 'Категория *', 'subcategory' => 'Рубрика *', 'title' => 'Название *', 'description' => 'Описание', 'price' => 'Цена', 'currency' => 'Валюта', 'price_unit' => 'Единица цены', 'condition' => 'Состояние', 'brand' => 'Марка', 'model' => 'Модель', 'year' => 'Год', 'hours' => 'Моточасы', 'power_hp' => 'Мощность, л.с.', 'part_number' => 'Артикул', 'manufacturer' => 'Производитель', 'stock_qty' => 'На складе, шт', 'warranty_months' => 'Гарантия, мес', 'compatibility' => 'Совместимость (через ;)', 'negotiable' => 'Торг (да/нет)', 'leasing' => 'Лизинг (да/нет)', 'with_operator' => 'С оператором (да/нет)', 'country' => 'Страна (UZ)', 'region' => 'Регион', 'city' => 'Город', 'address' => 'Адрес', 'serial_number' => 'Серийный номер', 'photos' => 'Фото (вставьте в ячейку или ссылка)'],
        'en' => ['deal_type' => 'Deal type *', 'category' => 'Category *', 'subcategory' => 'Subcategory *', 'title' => 'Title *', 'description' => 'Description', 'price' => 'Price', 'currency' => 'Currency', 'price_unit' => 'Price unit', 'condition' => 'Condition', 'brand' => 'Brand', 'model' => 'Model', 'year' => 'Year', 'hours' => 'Engine hours', 'power_hp' => 'Power, hp', 'part_number' => 'Part number', 'manufacturer' => 'Manufacturer', 'stock_qty' => 'In stock, pcs', 'warranty_months' => 'Warranty, months', 'compatibility' => 'Compatible with (; separated)', 'negotiable' => 'Negotiable (yes/no)', 'leasing' => 'Leasing (yes/no)', 'with_operator' => 'With operator (yes/no)', 'country' => 'Country (UZ)', 'region' => 'Region', 'city' => 'City', 'address' => 'Address', 'serial_number' => 'Serial number', 'photos' => 'Photo (paste into the cell or a link)'],
    ];
    const SAMPLE_MARK = '/^(namuna|пример|example)\s*:/iu';
    const MAX_ROWS = 500;
    const MAX_FILES = 10;
    const FALLBACK_SUB = ['parts' => 'parts-special', 'special' => 'special-other'];
    const INT_FIELDS = ['year', 'hours', 'power_hp', 'stock_qty', 'warranty_months', 'mileage_km', 'weight_kg'];
    const YES = ['1', 'true', 'ha', 'xa', 'yes', 'да', 'y', '+', 'bor'];
    const NO = ['0', 'false', "yo'q", 'yoq', 'no', 'нет', 'n', '-', 'yo‘q'];
    const DEAL = ['sotish' => 'sale', 'sotuv' => 'sale', 'продажа' => 'sale', 'продам' => 'sale', 'ijara' => 'rent', 'аренда' => 'rent', 'xizmat' => 'service', 'услуга' => 'service', 'услуги' => 'service'];
    const COND = ['yangi' => 'new', 'новый' => 'new', 'новое' => 'new', 'новая' => 'new', 'b/u' => 'used', 'б/у' => 'used', 'бу' => 'used', 'ishlatilgan' => 'used', 'used' => 'used', 'new' => 'new'];

    public static function importCols(): array
    {
        return array_merge(array_slice(self::COLS, 0, 19), ['negotiable', 'leasing', 'with_operator', 'country'], array_slice(self::COLS, 19), ['photos']);
    }

    public static function norm($h): string
    {
        $s = mb_strtolower(explode('|', (string) ($h ?? ''))[0]);
        $s = preg_replace("/[ʻʼ‘’`´]/u", "'", $s);
        $s = str_replace('ё', 'е', $s);
        $s = preg_replace('/\([^)]*\)/u', ' ', $s);
        $s = explode(',', $s)[0];
        $s = preg_replace('/[*:.№#"«»]/u', ' ', $s);
        $s = preg_replace('#[_\-/]+#u', ' ', $s);
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static ?array $lookup = null;

    private static function lookup(): array
    {
        if (self::$lookup !== null) return self::$lookup;
        $l = [];
        foreach (self::FIELDS as $f) $l[self::norm($f)] = $f;
        foreach (self::ALIASES as $f => $list) foreach ($list as $a) $l[self::norm($a)] = $f;
        // Shablon izohlari ham ustun nomi sifatida ("Omborda, dona" -> stock_qty)
        foreach (self::COL_LABELS as $labels) foreach ($labels as $f => $label) { $k = self::norm($label); if ($k !== '' && !isset($l[$k])) $l[$k] = $f; }
        return self::$lookup = $l;
    }

    public static function headerKey($h): string
    {
        $raw = (string) ($h ?? '');
        $key = preg_replace('/\s+/u', '_', mb_strtolower(trim(explode('|', $raw)[0])));
        if (in_array($key, self::FIELDS, true)) return $key;
        return self::lookup()[self::norm($raw)] ?? '';
    }

    public static function parsePrice($v): array
    {
        $s = trim((string) ($v ?? ''));
        if ($s === '') return ['price' => ''];
        $currency = null;
        foreach ([['USD', '/\$|\busd\b|долл|dollar/iu'], ['EUR', '/€|\beur\b|евро|euro/iu'], ['RUB', '/₽|\brub\b|руб/iu'], ['KZT', '/₸|\bkzt\b|тенге|tenge/iu'], ['CNY', '/¥|\bcny\b|юан|yuan/iu'], ['UZS', "/so['ʻʼ‘’`]?m\\b|\\bsum\\b|сум|\\buzs\\b/iu"]] as [$c, $re]) {
            if (preg_match($re, $s)) { $currency = $c; break; }
        }
        $n = preg_replace('/[^\d.,]/', '', $s);
        if (!preg_match('/\d/', $n)) return ['price' => '', 'currency' => $currency];
        $lastDot = strrpos($n, '.');
        $lastComma = strrpos($n, ',');
        if ($lastDot !== false && $lastComma !== false) {
            $dec = max($lastDot, $lastComma);
            $n = str_replace(['.', ','], '', substr($n, 0, $dec)) . '.' . substr($n, $dec + 1);
        } else {
            $sep = $lastDot !== false ? '.' : ($lastComma !== false ? ',' : '');
            if ($sep !== '') {
                $parts = explode($sep, $n);
                $last = end($parts);
                $thousands = count($parts) > 2 || (strlen($last) === 3 && strlen($parts[0]) <= 3 && $parts[0] !== '0');
                $n = $thousands ? implode('', $parts) : implode('', array_slice($parts, 0, -1)) . '.' . $last;
            }
        }
        return ['price' => $n, 'currency' => $currency];
    }

    private static function stems($name): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower((string) $name), $m);
        return array_map(fn ($w) => mb_substr($w, 0, max(4, mb_strlen($w) - 3)), array_values(array_filter($m[0], fn ($w) => mb_strlen($w) >= 4)));
    }

    public static function guessChild($text, ?array $children): ?array
    {
        $t = ' ' . str_replace('ё', 'е', mb_strtolower((string) ($text ?? ''))) . ' ';
        $best = null;
        $bestScore = 0;
        foreach ($children ?? [] as $c) {
            $score = 0;
            foreach (array_values($c['names'] ?? []) as $name) {
                $st = self::stems($name);
                $hit = count(array_filter($st, fn ($s) => str_contains($t, $s)));
                if ($hit) $score = max($score, $hit * 10 - (count($st) - $hit));
            }
            if ($score > $bestScore) { $best = $c; $bestScore = $score; }
        }
        return $best;
    }

    // Oddiy CSV o'quvchi: qo'shtirnoq, vergul yoki nuqtali vergul, BOM
    public static function parseCsv(string $text): array
    {
        $src = preg_replace('/^\x{FEFF}/u', '', $text);
        $firstLine = preg_split('/\r?\n/', $src, 2)[0] ?? '';
        $sep = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $rows = [];
        $row = [];
        $cell = '';
        $q = false;
        $len = strlen($src);
        for ($i = 0; $i < $len; $i++) {
            $ch = $src[$i];
            if ($q) {
                if ($ch === '"' && ($src[$i + 1] ?? '') === '"') { $cell .= '"'; $i++; } elseif ($ch === '"') $q = false; else $cell .= $ch;
            } elseif ($ch === '"') $q = true;
            elseif ($ch === $sep) { $row[] = $cell; $cell = ''; }
            elseif ($ch === "\n" || $ch === "\r") {
                if ($ch === "\r" && ($src[$i + 1] ?? '') === "\n") $i++;
                $row[] = $cell; $cell = '';
                if (array_filter($row, fn ($c) => trim($c) !== '')) $rows[] = $row;
                $row = [];
            } else $cell .= $ch;
        }
        $row[] = $cell;
        if (array_filter($row, fn ($c) => trim($c) !== '')) $rows[] = $row;
        return $rows;
    }

    private static function low($s): string
    {
        return mb_strtolower(trim((string) ($s ?? '')));
    }

    private static function findCat($v, $parent = null)
    {
        if (!$v) return $v;
        $bySlug = Categories::bySlug($v) ?? Categories::bySlug(self::low($v));
        if ($bySlug) return $bySlug['slug'];
        $pool = $parent ? (Categories::bySlug($parent)['children'] ?? []) : Categories::load()['roots'];
        foreach ($pool as $c) foreach (array_values($c['names']) as $n) if (self::low($n) === self::low($v)) return $c['slug'];
        return $v;
    }

    // Jadval qatori -> e'lon maydonlari (import va diler fidi uchun umumiy)
    public static function rowToBody(array $head, array $row): array
    {
        $o = [];
        foreach ($head as $j => $h) $o[$h] = trim((string) ($row[$j] ?? ''));
        unset($o['']);
        $body = $o + ['publish' => false];
        $body['publish'] = false;
        if ((($o['compatibility'] ?? '') !== '')) $body['compatibility'] = array_slice(array_values(array_filter(array_map('trim', preg_split('/[;|\n]/u', $o['compatibility'])), 'strlen')), 0, 30);
        if ((($o['deal_type'] ?? '') !== '')) $body['deal_type'] = self::DEAL[self::low($o['deal_type'])] ?? self::low($o['deal_type']);
        if ((($o['condition'] ?? '') !== '')) $body['condition'] = self::COND[self::low($o['condition'])] ?? self::low($o['condition']);
        if ((($o['currency'] ?? '') !== '')) {
            $c = mb_strtoupper(trim($o['currency']));
            $c = preg_replace("/^(SO['ʻʼ‘’`]?M|СУМ|SUM)$/u", 'UZS', $c);
            $body['currency'] = preg_replace('/^(\$|ДОЛЛ.*|DOLLAR)$/u', 'USD', $c);
        }
        if ((($o['country'] ?? '') !== '')) $body['country'] = mb_strtoupper(trim($o['country']));
        if ((($o['region'] ?? '') !== '')) $body['region'] = self::low($o['region']);
        if ((($o['category'] ?? '') !== '')) $body['category'] = self::findCat($o['category']);
        if ((($o['subcategory'] ?? '') !== '')) $body['subcategory'] = self::findCat($o['subcategory'], $body['category'] ?? null);
        if ((($o['price'] ?? '') !== '')) {
            $pp = self::parsePrice($o['price']);
            if ($pp['price'] !== '') $body['price'] = $pp['price']; else unset($body['price']);
            if (!empty($pp['currency']) && empty($o['currency'])) $body['currency'] = $pp['currency'];
        }
        foreach (self::INT_FIELDS as $k) {
            if ((($o[$k] ?? '') !== '') && !preg_match('/^\d+$/', $o[$k])) {
                if (preg_match('/\d+/', preg_replace('/[\s\x{00A0}]/u', '', $o[$k]), $d)) $body[$k] = $d[0]; else unset($body[$k]);
            }
        }
        foreach (['negotiable', 'leasing', 'with_operator'] as $k) {
            if (($o[$k] ?? '') === '') continue;
            if (in_array(self::low($o[$k]), self::YES, true)) $body[$k] = true; elseif (in_array(self::low($o[$k]), self::NO, true)) $body[$k] = false; else unset($body[$k]);
        }
        foreach ($body as $k => $v) if ($v === '') unset($body[$k]);
        return $body;
    }

    // Diler fidi uchun: ustun kalitlari o'zgarmaydi (external_id barqaror qoladi)
    public static function readTable(string $buf): array
    {
        $rows = Office::isZip($buf) ? array_map(fn ($r) => array_map('strval', $r), Office::readXlsx($buf)) : self::parseCsv($buf);
        $head = array_map(fn ($h) => preg_replace('/\s+/u', '_', mb_strtolower(trim(explode('|', (string) $h)[0]))), $rows[0] ?? []);
        $ti = array_search('title', $head, true);
        $data = [];
        foreach (array_slice($rows, 1) as $i => $cells) {
            if ($ti !== false && preg_match(self::SAMPLE_MARK, trim((string) ($cells[$ti] ?? '')))) continue;
            $data[] = ['n' => $i + 2, 'cells' => $cells];
        }
        return ['head' => $head, 'data' => $data];
    }

    // Fayl -> ['head', 'data' => [['n','cells']], 'images' => [n => rasmlar]]; xato bo'lsa \DomainException(kod)
    public static function readFile(string $buf): array
    {
        if (Office::isOldOffice($buf)) throw new \DomainException('old_format');
        $kind = Office::officeKind($buf);
        $images = [];
        try {
            if ($kind === 'xlsx') ['rows' => $rows, 'images' => $images] = Office::readXlsxSheet($buf);
            elseif ($kind === 'docx') ['rows' => $rows, 'images' => $images] = Office::readDocx($buf);
            elseif (Office::isZip($buf) || str_starts_with($buf, '%PDF-')) throw new \DomainException('bad_file');
            else $rows = array_map(fn ($cells, $i) => ['n' => $i + 1, 'cells' => $cells], self::parseCsv($buf), array_keys(self::parseCsv($buf)));
        } catch (\DomainException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new \DomainException('bad_file');
        }
        $rows = array_map(fn ($r) => ['n' => $r['n'], 'cells' => array_map(fn ($c) => (string) ($c ?? ''), $r['cells'])], $rows);
        if (!$rows) throw new \DomainException('empty');
        $hi = 0;
        $best = 0;
        foreach (array_slice($rows, 0, 10) as $i => $r) {
            $keys = array_values(array_filter(array_map([self::class, 'headerKey'], $r['cells'])));
            $score = count(array_unique($keys)) + (in_array('title', $keys, true) ? 2 : 0);
            if ($score > $best) { $best = $score; $hi = $i; }
        }
        $head = array_map([self::class, 'headerKey'], $rows[$hi]['cells']);
        $seen = [];
        foreach ($head as $j => $k) { if ($k !== '' && isset($seen[$k])) $head[$j] = ''; elseif ($k !== '') $seen[$k] = true; }
        if (!in_array('title', $head, true) && !array_intersect(['brand', 'model', 'part_number'], $head)) throw new \DomainException('no_title');
        $ti = array_search('title', $head, true);
        $data = array_values(array_filter(array_slice($rows, $hi + 1), fn ($x) => !($ti !== false && preg_match(self::SAMPLE_MARK, trim((string) ($x['cells'][$ti] ?? ''))))));
        if (!$data) throw new \DomainException('empty');
        return ['head' => $head, 'data' => $data, 'images' => $images];
    }

    private static function inferCategory(array &$body, string $kind): void
    {
        $text = implode(' ', array_filter([$body['title'] ?? null, $body['description'] ?? null, $body['brand'] ?? null, $body['model'] ?? null]));
        $roots = Categories::load()['roots'];
        if (empty($body['category']) || !Categories::bySlug($body['category'])) {
            if ($kind && Categories::bySlug($kind)) $body['category'] = $kind;
            else {
                $hit = null;
                foreach ($roots as $root) { $c = self::guessChild($text, $root['children']); if ($c && !$hit) $hit = [$root, $c]; }
                if ($hit) { $body['category'] = $hit[0]['slug']; $body['subcategory'] = ($body['subcategory'] ?? null) ?: $hit[1]['slug']; }
                else $body['category'] = (!empty($body['part_number']) || !empty($body['stock_qty'])) ? 'parts' : 'special';
            }
        }
        $root = Categories::bySlug($body['category']);
        $sub = !empty($body['subcategory']) ? Categories::bySlug($body['subcategory']) : null;
        if (!$sub || (int) $sub['parent_id'] !== (int) ($root['id'] ?? 0)) {
            $c = self::guessChild($text, $root['children'] ?? []);
            $body['subcategory'] = $c['slug'] ?? (self::FALLBACK_SUB[$body['category']] ?? ($body['subcategory'] ?? null));
        }
    }

    public static function importBody(array $head, array $cells, string $kind): array
    {
        $body = self::rowToBody($head, $cells);
        $links = array_values(array_filter(preg_split('/[\s,;|]+/u', (string) ($body['photos'] ?? '')), fn ($u) => preg_match('#^https?://#i', $u)));
        unset($body['photos'], $body['external_id']);
        if (empty($body['title'])) {
            $t = implode(' ', array_filter([$body['brand'] ?? null, $body['model'] ?? null, $body['part_number'] ?? null, $body['year'] ?? null]));
            if ($t !== '') $body['title'] = $t;
        }
        if (!empty($body['title']) && mb_strlen($body['title']) > 80) $body['title'] = preg_replace('/\s+\S*$/u', '', mb_substr($body['title'], 0, 80));
        $body['deal_type'] = ($body['deal_type'] ?? null) ?: 'sale';
        self::inferCategory($body, $kind);
        return [$body, $links];
    }

    // ---------- Import ishi (holati keshda: sahifa so'rab turadi) ----------
    public static function jobView(array $j): array
    {
        return ['id' => $j['id'], 'done' => $j['done'], 'total' => $j['total'], 'processed' => $j['processed'], 'created' => $j['created'], 'files' => $j['files'], 'results' => $j['results']];
    }

    public static function saveJob(array $j): void
    {
        Cache::put("import:job:{$j['id']}", $j, 3600);
        if (!$j['done']) Cache::put("import:active:{$j['user_id']}", $j['id'], 3600); else Cache::forget("import:active:{$j['user_id']}");
    }

    public static function getJob(string $id): ?array
    {
        return Cache::get("import:job:$id");
    }

    public static function activeJob(int $uid): bool
    {
        $id = Cache::get("import:active:$uid");
        $j = $id ? self::getJob($id) : null;
        return $j && !$j['done'];
    }

    // files: [['name', 'path']] — vaqtinchalik fayllar (ish tugagach o'chiriladi)
    public static function run(array &$job, array $files, array $o): void
    {
        $token = $o['token'];
        try {
            foreach ($files as $f) {
                try { $t = self::readFile((string) file_get_contents($f['path'])); } catch (\DomainException $e) {
                    $job['files'][] = ['name' => $f['name'], 'rows' => 0, 'error' => $e->getMessage() ?: 'bad_file'];
                    continue;
                }
                $left = self::MAX_ROWS - $job['total'];
                $n = min(count($t['data']), max(0, $left));
                $job['files'][] = ['name' => $f['name'], 'rows' => $n, 'skipped' => count($t['data']) - $n];
                $job['total'] += $n;
            }
            self::saveJob($job);
            foreach ($files as $fi => $f) {
                $meta = $job['files'][$fi] ?? null;
                if (!$meta || !empty($meta['error'])) continue;
                $t = self::readFile((string) file_get_contents($f['path']));
                foreach (array_slice($t['data'], 0, $meta['rows']) as $r) {
                    $res = ['file' => $f['name'], 'row' => $r['n']];
                    try {
                        [$body, $links] = self::importBody($t['head'], $r['cells'], $o['kind']);
                        if (empty($body['city']) && empty($body['region']) && $o['city']) $body['city'] = $o['city'];
                        $res['title'] = $body['title'] ?? null;
                        $cr = Internal::call($token, 'POST', '/listings', $body, [], $o['lang']);
                        if (!$cr['ok']) { $res += ['ok' => false, 'error' => $cr['body']['error']['message'] ?? null, 'details' => $cr['body']['error']['details'] ?? null]; continue; }
                        $id = (int) $cr['body']['id'];
                        $res += ['ok' => true, 'id' => $id, 'status' => 'draft', 'photos' => 0];
                        $pics = array_slice($t['images'][$r['n']] ?? [], 0, 10);
                        if (count($pics) < 10 && $links) $pics = array_merge($pics, Feeds::downloadPhotos(array_slice($links, 0, 10 - count($pics))));
                        if ($pics) {
                            $ur = Internal::call($token, 'POST', "/listings/$id/photos", null, $pics, $o['lang']);
                            if ($ur['ok']) $res['photos'] = count($pics);
                        }
                        if ($o['publish']) {
                            $pr = Internal::call($token, 'POST', "/listings/$id/publish", [], [], $o['lang']);
                            if ($pr['ok']) $res['status'] = $pr['body']['status'];
                            else $res += ['warning' => $pr['body']['error']['message'] ?? null, 'details' => $pr['body']['error']['details'] ?? null];
                        }
                        $job['created']++;
                    } catch (\Throwable $e) {
                        $res += ['ok' => false, 'error' => $e->getMessage()];
                    } finally {
                        $job['results'][] = $res;
                        $job['processed']++;
                        if ($job['processed'] % 10 === 0) self::saveJob($job);
                    }
                }
            }
        } catch (\Throwable $e) {
            $job['error'] = $e->getMessage();
        } finally {
            foreach ($files as $f) @unlink($f['path']);
            $job['done'] = true;
            self::saveJob($job);
        }
    }
}
