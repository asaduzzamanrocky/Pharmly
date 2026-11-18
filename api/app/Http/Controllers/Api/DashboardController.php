<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/dashboard - what the signed-in user's role may see on the dashboard. */
class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard)
    {
        $this->middleware('auth:sanctum');
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->dashboard->build($request->user()));
    }
}
