<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicineRequest;
use App\Services\MedicineRequestService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Staff side of medicine requests (Admin, Manager, Pharmacist). */
class MedicineRequestController extends Controller
{
    public function __construct(private MedicineRequestService $requests)
    {
        $this->middleware('auth:sanctum');
    }

    private function present(MedicineRequest $r): array
    {
        $r->loadMissing(['medicine:id,name,strength', 'assignee:id,name']);

        return [
            'id' => $r->id,
            'medicine_id' => $r->medicine_id,
            'name' => $r->medicine ? trim($r->medicine->name.' '.$r->medicine->strength) : (string) $r->free_name,
            'in_catalogue' => $r->medicine_id !== null,
            'strength' => $r->strength,
            'dosage_form' => $r->dosage_form,
            'quantity' => $r->quantity,
            'customer' => ['name' => $r->customer_name, 'phone' => $r->phone],
            'note' => $r->note,
            'staff_note' => $r->staff_note,
            'status' => $r->status,
            'assigned_to' => $r->assignee ? ['id' => $r->assignee->id, 'name' => $r->assignee->name] : null,
            'requested_at' => $r->created_at->toIso8601String(),
            'contacted_at' => $r->contacted_at?->toIso8601String(),
            'available_at' => $r->available_at?->toIso8601String(),
            'notified_at' => $r->notified_at?->toIso8601String(),
            'fulfilled_at' => $r->fulfilled_at?->toIso8601String(),
        ];
    }

    /** GET /api/medicine-requests?status=&medicine_id=&search=&from=&to= (dates are the shop's days) */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MedicineRequest::class);
        $data = $request->validate([
            'status' => ['nullable', Rule::in(MedicineRequest::STATUSES)],
            'medicine_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tz = config('app.shop_timezone');

        $q = MedicineRequest::query()->with(['medicine:id,name,strength', 'assignee:id,name'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['medicine_id'] ?? null, fn ($q, $id) => $q->where('medicine_id', $id))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d, $tz)->endOfDay()->utc()));

        if ($search = trim($data['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $q->where(fn (Builder $w) => $w->where('free_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('customer_name', 'like', $like)
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', $like)));
        }

        $page = $q->latest('id')->paginate((int) ($data['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (MedicineRequest $r) => $this->present($r));

        return response()->json($page);
    }

    /** GET /api/medicine-requests/summary - open counts per status and the most requested missing medicines. */
    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', MedicineRequest::class);
        $counts = MedicineRequest::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        return response()->json([
            'counts' => collect(MedicineRequest::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
            'demand' => $this->requests->demand(10),
        ]);
    }

    /** PUT /api/medicine-requests/{id} {status?, assigned_to?, staff_note?} */
    public function update(Request $request, MedicineRequest $medicineRequest): JsonResponse
    {
        $this->authorize('update', $medicineRequest);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(MedicineRequest::STATUSES)],
            'assigned_to' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'staff_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        return response()->json($this->present($this->requests->update($medicineRequest, $data, $request->user())));
    }

    /** POST /api/medicine-requests/{id}/notify - "it is available" SMS through MessageProvider (fake driver by default). */
    public function notify(Request $request, MedicineRequest $medicineRequest): JsonResponse
    {
        $this->authorize('update', $medicineRequest);

        return response()->json($this->present($this->requests->notify($medicineRequest, $request->user())));
    }
}
