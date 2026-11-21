<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Medicine;
use App\Services\PackReview;
use App\Services\PriceRules;
use App\Services\StockService;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    public function store(Request $request, PackReview $packs): JsonResponse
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
            // The price this stock will be sold at, per smallest unit (the catalogue price is suggested). Above the catalogue MRP: Manager / Admin and a reason.
            'selling_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'price_override_reason' => ['nullable', 'string', 'max:200'],
            'set_current_price' => ['nullable', 'boolean'],
            'qty' => ['required', 'integer', 'min:1', 'max:10000000'],
            // The answer to "how many units in a strip, how many strips in a box?" for a medicine whose pack size was never checked.
            'pack_confirm' => ['nullable', 'array'],
            'pack_confirm.units_per_strip' => ['required_with:pack_confirm', 'integer', 'min:1', 'max:100000'],
            'pack_confirm.strips_per_box' => ['required_with:pack_confirm', 'integer', 'min:1', 'max:100000'],
            'pack_confirm.confirm_stock_change' => ['nullable', 'boolean'],
        ]);

        // Same rule as goods receipt, in one transaction with the batch: confirm or correct the pack size first, then save the batch.
        $batch = DB::transaction(function () use ($data, $request, $packs) {
            $medicine = Medicine::findOrFail($data['medicine_id']);
            $packs->resolveAtReceipt($medicine, $data['pack_confirm'] ?? null, $request->user(), '', 'receive stock');
            $price = app(PriceRules::class)->apply($medicine, $data, $request->user());

            return $this->stock->receive($medicine, array_merge($data, ['selling_price' => $price['selling_price'] ?? $medicine->selling_price, 'mrp' => $price['mrp']]), $request->user());
        });

        return response()->json($batch, 201);
    }

    /**
     * POST /api/batches/pack-check {medicine_ids: []} - which of these medicines must have their pack size confirmed before stock is added
     * (the Receive Stock screen and positive stock adjustments ask this first). Same answer as /goods-receipts/pack-check.
     */
    public function packCheck(Request $request, PackReview $packs): JsonResponse
    {
        $this->authorize('create', Batch::class);
        $data = $request->validate(['medicine_ids' => ['required', 'array', 'min:1', 'max:200'], 'medicine_ids.*' => ['integer']]);

        return response()->json(['needs_confirmation' => Medicine::query()->whereIn('id', $data['medicine_ids'])->whereNotNull('pack_review')->get()->map(fn (Medicine $m) => $packs->questionFor($m))->values()]);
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
            return response()->json(['message' => __('Only an expired batch with stock left can be written off.')], 422);
        }

        $this->stock->writeOffExpired($batch, $request->user(), $data['reason'] ?? null);

        return response()->json($batch->fresh()->load('medicine.unit'));
    }
}
