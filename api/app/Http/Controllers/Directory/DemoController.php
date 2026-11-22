<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Support\Demo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/** POST /api/demo/reset: the Admin "Reset demo" button. The route exists only in demo mode. */
class DemoController extends Controller
{
    public function reset(Request $request): JsonResponse
    {
        abort_unless(Demo::enabled() && Demo::databaseIsDemo(), 404);
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin can reset the demo.');

        set_time_limit(600);
        $code = Artisan::call('demo:reset');

        return response()->json(['ok' => $code === 0, 'message' => $code === 0 ? 'The demo was reset. Please log in again.' : 'The reset failed: '.trim(Artisan::output())], $code === 0 ? 200 : 500);
    }
}
