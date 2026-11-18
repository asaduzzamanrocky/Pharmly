<?php

namespace App\Http\Middleware;

use App\Models\StoreAccount;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the two kinds of login apart. `actor:staff` lets only staff (User) through, `actor:customer`
 * only online-store accounts. Sanctum's own check already refuses the wrong token type on the
 * "customer" guard; this makes the same true for the staff routes.
 */
class EnsureActor
{
    public function handle(Request $request, Closure $next, string $kind): Response
    {
        $user = $request->user();
        $ok = $kind === 'customer' ? $user instanceof StoreAccount : $user instanceof User;

        if (! $ok) {
            return response()->json(['message' => 'This account cannot use this part of the system.'], 403);
        }

        return $next($request);
    }
}
