<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Services\PackReview;
use App\Services\StockService;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock corrections (damage, theft, a miscount, stock found). Stock is never edited directly: an adjustment is a movement
 * of type `adjustment` with a reason, and it is written to the audit log. Admin and Manager only.
 */
class StockAdjustmentController extends Controller
{
    public function __construct(private StockService $stock)
    {
        $this->middleware('auth:sanctum');
    }

    private function allowed(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager']), 403, 'Only a Manager or Admin can adjust stock.');
    }

    /** GET /api/stock-adjustments */
    public function index(Request $request): JsonResponse
    {
        $this->allowed($request);

        $page = StockMovement::query()->where('type', StockMovement::ADJUSTMENT)->with(['batch:id,batch_no,expiry_date', 'user:id,name'])
            ->when(app(BranchContext::class)->id(), fn ($q, $b) => $q->where('stock_movements.branch_id', $b))
            ->latest('id')->paginate(15);

        $medicines = Medicine::whereIn('id', $page->getCollection()->pluck('medicine_id'))->get()->keyBy('id');
        $page->getCollection()->transform(fn (StockMovement $m) => [
            'id' => $m->id, 'at' => $m->created_at->toIso8601String(), 'quantity' => $m->quantity, 'reason' => $m->reason, 'by' => $m->user?->name,
            'batch_no' => $m->batch?->batch_no, 'expiry_date' => $m->batch?->expiry_date?->toDateString(),
            'medicine' => ['id' => $m->medicine_id, 'name' => $medicines[$m->medicine_id]->name ?? '?', 'strength' => $medicines[$m->medicine_id]->strength ?? '',
                'units_per_strip' => (int) ($medicines[$m->medicine_id]->units_per_strip ?? 1), 'strips_per_box' => (int) ($medicines[$m->medicine_id]->strips_per_box ?? 1)],
        ]);

        return response()->json($page);
    }

    /** POST /api/stock-adjustments {batch_id, direction: increase|decrease, purchase_unit, quantity, reason} */
    public function store(Request $request, PackReview $packs): JsonResponse
    {
        $this->allowed($request);

        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'direction' => ['required', 'in:increase,decrease'],
            'purchase_unit' => ['required', 'in:unit,strip,box'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'pack_confirm' => ['nullable', 'array'],
            'pack_confirm.units_per_strip' => ['required_with:pack_confirm', 'integer', 'min:1', 'max:100000'],
            'pack_confirm.strips_per_box' => ['required_with:pack_confirm', 'integer', 'min:1', 'max:100000'],
            'pack_confirm.confirm_stock_change' => ['nullable', 'boolean'],
        ]);

        $batch = Batch::findOrFail($data['batch_id']);        // only a batch of the branch being worked in

        // Adding stock (an increase) asks the pack-size question first, like goods receipt: the quantity is entered in strips or boxes.
        // Taking stock away (a decrease) never asks. One transaction with the movement.
        $movement = DB::transaction(function () use ($batch, $data, $request, $packs) {
            $medicine = Medicine::findOrFail($batch->medicine_id);
            if ($data['direction'] === 'increase') {
                $packs->resolveAtReceipt($medicine, $data['pack_confirm'] ?? null, $request->user(), '', 'stock adjustment');
            }
            $size = $medicine->saleUnitSizes()[$data['purchase_unit']] ?? null;
            if ($size === null) {
                throw ValidationException::withMessages(['purchase_unit' => __('That medicine is not packed that way.')]);
            }

            $signed = ($data['direction'] === 'decrease' ? -1 : 1) * $size * (int) $data['quantity'];

            return $this->stock->adjust($batch, $signed, $request->user(), $data['reason']);
        });

        return response()->json(['id' => $movement->id, 'quantity' => $movement->quantity, 'batch_qty_available' => $batch->fresh()->qty_available], 201);
    }
}
