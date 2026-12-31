<?php

namespace App\Http\Middleware;

use App\Hemu\Auth;
use App\Hemu\Ctx;
use App\Hemu\Util;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Har bir API so'rovi: kontekst (foydalanuvchi, til, valyuta) va massiv javoblarni JSON'ga
class HemuContext
{
    public function handle(Request $request, Closure $next)
    {
        Ctx::$req = $request;
        $t0 = hrtime(true);
        Auth::context();
        $res = $next($request);
        if (!str_ends_with($request->path(), '/stream')) {
            $status = $res->getStatusCode();
            app()->terminating(fn () => \App\Hemu\Metrics::record($status, (hrtime(true) - $t0) / 1e6));
        }
        if ($res instanceof JsonResponse) {
            $res->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $orig = $res->original;
            if (is_array($orig)) $res->setData(\App\Hemu\Util::jsonify($orig));
        }
        return $res;
    }
}
