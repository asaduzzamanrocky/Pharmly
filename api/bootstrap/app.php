<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\HealthDetailsController;
use App\Http\Middleware\DemoGuard;
use App\Http\Middleware\EnsureActor;
use App\Http\Middleware\IdleTimeout;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetBranch;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Public status for an uptime monitor: ok / fail per part, nothing private (see HealthController).
            Route::get('/health', HealthController::class)->middleware('throttle:60,1');
            Route::get('/health/details', HealthDetailsController::class)->middleware('throttle:30,1');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // nginx / the Next.js apps run on this same server and tell Laravel the original scheme (X-Forwarded-Proto: https), so Laravel knows the visitor used HTTPS.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->statefulApi();
        // Security headers on every answer (also /health and /up).
        $middleware->append(SecurityHeaders::class);
        // There is no login page in this API: a guest gets a 401, never a redirect.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['actor' => EnsureActor::class, 'branch' => SetBranch::class, 'idle' => IdleTimeout::class, 'locale' => SetLocale::class]);
        // Guests (login, catalogue, registration) get the language from the X-Language header; signed-in users from their saved language.
        $middleware->appendToGroup('api', SetLocale::class);
        // Demo mode only (DEMO_MODE=true): fake phone numbers only, no prescription upload, no catalogue import.
        $middleware->prependToGroup('api', DemoGuard::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Everything under /api answers in JSON, also for clients that do not send an Accept header
        // (an <img> tag, curl). Without this a missing login ends in a redirect to a login page that
        // does not exist, i.e. a 500 instead of a 401.
        $exceptions->shouldRenderJsonWhen(fn ($request, $e) => $request->is('api/*') || $request->expectsJson());
    })->create();
