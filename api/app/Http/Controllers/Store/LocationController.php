<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public: the places a customer can choose at checkout (division, then district, then area). */
class LocationController extends Controller
{
    /** GET /api/store/locations?parent_id= - divisions when no parent is given. Only active places. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['parent_id' => ['nullable', 'integer']]);

        $q = Location::query()->where('is_active', true);
        $data['parent_id'] ?? null ? $q->where('parent_id', $data['parent_id']) : $q->where('type', Location::DIVISION);

        return response()->json($q->orderBy('name')->get(['id', 'type', 'name', 'name_bn'])->values());
    }
}
