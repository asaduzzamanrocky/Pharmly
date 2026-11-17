<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicineController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);

        return response()->json(Medicine::with(['brand', 'category', 'unit'])->latest()->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Medicine::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'dosage_form' => ['required', 'string', 'max:100'],
            'strength' => ['required', 'string', 'max:100'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'barcode' => ['nullable', 'string', 'max:120'],
            'requires_prescription' => ['boolean'],
            'is_controlled' => ['boolean'],
            'mrp' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_online' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        return response()->json(Medicine::create($data), 201);
    }

    public function show(Medicine $medicine): JsonResponse
    {
        $this->authorize('view', $medicine);

        return response()->json($medicine->load(['brand', 'category', 'unit']));
    }

    public function update(Request $request, Medicine $medicine): JsonResponse
    {
        $this->authorize('update', $medicine);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'dosage_form' => ['sometimes', 'string', 'max:100'],
            'strength' => ['sometimes', 'string', 'max:100'],
            'unit_id' => ['sometimes', 'integer', 'exists:units,id'],
            'barcode' => ['nullable', 'string', 'max:120'],
            'requires_prescription' => ['boolean'],
            'is_controlled' => ['boolean'],
            'mrp' => ['sometimes', 'numeric', 'min:0'],
            'selling_price' => ['sometimes', 'numeric', 'min:0'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_online' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $medicine->update($data);

        return response()->json($medicine->fresh()->load(['brand', 'category', 'unit']));
    }

    public function destroy(Medicine $medicine): JsonResponse
    {
        $this->authorize('delete', $medicine);

        $medicine->delete();

        return response()->json(['message' => 'Medicine deleted successfully.']);
    }
}
