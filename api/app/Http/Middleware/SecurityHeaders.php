<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers every answer of the API carries. The API only returns JSON, PDFs and private files, never a web page, so its CSP forbids
 * everything. (The admin and storefront apps send their own CSP from next.config.ts; nginx adds HSTS for them: docs/deploy.md.)
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'no-referrer');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $h->set('Cross-Origin-Resource-Policy', 'same-site');

        // Browsers' built-in PDF viewer is broken by a "default-src 'none'" policy, so a PDF gets the other protections only.
        if (! str_starts_with((string) $h->get('Content-Type'), 'application/pdf')) {
            $h->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        }
        if ($request->isSecure() || app()->environment('production')) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
