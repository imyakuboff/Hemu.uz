<?php

namespace App\Http\Middleware;

use App\Hemu\Auth;
use Closure;
use Illuminate\Http\Request;

class HemuStaff
{
    public function handle(Request $request, Closure $next)
    {
        Auth::requireStaff();
        return $next($request);
    }
}
