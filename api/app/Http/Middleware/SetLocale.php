<?php

namespace App\Http\Middleware;

use App\Support\Lang;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language of the texts this request sends back: the signed-in user's (or customer's) saved language;
 * for a guest the X-Language header the storefront sends; otherwise English.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $saved = $user && isset($user->language) ? $user->language : null;
        app()->setLocale(Lang::normalize($saved ?? $request->header('X-Language')));

        return $next($request);
    }
}
