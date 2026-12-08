<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class BersihkanCachePublik
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') && $response->getStatusCode() < 400) {
            Cache::forever('versi_publik', (int) Cache::get('versi_publik', 1) + 1);
        }

        return $response;
    }
}
