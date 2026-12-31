<?php

use App\Hemu\Cfg;
use Illuminate\Support\Facades\Route;

// Yuklangan fayllar (productionda nginx o'zi beradi; bu — lokal va test uchun)
Route::get('/uploads/{dir}/{name}', function (string $dir, string $name) {
    if (!in_array($dir, ['listings', 'avatars', 'banners'], true) || !preg_match('/^[A-Za-z0-9._-]+$/', $name)) abort(404);
    $f = rtrim(Cfg::get('uploadDir'), '/') . "/$dir/$name";
    if (!is_file($f)) abort(404);
    return response()->file($f, ['Cache-Control' => 'public, max-age=31536000, immutable']);
});
