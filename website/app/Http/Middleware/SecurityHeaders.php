<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Browser protections: no framing (clickjacking), no MIME sniffing, HTTPS only, less referrer data. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $h->remove('X-Powered-By');
        if (function_exists('header_remove')) @header_remove('X-Powered-By');
        return $response;
    }
}
