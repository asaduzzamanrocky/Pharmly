<?php

use App\Http\Middleware\EnsureActor;
use App\Http\Middleware\IdleTimeout;
use App\Http\Middleware\SetBranch;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // There is no login page in this API: a guest gets a 401, never a redirect.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['actor' => EnsureActor::class, 'branch' => SetBranch::class, 'idle' => IdleTimeout::class, 'locale' => SetLocale::class]);
        // Guests (login, catalogue, registration) get the language from the X-Language header; signed-in users from their saved language.
        $middleware->appendToGroup('api', SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Everything under /api answers in JSON, also for clients that do not send an Accept header
        // (an <img> tag, curl). Without this a missing login ends in a redirect to a login page that
        // does not exist, i.e. a 500 instead of a 401.
        $exceptions->shouldRenderJsonWhen(fn ($request, $e) => $request->is('api/*') || $request->expectsJson());
    })->create();
