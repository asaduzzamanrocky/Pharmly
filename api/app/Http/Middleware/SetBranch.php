<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Support\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff work in their own branch. An Admin may look at another branch, or at all of them, with the X-Branch-Id
 * header ("all" or a branch id); nobody else can leave their branch.
 */
class SetBranch
{
    public function __construct(private BranchContext $context) {}

    public function handle(Request $request, Closure $next, string $mode = 'staff'): Response
    {
        if ($mode === 'online') {
            $this->context->set($this->context->onlineId());

            return $next($request);
        }

        $user = $request->user();
        $own = $user?->branch_id ?: $this->context->mainId();
        $chosen = $request->header('X-Branch-Id');

        if ($user && $chosen !== null && $user->hasRole('Admin')) {
            if ($chosen === 'all') {
                $this->context->set(null);

                return $next($request);
            }
            if (ctype_digit($chosen) && Branch::whereKey((int) $chosen)->exists()) {
                $own = (int) $chosen;
            }
        }

        $this->context->set($own);

        return $next($request);
    }
}
