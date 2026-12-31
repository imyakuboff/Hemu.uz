<?php

namespace App\Hemu;

// Node crypto.scryptSync bilan mos scrypt (N=16384, r=8, p=1) — eski parollarni tekshirish uchun.
// Yangi parollar password_hash() (bcrypt/argon2) bilan saqlanadi; eski xesh birinchi kirishda yangilanadi.
// DIQQAT: PHP JIT (opcache.jit) bu sikllarda ba'zan noto'g'ri natija beradi — serverda opcache.jit=disable bo'lsin.
class Scrypt
{
    public static function hash(string $password, string $salt, int $dkLen = 64, int $N = 16384, int $r = 8, int $p = 1): string
    {
        $blockLen = 128 * $r;
        $B = hash_pbkdf2('sha256', $password, $salt, 1, $p * $blockLen, true);
        $out = '';
        for ($i = 0; $i < $p; $i++) $out .= self::roMix(substr($B, $i * $blockLen, $blockLen), $N, $r);
        return hash_pbkdf2('sha256', $password, $out, 1, $dkLen, true);
    }

    private static function roMix(string $B, int $N, int $r): string
    {
        $words = 32 * $r; // 32-bit so'zlar soni
        $X = array_values(unpack('V*', $B));
        // V — ixcham ikkilik satrlar (16 MB); PHP massivi bo'lsa ~100 MB xotira olardi
        $V = [];
        for ($i = 0; $i < $N; $i++) {
            $V[$i] = pack('V*', ...$X);
            $X = self::blockMix($X, $r);
        }
        for ($i = 0; $i < $N; $i++) {
            $j = $X[$words - 16] & ($N - 1);
            $Vj = unpack('V*', $V[$j]);
            for ($k = 0; $k < $words; $k++) $X[$k] ^= $Vj[$k + 1];
            $X = self::blockMix($X, $r);
        }
        return pack('V*', ...$X);
    }

    private static function blockMix(array $B, int $r): array
    {
        $X = array_slice($B, (2 * $r - 1) * 16, 16);
        $Y0 = [];
        $Y1 = [];
        for ($i = 0; $i < 2 * $r; $i++) {
            $T = [];
            for ($k = 0; $k < 16; $k++) $T[$k] = $X[$k] ^ $B[$i * 16 + $k];
            $X = self::salsa8($T);
            if ($i % 2 === 0) array_push($Y0, ...$X); else array_push($Y1, ...$X);
        }
        return array_merge($Y0, $Y1);
    }

    private static function salsa8(array $in): array
    {
        [$x0, $x1, $x2, $x3, $x4, $x5, $x6, $x7, $x8, $x9, $x10, $x11, $x12, $x13, $x14, $x15] = $in;
        $m = 0xffffffff;
        for ($i = 0; $i < 8; $i += 2) {
            $t = ($x0 + $x12) & $m; $x4 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x4 + $x0) & $m; $x8 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x8 + $x4) & $m; $x12 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x12 + $x8) & $m; $x0 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x5 + $x1) & $m; $x9 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x9 + $x5) & $m; $x13 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x13 + $x9) & $m; $x1 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x1 + $x13) & $m; $x5 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x10 + $x6) & $m; $x14 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x14 + $x10) & $m; $x2 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x2 + $x14) & $m; $x6 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x6 + $x2) & $m; $x10 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x15 + $x11) & $m; $x3 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x3 + $x15) & $m; $x7 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x7 + $x3) & $m; $x11 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x11 + $x7) & $m; $x15 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x0 + $x3) & $m; $x1 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x1 + $x0) & $m; $x2 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x2 + $x1) & $m; $x3 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x3 + $x2) & $m; $x0 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x5 + $x4) & $m; $x6 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x6 + $x5) & $m; $x7 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x7 + $x6) & $m; $x4 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x4 + $x7) & $m; $x5 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x10 + $x9) & $m; $x11 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x11 + $x10) & $m; $x8 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x8 + $x11) & $m; $x9 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x9 + $x8) & $m; $x10 ^= (($t << 18) | ($t >> 14)) & $m;
            $t = ($x15 + $x14) & $m; $x12 ^= (($t << 7) | ($t >> 25)) & $m;
            $t = ($x12 + $x15) & $m; $x13 ^= (($t << 9) | ($t >> 23)) & $m;
            $t = ($x13 + $x12) & $m; $x14 ^= (($t << 13) | ($t >> 19)) & $m;
            $t = ($x14 + $x13) & $m; $x15 ^= (($t << 18) | ($t >> 14)) & $m;
        }
        $x = [$x0, $x1, $x2, $x3, $x4, $x5, $x6, $x7, $x8, $x9, $x10, $x11, $x12, $x13, $x14, $x15];
        for ($i = 0; $i < 16; $i++) $x[$i] = ($x[$i] + $in[$i]) & $m;
        return $x;
    }
}
