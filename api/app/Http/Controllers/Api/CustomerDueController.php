<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerDue;
use App\Services\CustomerDueService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Customer credit (baki khata): who owes what, the ledger, and taking part payments. */
class CustomerDueController extends Controller
{
    public function __construct(private CustomerDueService $dues)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/customer-dues?search=&owed=0|1 (default: only customers who owe) */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CustomerDue::class);

        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'owed' => ['nullable', 'boolean']]);
        $rows = $this->dues->dues($f['search'] ?? null, (bool) ($f['owed'] ?? true));

        return response()->json([
            'total_owed' => Money::fromPaisa(array_sum(array_map(fn ($r) => max(0, Money::toPaisa($r['balance'])), $rows))),
            'data' => $rows,
        ]);
    }

    /** GET /api/customers/{customer}/dues - balance and the full ledger. */
    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('viewAny', CustomerDue::class);

        return response()->json([
            'customer' => ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone],
            'balance' => Money::fromPaisa($this->dues->balance($customer->id)),
            'entries' => $this->dues->ledger($customer->id),
        ]);
    }

    /** POST /api/customers/{customer}/due-payments {amount, method: cash|card|bkash|nagad, reference, note} */
    public function pay(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('collect', CustomerDue::class);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'method' => ['required', 'in:cash,card,bkash,nagad'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->dues->collect($request->user(), $customer, $data);

        return response()->json([
            'balance' => Money::fromPaisa($this->dues->balance($customer->id)),
            'entries' => $this->dues->ledger($customer->id),
        ], 201);
    }
}
