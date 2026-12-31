<?php

// /api/v1/* — har bir modul alohida faylda (Node'dagi src/routes/*.js ga mos)
foreach (glob(__DIR__ . '/hemu/*.php') as $f) require $f;

// Admin ostidagi noma'lum manzil: avval huquq tekshiriladi (moderatorga 403), keyin 404 — Node bilan bir xil
Illuminate\Support\Facades\Route::prefix('admin')->middleware(App\Http\Middleware\HemuAdmin::class)->group(function () {
    Illuminate\Support\Facades\Route::any('{any}', fn () => throw new App\Hemu\ApiError(404, 'err.not_found'))->where('any', '.*');
});
