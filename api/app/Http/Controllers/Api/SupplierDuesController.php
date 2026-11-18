<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\SupplierLedger;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What is owed to suppliers, their ledger, and recording payments to them. */
class SupplierDuesController extends Controller
{
    public function __construct(private SupplierLedger $ledger)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/supplier-dues?owed=1 - one row per supplier with activity. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SupplierPayment::class);

        $rows = $this->ledger->dues((bool) $request->boolean('owed'));

        return response()->json([
            'total_owed' => Money::fromPaisa(array_sum(array_map(fn ($r) => Money::toPaisa($r['balance']), array_filter($rows, fn ($r) => Money::toPaisa($r['balance']) > 0)))),
            'data' => $rows,
        ]);
    }

    /** GET /api/supplier-dues/{supplier} - the ledger with a running balance. */
    public function show(Supplier $supplier): JsonResponse
    {
        $this->authorize('viewAny', SupplierPayment::class);

        $t = $this->ledger->totals($supplier->id);

        return response()->json([
            'supplier' => ['id' => $supplier->id, 'name' => $supplier->name],
            'purchased' => Money::fromPaisa($t['purchased']),
            'credits' => Money::fromPaisa($t['credits']),
            'paid' => Money::fromPaisa($t['paid']),
            'balance' => Money::fromPaisa($t['balance']),
            'entries' => $this->ledger->ledger($supplier->id),
        ]);
    }

    /** POST /api/supplier-payments {supplier_id, amount, method: cash|bank|bkash|nagad, reference, paid_date, note} */
    public function pay(Request $request): JsonResponse
    {
        $this->authorize('manage', SupplierPayment::class);

        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'method' => ['required', 'in:cash,bank,bkash,nagad'],
            'reference' => ['nullable', 'string', 'max:100'],
            'paid_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Batch::today()],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $payment = $this->ledger->pay($request->user(), $data);

        return response()->json([
            'id' => $payment->id,
            'amount' => $payment->amount,
            'balance' => Money::fromPaisa($this->ledger->totals($payment->supplier_id)['balance']),
        ], 201);
    }
}
