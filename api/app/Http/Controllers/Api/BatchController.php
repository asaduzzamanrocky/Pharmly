<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Medicine;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function __construct(private StockService $stock)
    {
        $this->middleware('auth:sanctum');
    }

    /**
     * POST /api/batches - receive stock for a medicine.
     * `qty` is in the smallest unit (tablets); the batch also writes a stock movement.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Batch::class);

        $data = $request->validate([
            'medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'batch_no' => [
                'required', 'string', 'max:100',
                Rule::unique('batches')->where('medicine_id', $request->input('medicine_id')),
            ],
            'mfg_date' => ['nullable', 'date'],
            'expiry_date' => ['required', 'date', 'after:today', 'after:mfg_date'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'qty' => ['required', 'integer', 'min:1', 'max:10000000'],
        ]);

        $batch = $this->stock->receive(Medicine::findOrFail($data['medicine_id']), $data, $request->user());

        return response()->json($batch, 201);
    }
}
