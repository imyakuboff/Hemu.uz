<?php

namespace App\Hemu;

// src/lib/xlsx.js — Excel (.xlsx) va Word (.docx) o'qish/yozish, faqat PHP'ning o'rnatilgan zip kengaytmasi bilan
class Office
{
    const MAX_UNZIPPED = 40 * 1024 * 1024; // "zip-bomba"dan himoya
    const MAX_IMAGE = 10 * 1024 * 1024;

    // ZIP -> nom => fn(): string (faqat keep ga mos fayllar)
    private static function unzip(string $buf, string $keep = '#^(xl/|\[Content_Types\])#'): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'hemu-zip-');
        file_put_contents($tmp, $buf);
        $z = new \ZipArchive();
        if ($z->open($tmp, \ZipArchive::RDONLY) !== true) { @unlink($tmp); throw new \RuntimeException('not_zip'); }
        $out = [];
        $total = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $st = $z->statIndex($i);
            $name = $st['name'];
            if (!preg_match($keep, $name) || str_ends_with($name, '/')) continue;
            $total += $st['size'];
            if ($total > self::MAX_UNZIPPED) { $z->close(); @unlink($tmp); throw new \RuntimeException('too_big'); }
            $out[$name] = $z->getFromIndex($i);
        }
        $z->close();
        @unlink($tmp);
        return $out;
    }

    private static function unxml(string $s): string
    {
        $s = str_replace(['&lt;', '&gt;', '&quot;', '&apos;'], ['<', '>', '"', "'"], $s);
        $s = preg_replace_callback('/&#x([0-9a-f]+);/i', fn ($m) => mb_chr(hexdec($m[1]), 'UTF-8'), $s);
        $s = preg_replace_callback('/&#(\d+);/', fn ($m) => mb_chr((int) $m[1], 'UTF-8'), $s);
        return str_replace('&amp;', '&', $s);
    }

    private static function textOf(string $xml): string
    {
        preg_match_all('#<(?:\w+:)?t(?:\s[^>]*)?>([\s\S]*?)</(?:\w+:)?t>#', $xml, $m);
        return implode('', array_map([self::class, 'unxml'], $m[1]));
    }

    private static function colIndex(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) $n = $n * 26 + ord($ch) - 64;
        return $n - 1;
    }

    private static function numText(string $v): string
    {
        if (!is_numeric($v)) return $v;
        $n = (float) $v;
        if (floor($n) == $n && abs($n) < 1e15) return (string) (int) $n;
        return (string) (float) sprintf('%.12g', $n);
    }

    private static function relsMap(?string $xml, string $base): array
    {
        $out = [];
        preg_match_all('#<Relationship\b[^>]*>#', (string) $xml, $m);
        foreach ($m[0] as $tag) {
            if (!preg_match('/\bId="([^"]+)"/', $tag, $id) || !preg_match('/\bTarget="([^"]+)"/', $tag, $t) || str_contains($tag, 'TargetMode="External"')) continue;
            $out[$id[1]] = self::resolvePath($base, $t[1]);
        }
        return $out;
    }

    private static function resolvePath(string $base, string $target): string
    {
        if (str_starts_with($target, '/')) return substr($target, 1);
        $parts = array_values(array_filter(explode('/', $base), 'strlen'));
        foreach (explode('/', $target) as $seg) {
            if ($seg === '..') array_pop($parts); elseif ($seg !== '.' && $seg !== '') $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    private static function relsPathOf(string $f): string
    {
        $i = strrpos($f, '/');
        return substr($f, 0, $i) . '/_rels/' . substr($f, $i + 1) . '.rels';
    }

    public static function imageType(?string $b): ?string
    {
        if ($b === null || strlen($b) < 12) return null;
        if ($b[0] === "\xff" && $b[1] === "\xd8") return 'image/jpeg';
        if (substr($b, 0, 4) === "\x89PNG") return 'image/png';
        if (substr($b, 0, 4) === 'RIFF' && substr($b, 8, 4) === 'WEBP') return 'image/webp';
        return null;
    }

    private static function pushImage(array &$map, int $key, ?string $buf): void
    {
        $type = self::imageType($buf);
        if (!$type || strlen($buf) > self::MAX_IMAGE) return;
        $list = $map[$key] ?? [];
        if (count($list) >= 10) return;
        foreach ($list as $x) if ($x['buf'] === $buf) return;
        $list[] = ['buf' => $buf, 'type' => $type, 'name' => 'photo-' . (count($list) + 1) . '.' . str_replace('jpeg', 'jpg', explode('/', $type)[1])];
        $map[$key] = $list;
    }

    // Birinchi varaq: ['rows' => [['n' => qator, 'cells' => [...]]], 'images' => [qator => [rasmlar]]]
    public static function readXlsxSheet(string $buf): array
    {
        $files = self::unzip($buf);
        $get = fn ($n) => $n !== null && isset($files[$n]) ? $files[$n] : null;
        $sheetPath = 'xl/worksheets/sheet1.xml';
        $wb = $get('xl/workbook.xml');
        if ($wb && preg_match('#<(?:\w+:)?sheet\b[^>]*?r:id="([^"]+)"#', $wb, $first)) {
            $target = self::relsMap($get('xl/_rels/workbook.xml.rels'), 'xl')[$first[1]] ?? null;
            if ($target) $sheetPath = $target;
        }
        if (!isset($files[$sheetPath])) {
            $sheetPath = '';
            foreach (array_keys($files) as $k) if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $k)) { $sheetPath = $k; break; }
        }
        $sheet = $get($sheetPath);
        if (!$sheet) throw new \RuntimeException('no_sheet');
        preg_match_all('#<(?:\w+:)?si>([\s\S]*?)</(?:\w+:)?si>#', (string) $get('xl/sharedStrings.xml'), $sm);
        $shared = array_map([self::class, 'textOf'], $sm[1]);
        $rows = [];
        preg_match_all('#<(?:\w+:)?row\b([^>]*)>([\s\S]*?)</(?:\w+:)?row>#', $sheet, $rms, PREG_SET_ORDER);
        foreach ($rms as $rm) {
            $rowNo = preg_match('/\br="(\d+)"/', $rm[1], $x) ? (int) $x[1] : ($rows ? end($rows)['n'] + 1 : 1);
            $row = [];
            $next = 0;
            preg_match_all('#<(?:\w+:)?c\b([^>]*?)(?:/>|>([\s\S]*?)</(?:\w+:)?c>)#', $rm[2], $cms, PREG_SET_ORDER);
            foreach ($cms as $cm) {
                $attrs = $cm[1];
                $body = $cm[2] ?? '';
                $idx = preg_match('/\br="([A-Z]+\d+)"/', $attrs, $ref) ? self::colIndex($ref[1]) : $next;
                $next = $idx + 1;
                $type = preg_match('/\bt="(\w+)"/', $attrs, $t) ? $t[1] : null;
                $v = preg_match('#<(?:\w+:)?v>([\s\S]*?)</(?:\w+:)?v>#', $body, $vm) ? $vm[1] : null;
                $val = '';
                if ($type === 's') $val = $shared[(int) $v] ?? '';
                elseif ($type === 'inlineStr') $val = self::textOf($body);
                elseif ($type === 'b') $val = $v === '1' ? 'true' : 'false';
                elseif ($type === 'str' || $type === 'e') $val = $v !== null ? self::unxml($v) : '';
                elseif ($v !== null) $val = self::numText($v);
                $row[$idx] = $val;
            }
            $cells = [];
            $max = $row ? max(array_keys($row)) : -1;
            for ($i = 0; $i <= $max; $i++) $cells[] = $row[$i] ?? '';
            $rows[] = ['n' => $rowNo, 'cells' => $cells];
        }
        $images = [];
        try {
            $dir = substr($sheetPath, 0, strrpos($sheetPath, '/'));
            foreach (self::relsMap($get(self::relsPathOf($sheetPath)), $dir) as $dp) {
                if (!preg_match('#drawings/drawing\d+\.xml$#', $dp)) continue;
                $dx = $get($dp);
                if (!$dx) continue;
                $media = self::relsMap($get(self::relsPathOf($dp)), substr($dp, 0, strrpos($dp, '/')));
                preg_match_all('#<(?:\w+:)?(?:twoCellAnchor|oneCellAnchor)\b[\s\S]*?</(?:\w+:)?(?:twoCellAnchor|oneCellAnchor)>#', $dx, $as);
                foreach ($as[0] as $a) {
                    if (!preg_match('#<(?:\w+:)?from>[\s\S]*?<(?:\w+:)?row>(\d+)<#', $a, $r) || !preg_match('#<(?:\w+:)?blip\b[^>]*?r:embed="([^"]+)"#', $a, $emb)) continue;
                    self::pushImage($images, (int) $r[1] + 1, $get($media[$emb[1]] ?? null));
                }
            }
        } catch (\Throwable) { /* rasmlar o'qilmasa — matn baribir import qilinadi */ }
        return ['rows' => array_values(array_filter($rows, fn ($r) => array_filter($r['cells'], fn ($c) => trim((string) $c) !== ''))), 'images' => $images];
    }

    public static function readXlsx(string $buf): array
    {
        return array_map(fn ($r) => $r['cells'], self::readXlsxSheet($buf)['rows']);
    }

    public static function readDocx(string $buf): array
    {
        $files = self::unzip($buf, '#^(word/|\[Content_Types\])#');
        $doc = $files['word/document.xml'] ?? null;
        if (!$doc) throw new \RuntimeException('no_document');
        $media = self::relsMap($files['word/_rels/document.xml.rels'] ?? null, 'word');
        $rows = [];
        $images = [];
        $head = null;
        $tables = [];
        preg_match_all('#<(/?)w:tbl\b[^>]*>#', $doc, $tm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $depth = 0;
        $start = -1;
        foreach ($tm as $m) {
            if ($m[1][0] === '') { if ($depth === 0) $start = $m[0][1]; $depth++; }
            elseif ($depth > 0) { $depth--; if ($depth === 0) $tables[] = substr($doc, $start, $m[0][1] + strlen($m[0][0]) - $start); }
        }
        $cellText = function (string $c) {
            preg_match_all('#<w:p\b[\s\S]*?</w:p>#', $c, $ps);
            $out = [];
            foreach ($ps[0] as $p) { $t = trim(self::textOf(str_replace(['<w:tab/>', '<w:br/>'], ['<w:t> </w:t>', "<w:t>\n</w:t>"], $p))); if ($t !== '') $out[] = $t; }
            return implode("\n", $out);
        };
        foreach ($tables as $tbl) {
            $first = true;
            preg_match_all('#<w:tr\b[\s\S]*?</w:tr>#', $tbl, $trs);
            foreach ($trs[0] as $tr) {
                $cells = [];
                $pics = [];
                preg_match_all('#<w:tc\b[\s\S]*?</w:tc>#', $tr, $tcs);
                foreach ($tcs[0] as $tc) {
                    $span = preg_match('#<w:gridSpan w:val="(\d+)"#', $tc, $sp) ? (int) $sp[1] : 1;
                    $cells[] = $cellText($tc);
                    for ($i = 1; $i < $span; $i++) $cells[] = '';
                    preg_match_all('#r:embed="([^"]+)"#', $tc, $bs);
                    foreach ($bs[1] as $b) $pics[] = $media[$b] ?? null;
                }
                if (!array_filter($cells, fn ($c) => trim($c) !== '') && !$pics) continue;
                $key = implode('|', array_map(fn ($c) => mb_strtolower(trim($c)), $cells));
                if ($first && $head !== null && $key === $head) { $first = false; continue; }
                $first = false;
                if ($head === null) $head = $key;
                $n = count($rows) + 1;
                $rows[] = ['n' => $n, 'cells' => $cells];
                foreach ($pics as $p) self::pushImage($images, $n, $p !== null ? ($files[$p] ?? null) : null);
            }
        }
        return ['rows' => $rows, 'images' => $images];
    }

    public static function isZip(string $buf): bool
    {
        return strlen($buf) > 4 && substr($buf, 0, 4) === "PK\x03\x04";
    }

    public static function isOldOffice(string $buf): bool
    {
        return strlen($buf) > 8 && substr($buf, 0, 4) === "\xd0\xcf\x11\xe0";
    }

    public static function officeKind(string $buf): ?string
    {
        if (!self::isZip($buf)) return null;
        try {
            $names = array_keys(self::unzip($buf, '#^(xl|word)/(workbook|document)\.xml$#'));
            if (in_array('xl/workbook.xml', $names, true)) return 'xlsx';
            if (in_array('word/document.xml', $names, true)) return 'docx';
        } catch (\Throwable) {}
        return null;
    }

    private static function zip(array $entries): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'hemu-zipw-');
        $z = new \ZipArchive();
        $z->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($entries as [$name, $content]) $z->addFromString($name, $content);
        $z->close();
        $out = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $out;
    }

    private static function xml($s): string
    {
        $s = htmlspecialchars((string) ($s ?? ''), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
        return preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '', $s);
    }

    private static function colName(int $i): string
    {
        $s = '';
        $n = $i + 1;
        while ($n) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = intdiv($n - 1, 26); }
        return $s;
    }

    // sheets: [['name', 'rows' => [[...]], 'widths' => [...], 'header' => true, 'sampleRows' => [..]]]
    public static function writeXlsx(array $sheets): string
    {
        $sheetXml = function (array $s) {
            $cols = implode('', array_map(fn ($w, $i) => '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"$w\" customWidth=\"1\"/>", $s['widths'] ?? [], array_keys($s['widths'] ?? [])));
            $rows = '';
            foreach ($s['rows'] as $ri => $r) {
                $rows .= '<row r="' . ($ri + 1) . '">';
                foreach (array_values($r) as $ci => $v) {
                    $ref = self::colName($ci) . ($ri + 1);
                    $st = !empty($s['header']) && $ri === 0 ? 1 : (in_array($ri, $s['sampleRows'] ?? [], true) ? 2 : 0);
                    $rows .= is_int($v) || is_float($v) ? "<c r=\"$ref\" s=\"$st\"><v>$v</v></c>" : "<c r=\"$ref\" s=\"$st\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . self::xml($v) . '</t></is></c>';
                }
                $rows .= '</row>';
            }
            $pane = !empty($s['header']) ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '';
            return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $pane . ($cols ? "<cols>$cols</cols>" : '') . "<sheetData>$rows</sheetData></worksheet>";
        };
        $n = count($sheets);
        $over = '';
        $wbs = '';
        $rels = '';
        foreach ($sheets as $i => $s) {
            $k = $i + 1;
            $over .= "<Override PartName=\"/xl/worksheets/sheet$k.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $wbs .= '<sheet name="' . self::xml(mb_substr($s['name'], 0, 31)) . "\" sheetId=\"$k\" r:id=\"rId$k\"/>";
            $rels .= "<Relationship Id=\"rId$k\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$k.xml\"/>";
        }
        $entries = [
            ['[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $over . '</Types>'],
            ['_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>'],
            ['xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wbs . '</sheets></workbook>'],
            ['xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>'],
            ['xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FF0E3352"/><name val="Calibri"/></font><font><i/><sz val="11"/><color rgb="FF6B7682"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFC61A"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>'],
        ];
        foreach ($sheets as $i => $s) $entries[] = ['xl/worksheets/sheet' . ($i + 1) . '.xml', $sheetXml($s)];
        return self::zip($entries);
    }

    public static function writeDocx(array $o): string
    {
        $run = function ($t, array $f = []) {
            return '<w:r><w:rPr>' . (!empty($f['b']) ? '<w:b/>' : '') . (!empty($f['i']) ? '<w:i/>' : '') . (!empty($f['color']) ? "<w:color w:val=\"{$f['color']}\"/>" : '') . (!empty($f['size']) ? "<w:sz w:val=\"{$f['size']}\"/>" : '') . '</w:rPr><w:t xml:space="preserve">' . self::xml($t) . '</w:t></w:r>';
        };
        $para = fn ($inner, $after = 120) => "<w:p><w:pPr><w:spacing w:after=\"$after\"/></w:pPr>$inner</w:p>";
        $cell = fn ($t, array $f = []) => '<w:tc><w:tcPr>' . (!empty($f['fill']) ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$f['fill']}\"/>" : '') . '</w:tcPr><w:p><w:pPr><w:spacing w:after="0"/></w:pPr>' . $run($t, $f + ['size' => 18]) . '</w:p></w:tc>';
        $border = fn ($k) => "<w:$k w:val=\"single\" w:sz=\"4\" w:space=\"0\" w:color=\"B7C2CE\"/>";
        $sample = $o['sampleRows'] ?? [];
        $tbl = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>' . implode('', array_map($border, ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])) . '</w:tblBorders></w:tblPr>'
            . '<w:tr><w:trPr><w:tblHeader/></w:trPr>' . implode('', array_map(fn ($h) => $cell($h, ['b' => true, 'fill' => 'FFC61A', 'color' => '0E3352']), $o['header'])) . '</w:tr>';
        foreach ($o['rows'] as $i => $r) $tbl .= '<w:tr>' . implode('', array_map(fn ($v) => $cell((string) ($v ?? ''), in_array($i, $sample, true) ? ['i' => true, 'color' => '6B7682'] : []), $r)) . '</w:tr>';
        $tbl .= '</w:tbl>';
        $body = $para($run($o['title'], ['b' => true, 'size' => 32, 'color' => '0E3352']), 200) . implode('', array_map(fn ($n) => $para($run($n, ['size' => 20]), 60), $o['notes'] ?? [])) . $para('', 120) . $tbl
            . '<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720" w:header="0" w:footer="0" w:gutter="0"/></w:sectPr>';
        return self::zip([
            ['[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>'],
            ['_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>'],
            ['word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:body>' . $body . '</w:body></w:document>'],
        ]);
    }
}
