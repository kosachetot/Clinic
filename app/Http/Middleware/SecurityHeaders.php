<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Standard security headers on every response. The API only returns JSON and
 * Excel files, so it never needs to be framed, run scripts or load anything.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        // form-action and base-uri do not fall back to default-src, so they are listed too
        $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; form-action 'none'; base-uri 'none'");
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Medical data must not stay in browser or proxy caches
        if ($request->is('api/*')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        // Only over HTTPS; sending it over plain HTTP has no effect
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Do not tell attackers which PHP version runs the server
        $headers->remove('X-Powered-By');
        header_remove('X-Powered-By');

        return $response;
    }
}
