<?php

namespace App\Hemu;

// src/lib/http.js: validatsiya, sahifalash
class Http
{
    // rules: [field => ['type' => 'string|int|number|bool|enum|array|object', 'required', 'min', 'max', 'values', 'pattern', 'itemMax']]
    public static function validate($body, array $rules, bool $partial = false): array
    {
        $src = is_array($body) ? $body : [];
        $out = [];
        $errors = [];
        foreach ($rules as $field => $r) {
            $has = array_key_exists($field, $src);
            $v = $has ? $src[$field] : null;
            $type = $r['type'] ?? 'string';
            if ($v === null || $v === '') {
                if (!empty($r['required']) && !$partial) $errors[$field] = 'required';
                elseif ($has) $out[$field] = $type === 'bool' ? 0 : null;
                continue;
            }
            switch ($type) {
                case 'string':
                    if (!is_string($v) && !is_int($v) && !is_float($v)) { $errors[$field] = 'type'; continue 2; }
                    $v = Util::jsString($v);
                    $v = trim($v);
                    $len = mb_strlen($v);
                    if (!empty($r['min']) && $len < $r['min']) { $errors[$field] = "min:{$r['min']}"; continue 2; }
                    if (!empty($r['max']) && $len > $r['max']) { $errors[$field] = "max:{$r['max']}"; continue 2; }
                    if (!empty($r['pattern']) && !preg_match($r['pattern'], $v)) { $errors[$field] = 'format'; continue 2; }
                    break;
                case 'int':
                case 'number':
                    if (is_bool($v) || is_array($v)) { $errors[$field] = 'type'; continue 2; }
                    $s = is_string($v) ? trim($v) : $v;
                    if (!is_numeric($s)) { $errors[$field] = 'type'; continue 2; }
                    $n = $s + 0;
                    if ($type === 'int' && floor($n) != $n) { $errors[$field] = 'type'; continue 2; }
                    if (isset($r['min']) && $n < $r['min']) { $errors[$field] = "min:{$r['min']}"; continue 2; }
                    if (isset($r['max']) && $n > $r['max']) { $errors[$field] = "max:{$r['max']}"; continue 2; }
                    $v = ($type === 'int' || floor($n) == $n) && abs($n) < PHP_INT_MAX ? (int) $n : (float) $n;
                    break;
                case 'bool':
                    $v = ($v === true || $v === 1 || $v === '1' || $v === 'true') ? 1 : 0;
                    break;
                case 'enum':
                    if (!in_array($v, $r['values'], true)) { $errors[$field] = 'enum'; continue 2; }
                    break;
                case 'array':
                    if (!is_array($v) || !array_is_list($v)) { $errors[$field] = 'type'; continue 2; }
                    if (!empty($r['max']) && count($v) > $r['max']) { $errors[$field] = "max:{$r['max']}"; continue 2; }
                    $im = $r['itemMax'] ?? 100;
                    $v = array_values(array_filter(array_map(fn ($x) => mb_substr(trim(Util::jsString($x)), 0, $im), $v), fn ($x) => $x !== ''));
                    break;
                case 'object':
                    if (!is_array($v) || (array_is_list($v) && $v !== [])) { $errors[$field] = 'type'; continue 2; }
                    break;
            }
            $out[$field] = $v;
        }
        if ($errors) ApiError::fail(422, 'err.validation', $errors);
        return $out;
    }

    public static function paging(array $q, int $def = 24, int $max = 60): array
    {
        $page = max(1, (int) ($q['page'] ?? 1) ?: 1);
        $per = min($max, max(1, (int) ($q['per_page'] ?? 0) ?: $def));
        return ['page' => $page, 'perPage' => $per, 'offset' => ($page - 1) * $per];
    }

    public static function pageResult(array $items, int $total, array $p): array
    {
        return ['items' => $items, 'total' => $total, 'page' => $p['page'], 'per_page' => $p['perPage'], 'pages' => max(1, (int) ceil($total / $p['perPage']))];
    }

    public static function parseJson($s, $def = null)
    {
        if ($s === null) return $def;
        $v = json_decode((string) $s, true);
        return json_last_error() === JSON_ERROR_NONE ? $v : $def;
    }
}
