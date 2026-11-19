<?php

namespace App\Http\Middleware;

use App\Services\BusinessSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a browser session out after it has been idle for `session_timeout_minutes` (Settings > Business, default 120).
 * Only for cookie sessions; API tokens are not affected. The session lifetime in .env remains the outer limit.
 */
class IdleTimeout
{
    public function __construct(private BusinessSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->user()) {
            return $next($request);
        }

        $minutes = max(5, (int) ($this->settings->all()['session_timeout_minutes'] ?? 120));
        $last = $request->session()->get('last_activity');

        if ($last && now()->timestamp - (int) $last > $minutes * 60) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => __('You were signed out because you were inactive. Please log in again.'), 'code' => 'idle_timeout'], 401);
        }

        $request->session()->put('last_activity', now()->timestamp);

        return $next($request);
    }
}
