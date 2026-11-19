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
            return response()->json(['message' => __('This account cannot use this part of the system.')], 403);
        }

        if ($user instanceof User) {
            if ($user->is_active === false) {
                return response()->json(['message' => __('This account is switched off. Ask an Admin.')], 403);
            }
            // A temporary password must be replaced first: only these routes work until then.
            if ($user->must_change_password && ! $request->is('api/auth/*', 'api/user')) {
                return response()->json(['message' => __('Please choose a new password first.'), 'code' => 'must_change_password'], 403);
            }
        }

        return $next($request);
    }
}
