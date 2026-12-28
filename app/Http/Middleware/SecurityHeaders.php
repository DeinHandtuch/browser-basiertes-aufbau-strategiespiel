<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');

        // Laravels Fehlerseite für Entwickler braucht eingebettete Skripte.
        if (! (config('app.debug') && $response->isServerError())) {
            // Der Browser lädt nur eigene Dateien: Eingeschleuste Skripte laufen nicht.
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "object-src 'none'",
                "base-uri 'none'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }
}
