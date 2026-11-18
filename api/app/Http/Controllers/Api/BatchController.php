<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Medicine;
use App\Services\StockService;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function __construct(private StockService $stock)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/batches?search=&status=active|expired|depleted&medicine_id=&page= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Batch::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,expired,depleted'],
            'medicine_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $today = Batch::today();
        $query = Batch::with('medicine.unit')
            ->when($filters['medicine_id'] ?? null, fn ($q, $id) => $q->where('medicine_id', $id));

        if ($search = trim($filters['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('batch_no', 'like', $like)
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)));
        }

        match ($filters['status'] ?? null) {
            'depleted' => $query->where('qty_available', '<=', 0),
            'expired' => $query->where('qty_available', '>', 0)->whereDate('expiry_date', '<', $today),
            'active' => $query->where('qty_available', '>', 0)->whereDate('expiry_date', '>=', $today),
            default => null,
        };

        return response()->json(
            $query->orderBy('expiry_date')->orderBy('id')->paginate((int) ($filters['per_page'] ?? 15))->withQueryString()
        );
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
                Rule::unique('batches')->where('medicine_id', $request->input('medicine_id'))->where('branch_id', app(BranchContext::class)->idOrMain()),
            ],
            'mfg_date' => ['nullable', 'date'],
            // "after today" in the shop's own timezone (Asia/Dhaka).
            'expiry_date' => ['required', 'date', 'after:'.Batch::today(), 'after:mfg_date'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'qty' => ['required', 'integer', 'min:1', 'max:10000000'],
        ]);

        $batch = $this->stock->receive(Medicine::findOrFail($data['medicine_id']), $data, $request->user());

        return response()->json($batch, 201);
    }

    /**
     * POST /api/batches/{batch}/write-off - remove what is left of an expired batch.
     * Writes an expiry_write_off movement; the stock is never edited directly.
     */
    public function writeOff(Request $request, Batch $batch): JsonResponse
    {
        $this->authorize('writeOff', $batch);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        if ($batch->status !== 'expired') {
            return response()->json(['message' => 'Only an expired batch with stock left can be written off.'], 422);
        }

        $this->stock->writeOffExpired($batch, $request->user(), $data['reason'] ?? null);

        return response()->json($batch->fresh()->load('medicine.unit'));
    }
}
