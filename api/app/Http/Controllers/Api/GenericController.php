<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\Generic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GenericController extends Controller
{
    use ListsResources;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Generic::class);

        $filters = $request->validate([
            'drug_class_id' => ['nullable', 'integer'],
            'unassigned' => ['nullable', 'boolean'],
        ]);

        $query = Generic::with('drugClass')->withCount('medicines')
            ->when($filters['drug_class_id'] ?? null, fn ($q, $id) => $q->where('drug_class_id', $id))
            // ?unassigned=1: generics that still need a drug class (so level 3 alternatives work).
            ->when($request->boolean('unassigned'), fn ($q) => $q->whereNull('drug_class_id'));

        return $this->listResponse($query, $request, ['name']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Generic::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:generics,name'],
            'drug_class_id' => ['nullable', 'integer', 'exists:drug_classes,id'],
        ]);

        return response()->json(Generic::create($data)->load('drugClass')->loadCount('medicines'), 201);
    }

    public function show(Generic $generic): JsonResponse
    {
        $this->authorize('view', $generic);

        return response()->json($generic->load('drugClass')->loadCount('medicines'));
    }

    public function update(Request $request, Generic $generic): JsonResponse
    {
        $this->authorize('update', $generic);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', Rule::unique('generics', 'name')->ignore($generic->id)],
            'drug_class_id' => ['nullable', 'integer', 'exists:drug_classes,id'],
        ]);

        $generic->update($data);

        return response()->json($generic->fresh()->load('drugClass')->loadCount('medicines'));
    }

    public function destroy(Generic $generic): JsonResponse
    {
        $this->authorize('delete', $generic);

        // Deleting would silently unlink the medicines and remove them from substitute lookups.
        if ($count = $generic->medicines()->count()) {
            return response()->json([
                'message' => __('This generic is used by :count medicine(s). Change their generic name first.', ['count' => $count]),
            ], 422);
        }

        $generic->delete();

        return response()->json(['message' => __('Generic deleted successfully.')]);
    }
}
