<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sales list, invoice view and receipt reprint data. Sales are created at the POS. */
class SaleController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/sales?search=&from=&to=&status=&page= (search: invoice no, customer phone or name) */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Sale::class);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'in:completed,partially_returned,returned'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tz = config('app.shop_timezone');
        $query = Sale::query()
            ->with(['customer:id,name,phone', 'user:id,name', 'payments:id,sale_id,method'])
            ->withCount('items')
            ->withSum('returns as refunded_total', 'refund_total')
            ->when(app(BranchContext::class)->id(), fn ($q, $b) => $q->where('sales.branch_id', $b))   // a branch sees its own sales
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d, $tz)->endOfDay()->utc()))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s));

        if ($search = trim($data['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $phone = '%'.str_replace(['%', '_', '\\'], '', Customer::phoneSearchTerm($search)).'%';
            $query->where(fn (Builder $q) => $q->where('invoice_no', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', $phone)->orWhere('name', 'like', $like)));
        }

        $page = $query->latest('id')->paginate((int) ($data['per_page'] ?? 15))->withQueryString();

        $page->getCollection()->transform(fn (Sale $s) => [
            'id' => $s->id,
            'invoice_no' => $s->invoice_no,
            'created_at' => $s->created_at->toIso8601String(),
            'status' => $s->status,
            'total' => $s->total,
            'refunded_total' => number_format((float) $s->refunded_total, 2, '.', ''),
            'items_count' => $s->items_count,
            'customer' => $s->customer ? ['id' => $s->customer->id, 'name' => $s->customer->name, 'phone' => $s->customer->phone] : null,
            'cashier' => $s->user?->name,
            'payment_methods' => $s->payments->pluck('method')->unique()->values()->all(),
        ]);

        return response()->json($page);
    }

    /** GET /api/sales/{id} - everything needed to show the invoice, reprint the receipt or start a return. */
    public function show(Sale $sale): JsonResponse
    {
        $this->authorize('view', $sale);

        $sale->load([
            'customer', 'user:id,name',
            'items.medicine.unit', 'items.batch:id,batch_no,expiry_date',
            'payments.refunds',
            'returns' => fn ($q) => $q->latest('id'),
            'returns.user:id,name', 'returns.refunds', 'returns.items.medicine:id,name,strength', 'returns.items.batch:id,batch_no',
        ]);

        // One line per cart line (a line can come from several batches).
        $lines = $sale->items->groupBy('line_no')->map(function ($rows, $lineNo) {
            /** @var SaleItem $first */
            $first = $rows->first();
            $m = $first->medicine;
            $base = $rows->sum('base_qty');
            $returned = $rows->sum('returned_qty');

            return [
                'line_no' => (int) $lineNo,
                'medicine' => [
                    'id' => $m->id, 'name' => $m->name, 'strength' => $m->strength, 'dosage_form' => $m->dosage_form,
                    'unit' => $m->unit ? ['name' => $m->unit->name] : null,
                    'units_per_strip' => $m->units_per_strip, 'strips_per_box' => $m->strips_per_box,
                ],
                'sale_unit' => $first->sale_unit,
                'unit_size' => $first->unit_size,
                'base_qty' => $base,
                'returned_base_qty' => $returned,
                'remaining_base_qty' => $base - $returned,
                'unit_price' => $first->unit_price,
                'line_total' => number_format($rows->sum(fn ($r) => (float) $r->line_total), 2, '.', ''),
                'tax_amount' => number_format($rows->sum(fn ($r) => (float) $r->tax_amount), 2, '.', ''),
                'batches' => $rows->map(fn ($r) => ['batch_no' => $r->batch->batch_no, 'base_qty' => $r->base_qty, 'returned_qty' => $r->returned_qty])->values()->all(),
            ];
        })->values();

        return response()->json([
            'id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'created_at' => $sale->created_at->toIso8601String(),
            'status' => $sale->status,
            'prices_include_vat' => (bool) $sale->prices_include_vat,
            'subtotal' => $sale->subtotal,
            'tax_total' => $sale->tax_total,
            'discount' => $sale->discount,
            'discount_percent' => $sale->discount_percent,
            'total' => $sale->total,
            'amount_paid' => $sale->amount_paid,
            'change_given' => $sale->change_given,
            'customer' => $sale->customer,
            'cashier' => $sale->user?->name,
            // Same shape the POS returns, so a receipt can be reprinted from it.
            'items' => $sale->items,
            'lines' => $lines,
            'payments' => $sale->payments->map(fn ($p) => [
                'id' => $p->id, 'method' => $p->method, 'amount' => $p->amount, 'reference' => $p->reference,
                'refunded' => number_format((float) $p->refunds->sum('amount'), 2, '.', ''),
            ]),
            'returns' => $sale->returns->map(fn ($r) => [
                'id' => $r->id,
                'created_at' => $r->created_at->toIso8601String(),
                'user' => $r->user?->name,
                'reason' => $r->reason,
                'refund_total' => $r->refund_total,
                'refunds' => $r->refunds->map(fn ($f) => ['method' => $f->method, 'amount' => $f->amount]),
                'items' => $r->items->map(fn ($i) => [
                    'medicine' => $i->medicine->name.' '.$i->medicine->strength,
                    'batch_no' => $i->batch->batch_no,
                    'base_qty' => $i->base_qty,
                    'refund_amount' => $i->refund_amount,
                ]),
            ]),
        ]);
    }
}
