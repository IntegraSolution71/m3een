<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers on every web response (phase 9, SEC-03).
 *
 * - No other site may frame an M3een page (clickjacking on the admin
 *   console, payment and settings pages).
 * - Responses are not sniffed into another type; referrers leave only the
 *   origin; the camera, microphone and location are never requested.
 * - HSTS on HTTPS requests outside local and testing (with subdomains only
 *   on M3een's own domain, never on an academy's custom domain). Cloudflare can add it
 *   too; sending it from the app keeps it when a request bypasses the edge.
 *
 * A response that already sets one of these headers (file downloads set a
 * strict Content-Security-Policy of their own) keeps its own value. A full
 * script CSP is not set yet: the Inertia/Vite front end needs nonces first.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
            'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; object-src 'none'",
        ];

        if ($request->isSecure() && ! app()->environment('local', 'testing')) {
            // includeSubDomains only on M3een's own domain: an academy's
            // custom domain has subdomains M3een knows nothing about.
            $root = strtolower((string) config('m3een.root_domain'));
            $host = strtolower($request->getHost());
            $own = $host === $root || str_ends_with($host, '.'.$root);
            $headers['Strict-Transport-Security'] = 'max-age=31536000'.($own ? '; includeSubDomains' : '');
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
