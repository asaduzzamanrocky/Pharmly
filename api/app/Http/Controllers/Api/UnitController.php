<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Unit::class);

        return response()->json(Unit::query()->latest()->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Unit::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abbreviation' => ['required', 'string', 'max:20'],
        ]);

        return response()->json(Unit::create($data), 201);
    }

    public function show(Unit $unit): JsonResponse
    {
        $this->authorize('view', $unit);

        return response()->json($unit);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        $this->authorize('update', $unit);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'abbreviation' => ['sometimes', 'string', 'max:20'],
        ]);

        $unit->update($data);

        return response()->json($unit->fresh());
    }

    public function destroy(Unit $unit): JsonResponse
    {
        $this->authorize('delete', $unit);

        $unit->delete();

        return response()->json(['message' => 'Unit deleted successfully.']);
    }
}
