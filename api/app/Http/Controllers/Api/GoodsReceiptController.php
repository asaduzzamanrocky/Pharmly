<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Services\GoodsReceiptService;
use App\Services\PackReview;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Goods received from suppliers (purchases): list, view, and receive a delivery. */
class GoodsReceiptController extends Controller
{
    public function __construct(private GoodsReceiptService $receipts)
    {
        $this->middleware('auth:sanctum');
    }

    public static function present(GoodsReceipt $r): array
    {
        $r->loadMissing(['supplier:id,name', 'purchaseOrder:id,po_no', 'items.medicine', 'items.batch', 'creator:id,name']);

        return [
            'id' => $r->id,
            'grn_no' => $r->grn_no,
            'received_date' => $r->received_date->toDateString(),
            'supplier' => ['id' => $r->supplier->id, 'name' => $r->supplier->name],
            'purchase_order' => $r->purchaseOrder ? ['id' => $r->purchaseOrder->id, 'po_no' => $r->purchaseOrder->po_no] : null,
            'supplier_invoice_no' => $r->supplier_invoice_no,
            'total' => $r->total,
            'notes' => $r->notes,
            'created_by' => $r->creator?->name,
            'items' => $r->items->map(fn (GoodsReceiptItem $i) => [
                'id' => $i->id,
                'medicine' => [
                    'id' => $i->medicine->id, 'name' => $i->medicine->name, 'strength' => $i->medicine->strength,
                    'dosage_form' => $i->medicine->dosage_form, 'units_per_strip' => (int) $i->medicine->units_per_strip,
                    'strips_per_box' => (int) $i->medicine->strips_per_box,
                ],
                'batch_no' => $i->batch->batch_no,
                'expiry_date' => $i->batch->expiry_date->toDateString(),
                'base_qty' => $i->base_qty,
                'unit_cost' => $i->unit_cost,
                'line_total' => $i->line_total,
            ])->values()->all(),
        ];
    }

    /** GET /api/goods-receipts?search=&supplier_id=&from=&to= (search: GRN no, supplier invoice, supplier name) */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', GoodsReceipt::class);

        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = GoodsReceipt::query()->with(['supplier:id,name', 'purchaseOrder:id,po_no'])->withCount('items')
            ->when($f['supplier_id'] ?? null, fn ($q, $s) => $q->where('supplier_id', $s))
            ->when(app(BranchContext::class)->id(), fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('received_date', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('received_date', '<=', $d));

        if ($search = trim($f['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('grn_no', 'like', $like)->orWhere('supplier_invoice_no', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)));
        }

        $page = $query->latest('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (GoodsReceipt $r) => [
            'id' => $r->id, 'grn_no' => $r->grn_no, 'received_date' => $r->received_date->toDateString(),
            'supplier' => $r->supplier->name, 'purchase_order' => $r->purchaseOrder?->po_no,
            'supplier_invoice_no' => $r->supplier_invoice_no, 'total' => $r->total, 'items_count' => $r->items_count,
        ]);

        return response()->json($page);
    }

    public function show(GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('view', $goodsReceipt);

        return response()->json(self::present($goodsReceipt));
    }

    /**
     * POST /api/goods-receipts/pack-check {medicine_ids: []} - which of these medicines must have their pack size confirmed before they are
     * received: units per strip and strips per box as they are now, and whether stock already exists (with how it reads now).
     */
    public function packCheck(Request $request, PackReview $packs): JsonResponse
    {
        $this->authorize('manage', GoodsReceipt::class);
        $data = $request->validate(['medicine_ids' => ['required', 'array', 'min:1', 'max:200'], 'medicine_ids.*' => ['integer']]);

        $rows = Medicine::query()->whereIn('id', $data['medicine_ids'])->whereNotNull('pack_review')->get()->map(fn (Medicine $m) => $packs->questionFor($m))->values();

        return response()->json(['needs_confirmation' => $rows]);
    }

    /** POST /api/goods-receipts - receive a delivery (creates the batches). */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', GoodsReceipt::class);

        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'received_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Batch::today()],
            'supplier_invoice_no' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.purchase_order_item_id' => ['nullable', 'integer'],
            'items.*.batch_no' => ['required', 'string', 'max:100'],
            'items.*.mfg_date' => ['nullable', 'date'],
            // Expired goods are never received: "after today" in the shop's timezone (Asia/Dhaka).
            'items.*.expiry_date' => ['required', 'date', 'after:'.Batch::today(), 'after:items.*.mfg_date'],
            'items.*.purchase_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.pack_cost' => ['required', 'numeric', 'min:0', 'max:10000000'],
            // Selling price per smallest unit (optional; the catalogue price is suggested). Above the catalogue MRP: Manager / Admin and a reason.
            'items.*.selling_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'items.*.price_override_reason' => ['nullable', 'string', 'max:200'],
            'items.*.set_current_price' => ['nullable', 'boolean'],
            // The answer to "how many units in a strip, how many strips in a box?" for a medicine whose pack size was never checked.
            'items.*.pack_confirm' => ['nullable', 'array'],
            'items.*.pack_confirm.units_per_strip' => ['required_with:items.*.pack_confirm', 'integer', 'min:1', 'max:100000'],
            'items.*.pack_confirm.strips_per_box' => ['required_with:items.*.pack_confirm', 'integer', 'min:1', 'max:100000'],
            'items.*.pack_confirm.confirm_stock_change' => ['nullable', 'boolean'],
        ]);

        return response()->json(self::present($this->receipts->receive($request->user(), $data)->fresh()), 201);
    }
}
