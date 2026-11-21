<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Sale;
use App\Services\PosSearchService;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function __construct(
        private PosSearchService $search,
        private SaleService $sales,
    ) {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/pos/suggested - stocked medicines sold most often lately (what the POS shows before anything is typed). */
    public function suggested(): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);

        return response()->json(['data' => $this->search->suggested(12)]);
    }

    /** GET /api/pos/search?q=napa&limit=20 */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);

        $data = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json([
            'data' => $this->search->search($data['q'], (int) ($data['limit'] ?? 20)),
        ]);
    }

    /** GET /api/pos/medicines/{medicine}/alternatives */
    public function alternatives(Medicine $medicine): JsonResponse
    {
        $this->authorize('view', $medicine);

        return response()->json($this->search->alternatives($medicine));
    }

    /** POST /api/pos/sales */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Sale::class);

        // Same phone format as the customers list: 017-1234 5678 and +8801712345678 are one number.
        $controlled = $request->input('controlled');
        if (is_array($controlled) && isset($controlled['patient_phone'])) {
            $controlled['patient_phone'] = Customer::normalizePhone($controlled['patient_phone']);
            $request->merge(['controlled' => $controlled]);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.sale_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.pharmacist_confirmed' => ['nullable', 'boolean'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            // A Manager or Admin may allow a sale on account over the customer's credit limit by giving a reason.
            'credit_override_reason' => ['nullable', 'string', 'max:255'],
            // Required when the cart holds a controlled medicine (checked in SaleService).
            'controlled' => ['nullable', 'array'],
            'controlled.patient_name' => ['nullable', 'string', 'max:255'],
            'controlled.patient_phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'controlled.doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            // A bill discount as an amount OR as a percentage, not both.
            'discount' => ['nullable', 'numeric', 'min:0', 'prohibits:discount_percent'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            // "due" = the part of the bill left on the customer's account (baki khata); needs a customer.
            'payments.*.method' => ['required', 'in:cash,card,bkash,nagad,due'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100', 'required_if:payments.*.method,card,bkash,nagad'],
        ]);

        return response()->json($this->sales->create($request->user(), $data), 201);
    }
}
