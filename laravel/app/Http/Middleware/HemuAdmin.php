<?php

namespace App\Http\Middleware;

use App\Hemu\ApiError;
use App\Hemu\Auth;
use App\Hemu\Ctx;
use Closure;
use Illuminate\Http\Request;

// /admin/*: admin hammasi; moderator — faqat e'lonlar, kompaniyalar, darajalar narxi, murojaatlar
class HemuAdmin
{
    const MODERATOR = ['#^/overview$#', '#^/listings(/|$)#', '#^/companies(/|$)#', '#^/tiers(/|$)#', '#^/support(/|$)#'];

    public function handle(Request $request, Closure $next)
    {
        $u = Auth::requireStaff();
        $path = '/' . preg_replace('#^api/v1/admin/?#', '', $request->path());
        if ($u['role'] !== 'admin') {
            $ok = false;
            foreach (self::MODERATOR as $re) if (preg_match($re, $path)) $ok = true;
            if (!$ok) ApiError::fail(403, 'err.forbidden');
        }
        return $next($request);
    }
}
