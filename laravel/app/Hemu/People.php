<?php

namespace App\Hemu;

// src/lib/people.js — mexaniklar va haydovchilar (qismlari)
class People
{
    const MECHANIC_SKILLS = ['hydraulics', 'engine', 'electrics', 'transmission', 'undercarriage', 'welding', 'diagnostics', 'ac', 'tires'];
    const DRIVER_SKILLS = ['excavator', 'backhoe', 'loader', 'crane', 'bulldozer', 'grader', 'dump_truck', 'tractor_unit', 'roller', 'manipulator', 'concrete_mixer'];
    const LICENSES = ['B', 'C', 'CE', 'D', 'tractor', 'special'];
    const RATE_UNITS = ['hour', 'day', 'shift', 'month', 'job'];

    public static function rules(): array
    {
        return [
            'headline' => ['type' => 'string', 'min' => 5, 'max' => 120, 'required' => true],
            'about' => ['type' => 'string', 'max' => 3000],
            'experience_years' => ['type' => 'int', 'min' => 0, 'max' => 60],
            'skills' => ['type' => 'array', 'max' => 20, 'itemMax' => 40],
            'license' => ['type' => 'array', 'max' => 10, 'itemMax' => 20],
            'brands' => ['type' => 'array', 'max' => 20, 'itemMax' => 40],
            'country' => ['type' => 'enum', 'values' => array_keys(Geo::country())],
            'region' => ['type' => 'string', 'max' => 40],
            'city' => ['type' => 'string', 'max' => 80],
            'rate' => ['type' => 'number', 'min' => 0, 'max' => 1e10],
            'currency' => ['type' => 'enum', 'values' => Geo::currencyCodes()],
            'rate_unit' => ['type' => 'enum', 'values' => self::RATE_UNITS],
            'mobile' => ['type' => 'bool'],
            'available' => ['type' => 'bool'],
        ];
    }

