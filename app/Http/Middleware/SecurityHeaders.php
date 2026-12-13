<?php

namespace App\Http\Middleware;

use App\Support\Security\Csp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds standard HTTP hardening headers to all web responses
 * without breaking same-origin Visual Page Builder preview iframes.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Laravel's local debug error page relies on inline scripts: leave it readable in development.
        $isDebugErrorPage = config('app.debug') && $response->getStatusCode() >= 500;
        if (! $isDebugErrorPage && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', Csp::header());
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
