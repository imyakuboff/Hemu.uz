<?php

// Kasr sonlar to'liq aniqlikda (Node bilan bir xil): bazaga yozishda 14 xonaga qisqarmasin
ini_set('precision', '-1');

use App\Hemu\ApiError;
use App\Hemu\Ctx;
use App\Hemu\I18n;
use App\Hemu\Cfg;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

$apiError = function (ApiError $e) {
    $body = ['error' => ['code' => preg_replace('/^err\./', '', $e->key), 'message' => I18n::t(Ctx::$lang ?: Cfg::get('defaultLang'), $e->key)]];
    if ($e->details !== null) $body['error']['details'] = $e->details;
    return response()->json($body, $e->status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [\App\Http\Middleware\HemuContext::class]);
        $middleware->web(prepend: [\App\Http\Middleware\HemuDomain::class]);
        $middleware->trustProxies(at: '*');
        // Sayt uchun Laravel sessiyalari/cookie/CSRF kerak emas (o'z tokenlarimiz bor) — yengilroq va "sessions" jadvali bilan to'qnashmaydi
        $middleware->removeFromGroup('web', [
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($apiError): void {
        $exceptions->dontReport(ApiError::class);
        $exceptions->render(function (\Throwable $e, Request $request) use ($apiError) {
            if (!$request->is('api/*')) return null;
            if ($e instanceof ApiError) return $apiError($e);
            if ($e instanceof NotFoundHttpException || $e instanceof MethodNotAllowedHttpException) {
                // Marshrut topilmasa middleware ishlamagan — til so'rovdan aniqlanadi
                if (!Ctx::$req) { Ctx::$req = $request; try { \App\Hemu\Auth::context(); } catch (\Throwable) {} }
                return $apiError(new ApiError(404, 'err.not_found'));
            }
            if ($e instanceof \Illuminate\Http\Exceptions\PostTooLargeException) return $apiError(new ApiError(400, 'err.validation', ['body' => 'entity.too.large']));
            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) return $apiError(new ApiError($e->getStatusCode(), 'err.validation'));
            report($e);
            \App\Hemu\Metrics::recordError($request->method(), $request->getRequestUri(), $e);
            return $apiError(new ApiError(500, 'err.server'));
        });
    })->create();
