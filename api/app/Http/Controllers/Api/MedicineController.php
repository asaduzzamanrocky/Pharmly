<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicineController extends Controller
{
    use ListsResources;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);

        $filters = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'requires_prescription' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $query = Medicine::with(['brand', 'category', 'unit', 'generic'])
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['brand_id'] ?? null, fn ($q, $id) => $q->where('brand_id', $id))
            ->when(array_key_exists('requires_prescription', $filters) && $filters['requires_prescription'] !== null,
                fn ($q) => $q->where('requires_prescription', $request->boolean('requires_prescription')))
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null,
                fn ($q) => $q->where('is_active', $request->boolean('is_active')));

        return $this->listResponse($query, $request, ['name', 'generic_name', 'barcode', 'strength']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Medicine::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'generic_id' => ['nullable', 'integer', 'exists:generics,id'],
            'units_per_strip' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'strips_per_box' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'dosage_form' => ['required', 'string', 'max:100'],
            'strength' => ['required', 'string', 'max:100'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'barcode' => ['nullable', 'string', 'max:120', 'unique:medicines,barcode'],
            'requires_prescription' => ['boolean'],
            'is_controlled' => ['boolean'],
            'mrp' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_online' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $data = array_filter($data, fn ($v, $k) => ! (in_array($k, ['units_per_strip', 'strips_per_box'], true) && $v === null), ARRAY_FILTER_USE_BOTH);

        $data = $this->linkGeneric($data);

        return response()->json(Medicine::create($data)->fresh()->load(['brand', 'category', 'unit', 'generic']), 201);
    }

    public function show(Medicine $medicine): JsonResponse
    {
        $this->authorize('view', $medicine);

        return response()->json($medicine->load(['brand', 'category', 'unit', 'generic']));
    }

    public function update(Request $request, Medicine $medicine): JsonResponse
    {
        $this->authorize('update', $medicine);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'generic_id' => ['nullable', 'integer', 'exists:generics,id'],
            'units_per_strip' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'strips_per_box' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'dosage_form' => ['sometimes', 'string', 'max:100'],
            'strength' => ['sometimes', 'string', 'max:100'],
            'unit_id' => ['sometimes', 'integer', 'exists:units,id'],
            'barcode' => ['nullable', 'string', 'max:120', 'unique:medicines,barcode,'.$medicine->id],
            'requires_prescription' => ['boolean'],
            'is_controlled' => ['boolean'],
            'mrp' => ['sometimes', 'numeric', 'min:0'],
            'selling_price' => ['sometimes', 'numeric', 'min:0'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_online' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $data = array_filter($data, fn ($v, $k) => ! (in_array($k, ['units_per_strip', 'strips_per_box'], true) && $v === null), ARRAY_FILTER_USE_BOTH);

        $data = $this->linkGeneric($data);

        $before = $medicine->only(['mrp', 'selling_price', 'tax_rate']);
        $medicine->update($data);

        $changed = array_filter(['mrp' => 1, 'selling_price' => 1, 'tax_rate' => 1], fn ($v, $k) => (float) $before[$k] !== (float) $medicine->fresh()->$k, ARRAY_FILTER_USE_BOTH);
        if ($changed) {
            app(AuditLogger::class)->record('medicine.price_changed', $request->user(), $medicine, "Price of {$medicine->name} changed", ['before' => $before, 'after' => $medicine->fresh()->only(['mrp', 'selling_price', 'tax_rate'])]);
        }

        return response()->json($medicine->fresh()->load(['brand', 'category', 'unit', 'generic']));
    }

    public function destroy(Medicine $medicine): JsonResponse
    {
        $this->authorize('delete', $medicine);

        $medicine->delete();

        return response()->json(['message' => 'Medicine deleted successfully.']);
    }

    /**
     * Keep generic_id in step with the typed generic name, so the medicine takes
     * part in "same generic" substitute lookups at the POS.
     */
    private function linkGeneric(array $data): array
    {
        if (! array_key_exists('generic_name', $data) || ! empty($data['generic_id'])) {
            return $data;
        }

        $name = trim((string) $data['generic_name']);
        $data['generic_name'] = $name !== '' ? $name : null;
        $data['generic_id'] = $name !== '' ? Generic::firstOrCreate(['name' => $name])->id : null;

        return $data;
    }
}
