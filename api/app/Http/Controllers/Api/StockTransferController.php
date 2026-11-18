<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Services\StockTransferService;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Stock transfers between branches: request, approve (source branch's Manager or an Admin), reject. */
class StockTransferController extends Controller
{
    public function __construct(private StockTransferService $transfers, private BranchContext $context)
    {
        $this->middleware('auth:sanctum');
    }

    private function allowed(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager', 'Pharmacist']), 403, 'You cannot use stock transfers.');
    }

    private function present(StockTransfer $t, $user): array
    {
        $t->loadMissing(['from:id,name', 'to:id,name', 'requester:id,name', 'decider:id,name', 'items.medicine', 'items.batch']);

        return [
            'id' => $t->id, 'transfer_no' => $t->transfer_no, 'status' => $t->status,
            'from' => ['id' => $t->from->id, 'name' => $t->from->name], 'to' => ['id' => $t->to->id, 'name' => $t->to->name],
            'note' => $t->note, 'requested_by' => $t->requester?->name, 'requested_at' => $t->created_at->toIso8601String(),
            'decided_by' => $t->decider?->name, 'decided_at' => $t->decided_at?->toIso8601String(), 'decision_note' => $t->decision_note,
            'can_decide' => $t->status === StockTransfer::PENDING && $this->transfers->canApprove($user, $t),
            'items' => $t->items->map(fn (StockTransferItem $i) => [
                'id' => $i->id,
                'medicine' => ['id' => $i->medicine->id, 'name' => $i->medicine->name, 'strength' => $i->medicine->strength, 'dosage_form' => $i->medicine->dosage_form,
                    'units_per_strip' => (int) $i->medicine->units_per_strip, 'strips_per_box' => (int) $i->medicine->strips_per_box],
                'batch_no' => $i->batch->batch_no, 'expiry_date' => $i->batch->expiry_date->toDateString(), 'base_qty' => $i->base_qty,
            ])->values()->all(),
        ];
    }

    /** GET /api/stock-transfers?status= - the ones that involve the caller's branch (an Admin sees all). */
    public function index(Request $request): JsonResponse
    {
        $this->allowed($request);
        $f = $request->validate(['status' => ['nullable', 'in:pending,completed,rejected'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        $branch = $this->context->id();
        $page = StockTransfer::query()->with(['from:id,name', 'to:id,name', 'requester:id,name', 'decider:id,name', 'items.medicine', 'items.batch'])
            ->when($branch, fn ($q) => $q->where(fn ($w) => $w->where('from_branch_id', $branch)->orWhere('to_branch_id', $branch)))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (StockTransfer $t) => $this->present($t, $request->user()));

        return response()->json($page);
    }

    public function store(Request $request): JsonResponse
    {
        $this->allowed($request);
        $data = $request->validate([
            'from_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.batch_id' => ['required', 'integer'],
            'items.*.purchase_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
        ]);

        return response()->json($this->present($this->transfers->request($request->user(), $data), $request->user()), 201);
    }

    public function approve(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $this->allowed($request);
        abort_unless($this->transfers->canApprove($request->user(), $stockTransfer), 403, 'Only the sending branch\'s Manager or an Admin can approve this transfer.');

        return response()->json($this->present($this->transfers->approve($stockTransfer, $request->user())->fresh(), $request->user()));
    }

    public function reject(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        $this->allowed($request);
        abort_unless($this->transfers->canApprove($request->user(), $stockTransfer) || $stockTransfer->requested_by === $request->user()->id, 403, 'You cannot reject this transfer.');
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return response()->json($this->present($this->transfers->reject($stockTransfer, $request->user(), $data['reason'])->fresh(), $request->user()));
    }
}
