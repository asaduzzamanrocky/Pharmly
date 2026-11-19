<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\MedicineRequest;
use App\Services\MedicineRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Request this medicine": a customer with a verified phone asks for a medicine the shop does not have.
 * No stock is reserved and no payment is taken. Controlled medicines cannot be requested.
 */
class MedicineRequestController extends Controller
{
    public function __construct(private MedicineRequestService $requests) {}

    private function present(MedicineRequest $r): array
    {
        return [
            'id' => $r->id,
            'medicine_id' => $r->medicine_id,
            'name' => $r->displayName(),
            'strength' => $r->strength,
            'dosage_form' => $r->dosage_form,
            'quantity' => $r->quantity,
            'note' => $r->note,
            'status' => $r->status,
            'requested_at' => $r->created_at->toIso8601String(),
            'available_at' => $r->available_at?->toIso8601String(),
        ];
    }

    /** GET /api/store/requests - the customer's own requests. */
    public function index(Request $request): JsonResponse
    {
        $rows = MedicineRequest::query()->with('medicine:id,name')->where('store_account_id', $request->user()->id)->latest('id')->limit(100)->get();

        return response()->json($rows->map(fn ($r) => $this->present($r))->values());
    }

    /** POST /api/store/requests {medicine_id | name, strength?, dosage_form?, quantity?, note?} (verified phone; rate limited) */
    public function store(Request $request): JsonResponse
    {
        $account = $request->user();

        if (! $account->isVerified()) {
            return response()->json(['message' => __('Please verify your phone number before requesting a medicine.'), 'code' => 'phone_not_verified'], 403);
        }

        $data = $request->validate([
            'medicine_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:255', 'required_without:medicine_id'],
            'strength' => ['nullable', 'string', 'max:100'],
            'dosage_form' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $r = $this->requests->create($account, $data, $request->ip());

        return response()->json($this->present($r->load('medicine:id,name')), 201);
    }

    /** POST /api/store/requests/{id}/cancel - only the customer's own, and only while it is open. */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $r = MedicineRequest::query()->where('store_account_id', $request->user()->id)->findOrFail($id);
        abort_unless(in_array($r->status, MedicineRequest::OPEN, true), 422, 'This request is already closed.');
        $r->update(['status' => MedicineRequest::CANCELLED, 'closed_at' => now()]);

        return response()->json($this->present($r->load('medicine:id,name')));
    }
}
