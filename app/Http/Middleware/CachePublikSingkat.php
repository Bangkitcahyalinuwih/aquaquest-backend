<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CachePublikSingkat
{
    public function handle(Request $request, Closure $next, int $detik = 60): Response
    {
        if (! $request->isMethod('GET')) {
            return $next($request);
        }

        $versi = Cache::get('versi_publik', 1);   // naik setiap admin mengubah data
        $kunci = 'publik:'.$versi.':'.sha1($request->getRequestUri());

        if (($isi = Cache::get($kunci)) !== null) {
            return response($isi, 200, ['Content-Type' => 'application/json', 'X-Cache' => 'HIT']);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200) {
            Cache::put($kunci, $response->getContent(), $detik);
        }
        $response->headers->set('X-Cache', 'MISS');

        return $response;
    }
}