    const SLUG_CYR = ['а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'ў' => 'o', 'қ' => 'q', 'ғ' => 'g', 'ҳ' => 'h'];

    // src/lib/models.js slug()
    public static function slug($s): string
    {
        $s = strtr(mb_strtolower((string) $s, 'UTF-8'), self::SLUG_CYR);
        if (class_exists(\Normalizer::class)) $s = \Normalizer::normalize($s, \Normalizer::FORM_D);
        $s = preg_replace('/[\x{0300}-\x{036f}]/u', '', $s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return substr(trim($s, '-'), 0, 60);
    }

    public static function ensureSlug(?array &$s): ?string
    {
        if (!$s) return null;
        if (!empty($s['slug'])) return $s['slug'];
        $name = Db::val('SELECT name FROM users WHERE id = ?', $s['user_id']) ?: '';
        $base = substr(self::slug($name) ?: 'usta', 0, 40) . '-' . ($s['kind'] === 'driver' ? 'haydovchi' : 'mexanik');
        $sl = $base;
        for ($i = 2; Db::get('SELECT 1 FROM specialists WHERE slug = ? AND id != ?', $sl, $s['id']); $i++) $sl = "$base-$i";
        Db::run('UPDATE specialists SET slug = ? WHERE id = ?', $sl, $s['id']);
        $s['slug'] = $sl;
        return $sl;
    }

    public static function upsertSpecialist(array $user, string $kind, $body): int
    {
        $v = Http::validate($body, self::rules());
        $allowed = $kind === 'mechanic' ? self::MECHANIC_SKILLS : self::DRIVER_SKILLS;
        $v['skills'] = array_values(array_filter($v['skills'] ?? [], fn ($x) => in_array($x, $allowed, true)));
        $v['license'] = $kind === 'driver' ? array_values(array_filter($v['license'] ?? [], fn ($x) => in_array($x, self::LICENSES, true))) : [];
        $v['country'] = ($v['country'] ?? null) ?: $user['country'];
        if (!empty($v['region']) && !Geo::isValidRegion($v['country'], $v['region'])) ApiError::fail(422, 'err.validation', ['region' => 'invalid']);
        if (empty($v['currency'])) $v['currency'] = Geo::country($v['country'])['currency'];
        $v['search_text'] = I18n::normalizeSearch(implode(' ', array_filter([$v['headline'] ?? null, $v['about'] ?? null, implode(' ', $v['brands'] ?? []), $v['city'] ?? null, $user['name'] ?? null])));
        $row = array_merge($v, ['kind' => $kind, 'skills' => $v['skills'], 'license' => $v['license'], 'brands' => $v['brands'] ?? []]);
        $ex = Db::get('SELECT id FROM specialists WHERE user_id = ?', $user['id']);
        if ($ex) {
            Db::update('specialists', $ex['id'], $row + ['demo' => 0, 'updated_at' => Util::now()]);
            $s = Db::get('SELECT * FROM specialists WHERE id = ?', $ex['id']);
            self::ensureSlug($s);
            return (int) $ex['id'];
        }
        $id = Db::insert('specialists', $row + ['user_id' => $user['id']]);
        $s = Db::get('SELECT * FROM specialists WHERE id = ?', $id);
        self::ensureSlug($s);
        return $id;
    }

    public static function specialistView(array $s, bool $full = false): array
    {
        $lang = Ctx::$lang;
        $u = Db::get('SELECT id, name, avatar, phone, created_at, last_seen_at FROM users WHERE id = ?', $s['user_id']);
        $r = Db::get('SELECT AVG(rating) AS a, COUNT(*) AS n FROM reviews WHERE seller_id = ?', $s['user_id']);
        $slug = self::ensureSlug($s);
        $v = [
            'id' => (int) $s['id'], 'slug' => $slug, 'card_url' => !empty($s['slug']) ? "/u/{$s['slug']}" : null, 'kind' => $s['kind'], 'user_id' => (int) $s['user_id'],
            'name' => $u['name'] ?? null, 'avatar' => Files::url($u['avatar'] ?? null), 'headline' => $s['headline'], 'experience_years' => $s['experience_years'],
            'skills' => Http::parseJson($s['skills'], []) ?? [], 'license' => Http::parseJson($s['license'], []) ?? [], 'brands' => Http::parseJson($s['brands'], []) ?? [],
            'location' => ['country' => $s['country'], 'country_name' => Geo::countryName($s['country'], $lang), 'region' => $s['region'], 'region_name' => Geo::regionName($s['country'], $s['region'], $lang), 'city' => $s['city']],
            'rate' => Util::num($s['rate']), 'currency' => $s['currency'], 'rate_unit' => $s['rate_unit'],
            'rate_formatted' => $s['rate'] !== null ? Money::formatAmount(Util::num($s['rate']), $s['currency'], $lang) : null,
            'mobile' => (bool) $s['mobile'], 'available' => (bool) $s['available'],
            'rating' => $r['n'] ? Util::num(Money::jsRound($r['a'] * 10) / 10) : 0, 'reviews_count' => (int) $r['n'],
            'since' => isset($u['created_at']) ? substr($u['created_at'], 0, 4) : null, 'updated_at' => $s['updated_at'], 'demo' => (bool) $s['demo'],
        ];
        if ($full) {
            $v['about'] = $s['about'];
            $v['views'] = (int) $s['views'];
            $v['last_seen_at'] = $u['last_seen_at'] ?? null;
        }
        return $v;
    }

    public static function specialistsToNotify(string $kind, ?string $country, ?string $region, ?int $exclude, int $limit = 150): array
    {
        $base = "SELECT user_id FROM specialists WHERE kind = ? AND status = 'active' AND available = 1 AND demo = 0 AND country = ? AND user_id != ?";
        $rows = $region ? Db::all("$base AND (region = ? OR region IS NULL) ORDER BY (CASE WHEN region = ? THEN 1 ELSE 0 END) DESC, mobile DESC, updated_at DESC LIMIT ?", $kind, $country, $exclude ?: 0, $region, $region, $limit) : [];
        if (count($rows) < 5) $rows = Db::all("$base ORDER BY (CASE WHEN region = ? THEN 1 ELSE 0 END) DESC, mobile DESC, updated_at DESC LIMIT ?", $kind, $country, $exclude ?: 0, $region ?: '', $limit);
        return array_map(fn ($r) => (int) $r['user_id'], $rows);
    }

    const DEMO_HIDE_AT = 8;

    public static function demoVisible(?string $kind): bool
    {
        return (int) Db::val("SELECT COUNT(*) FROM specialists WHERE demo = 0 AND status = 'active'" . ($kind ? ' AND kind = ?' : ''), ...($kind ? [$kind] : [])) < self::DEMO_HIDE_AT;
    }

    public static function ownerKey(string $slug): string
    {
        return substr(hash_hmac('sha256', "viz:$slug", (string) Cfg::get('secret')), 0, 20);
    }

    // Matndan rubrika (src/lib/importmap.js guessChild)
    public static function guessChild(string $text, array $children): ?array
    {
        $t = ' ' . str_replace('ё', 'е', mb_strtolower($text)) . ' ';
        $best = null;
        $bestScore = 0;
        foreach ($children as $c) {
            $score = 0;
            foreach (($c['names'] ?? []) as $name) {
                preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower((string) $name), $m);
                $st = array_map(fn ($w) => mb_substr($w, 0, max(4, mb_strlen($w) - 3)), array_values(array_filter($m[0], fn ($w) => mb_strlen($w) >= 4)));
                $hit = count(array_filter($st, fn ($x) => str_contains($t, $x)));
                if ($hit) $score = max($score, $hit * 10 - (count($st) - $hit));
            }
            if ($score > $bestScore) { $best = $c; $bestScore = $score; }
        }
        return $best;
    }
}
