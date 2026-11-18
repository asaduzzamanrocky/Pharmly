<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Purchase orders to suppliers. Admin and Manager change them; the pharmacy team can look. */
class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $orders)
    {
        $this->middleware('auth:sanctum');
    }

    /** The shape the admin pages use for one order. */
    public static function present(PurchaseOrder $o): array
    {
        $o->loadMissing(['supplier:id,name', 'items.medicine', 'creator:id,name']);

        return [
            'id' => $o->id,
            'po_no' => $o->po_no,
            'status' => $o->status,
            'supplier' => ['id' => $o->supplier->id, 'name' => $o->supplier->name],
            'order_date' => $o->order_date->toDateString(),
            'expected_date' => $o->expected_date?->toDateString(),
            'total' => $o->total,
            'notes' => $o->notes,
            'created_by' => $o->creator?->name,
            'sent_at' => $o->sent_at?->toIso8601String(),
            'items' => $o->items->map(fn (PurchaseOrderItem $i) => [
                'id' => $i->id,
                'medicine' => [
                    'id' => $i->medicine->id, 'name' => $i->medicine->name, 'strength' => $i->medicine->strength,
                    'dosage_form' => $i->medicine->dosage_form, 'units_per_strip' => (int) $i->medicine->units_per_strip,
                    'strips_per_box' => (int) $i->medicine->strips_per_box,
                ],
                'purchase_unit' => $i->purchase_unit,
                'unit_size' => $i->unit_size,
                'quantity' => $i->quantity,
                'base_qty' => $i->base_qty,
                'pack_cost' => $i->pack_cost,
                'unit_cost' => $i->unit_cost,
                'line_total' => $i->line_total,
                'received_base_qty' => $i->received_base_qty,
                'remaining_base_qty' => $i->remaining_base_qty,
            ])->values()->all(),
        ];
    }

    private function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.purchase_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.pack_cost' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ];
    }

    /** GET /api/purchase-orders?search=&status=&supplier_id=&page= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:draft,sent,partially_received,received,cancelled'],
            'supplier_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = PurchaseOrder::query()->with('supplier:id,name')->withCount('items')
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['supplier_id'] ?? null, fn ($q, $s) => $q->where('supplier_id', $s));

        if ($search = trim($f['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('po_no', 'like', $like)->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)));
        }

        $page = $query->latest('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (PurchaseOrder $o) => [
            'id' => $o->id, 'po_no' => $o->po_no, 'status' => $o->status, 'supplier' => $o->supplier->name,
            'order_date' => $o->order_date->toDateString(), 'expected_date' => $o->expected_date?->toDateString(),
            'total' => $o->total, 'items_count' => $o->items_count,
        ]);

        return response()->json($page);
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('view', $purchaseOrder);

        return response()->json(self::present($purchaseOrder));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', PurchaseOrder::class);
        $data = $request->validate($this->rules());

        return response()->json(self::present($this->orders->create($request->user(), $data)->fresh()), 201);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('manage', PurchaseOrder::class);
        $data = $request->validate($this->rules());

        return response()->json(self::present($this->orders->update($purchaseOrder, $data)->fresh()));
    }

    public function send(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('manage', PurchaseOrder::class);

        return response()->json(self::present($this->orders->send($purchaseOrder)->fresh()));
    }

    public function cancel(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('manage', PurchaseOrder::class);

        return response()->json(self::present($this->orders->cancel($purchaseOrder)->fresh()));
    }
}
