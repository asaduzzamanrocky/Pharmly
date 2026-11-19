<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\DrugClass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DrugClassController extends Controller
{
    use ListsResources;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DrugClass::class);

        return $this->listResponse(DrugClass::withCount('generics'), $request, ['name']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', DrugClass::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:drug_classes,name'],
        ]);

        return response()->json(DrugClass::create($data)->loadCount('generics'), 201);
    }

    public function show(DrugClass $drugClass): JsonResponse
    {
        $this->authorize('view', $drugClass);

        return response()->json($drugClass->loadCount('generics'));
    }

    public function update(Request $request, DrugClass $drugClass): JsonResponse
    {
        $this->authorize('update', $drugClass);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', Rule::unique('drug_classes', 'name')->ignore($drugClass->id)],
        ]);

        $drugClass->update($data);

        return response()->json($drugClass->fresh()->loadCount('generics'));
    }

    public function destroy(DrugClass $drugClass): JsonResponse
    {
        $this->authorize('delete', $drugClass);

        // Deleting would silently clear the class on its generics and break level 3 alternatives.
        if ($count = $drugClass->generics()->count()) {
            return response()->json([
                'message' => __('This drug class is used by :count generic(s). Move them to another class first.', ['count' => $count]),
            ], 422);
        }

        $drugClass->delete();

        return response()->json(['message' => __('Drug class deleted successfully.')]);
    }
}
