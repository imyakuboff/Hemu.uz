<?php

namespace App\Http\Middleware;

use App\Hemu\Cfg;
use Closure;
use Illuminate\Http\Request;

// www, *.nip.io va IP orqali kirilsa — 301 bilan asosiy domenga (faqat sahifalar; API va fayllar emas)
class HemuDomain
{
    public function handle(Request $request, Closure $next)
    {
        $site = (string) Cfg::get('siteUrl');
        $main = (string) parse_url($site, PHP_URL_HOST);
        if (!$main || preg_match('/nip\.io$|^\d+\.\d+\.\d+\.\d+$|localhost/', $main)) return $next($request);
        $host = $request->getHost();
        $alias = $host === "www.$main" || preg_match('/\.nip\.io$/', $host) || (preg_match('/^\d+\.\d+\.\d+\.\d+$/', $host) && !str_starts_with($host, '127.'));
        if (!$alias || !in_array($request->method(), ['GET', 'HEAD'], true) || preg_match('#^/(api|uploads)/#', '/' . ltrim($request->path(), '/'))) return $next($request);
        return response('', 301, ['Location' => $site . $request->getRequestUri()]);
    }
}
