<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use App\Models\Sale;
use App\Services\PosSearchService;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function __construct(
        private PosSearchService $search,
        private SaleService $sales,
    ) {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/pos/search?q=napa&limit=20 */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);

        $data = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json([
            'data' => $this->search->search($data['q'], (int) ($data['limit'] ?? 20)),
        ]);
    }

    /** GET /api/pos/medicines/{medicine}/alternatives */
    public function alternatives(Medicine $medicine): JsonResponse
    {
        $this->authorize('view', $medicine);

        return response()->json($this->search->alternatives($medicine));
    }

    /** POST /api/pos/sales */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Sale::class);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.sale_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.pharmacist_confirmed' => ['nullable', 'boolean'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,card,bkash,nagad'],
            'amount_paid' => ['required', 'numeric', 'min:0'],
        ]);

        return response()->json($this->sales->create($request->user(), $data), 201);
    }
}
