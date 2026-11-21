<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\CatalogueSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Catalogue search and "add a new medicine" for the screens that add stock (Admin, Manager, Pharmacist). */
class CatalogueController extends Controller
{
    public function __construct(private CatalogueSearch $catalogue)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/catalogue/search?q=&supplier_id=&limit= */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('create', Batch::class);
        $d = $request->validate(['q' => ['required', 'string', 'max:100'], 'supplier_id' => ['nullable', 'integer'], 'limit' => ['nullable', 'integer', 'min:1', 'max:30']]);

        return response()->json(['data' => $this->catalogue->search($d['q'], (int) ($d['limit'] ?? 15), $d['supplier_id'] ?? null)]);
    }

    /** GET /api/catalogue/similar?name=&strength= - close matches, to show before a new medicine is saved */
    public function similar(Request $request): JsonResponse
    {
        $this->authorize('create', Batch::class);
        $d = $request->validate(['name' => ['required', 'string', 'max:255'], 'strength' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->catalogue->similar($d['name'], $d['strength'] ?? null)]);
    }

    /** POST /api/catalogue/medicines - a medicine that is not in the catalogue. Close matches give 409 with the list until confirm_not_duplicate is sent. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Batch::class);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'generic_id' => ['nullable', 'integer', 'exists:generics,id'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'strength' => ['required', 'string', 'max:100'],
            'dosage_form' => ['required', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'units_per_strip' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'strips_per_box' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'mrp' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'requires_prescription' => ['nullable', 'boolean'],
            'confirm_not_duplicate' => ['nullable', 'boolean'],
        ]);
        $res = $this->catalogue->addNew($d, $request->user());
        if (isset($res['matches'])) {
            return response()->json(['message' => __('Similar medicines are already in the catalogue. Check them first.'), 'matches' => $res['matches']], 409);
        }

        return response()->json($res['medicine'], 201);
    }
}
