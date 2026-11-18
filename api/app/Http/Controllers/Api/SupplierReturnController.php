<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupplierReturn;
use App\Services\SupplierReturnService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Purchase returns: stock sent back to a supplier from a batch. */
class SupplierReturnController extends Controller
{
    public function __construct(private SupplierReturnService $returns)
    {
        $this->middleware('auth:sanctum');
    }

    private function present(SupplierReturn $r): array
    {
        $r->loadMissing(['supplier:id,name', 'batch:id,batch_no,expiry_date', 'medicine', 'user:id,name']);

        return [
            'id' => $r->id,
            'return_no' => $r->return_no,
            'returned_at' => $r->returned_at->toIso8601String(),
            'supplier' => $r->supplier->name,
            'medicine' => [
                'id' => $r->medicine->id, 'name' => $r->medicine->name, 'strength' => $r->medicine->strength,
                'dosage_form' => $r->medicine->dosage_form, 'units_per_strip' => (int) $r->medicine->units_per_strip,
                'strips_per_box' => (int) $r->medicine->strips_per_box,
            ],
            'batch_no' => $r->batch->batch_no,
            'expiry_date' => $r->batch->expiry_date->toDateString(),
            'base_qty' => $r->base_qty,
            'unit_cost' => $r->unit_cost,
            'credit_amount' => $r->credit_amount,
            'reason' => $r->reason,
            'returned_by' => $r->user?->name,
        ];
    }

    /** GET /api/supplier-returns?search=&supplier_id= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SupplierReturn::class);

        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SupplierReturn::query()->with(['supplier:id,name', 'batch:id,batch_no,expiry_date', 'medicine', 'user:id,name'])
            ->when($f['supplier_id'] ?? null, fn ($q, $s) => $q->where('supplier_id', $s));

        if ($search = trim($f['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('return_no', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', $like))
                ->orWhereHas('batch', fn ($b) => $b->where('batch_no', 'like', $like)));
        }

        $page = $query->latest('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (SupplierReturn $r) => $this->present($r));

        return response()->json($page);
    }

    /** POST /api/supplier-returns {supplier_id, batch_id, purchase_unit, quantity, reason, credit_amount?} */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', SupplierReturn::class);

        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'purchase_unit' => ['required', 'in:unit,strip,box'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'credit_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        return response()->json($this->present($this->returns->create($request->user(), $data)), 201);
    }
}
