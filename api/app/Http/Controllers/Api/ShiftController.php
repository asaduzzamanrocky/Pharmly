<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Services\AuditLogger;
use App\Services\ShiftService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function __construct(private ShiftService $shifts)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/shifts/current - the signed-in user's open shift with live figures, or null. */
    public function current(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CashShift::class);

        $shift = CashShift::openFor($request->user());

        return response()->json(['shift' => $shift ? $this->shifts->present($shift) : null]);
    }

    /** POST /api/shifts/open { "opening_cash": 500 } */
    public function open(Request $request): JsonResponse
    {
        $this->authorize('open', CashShift::class);

        $data = $request->validate(['opening_cash' => ['required', 'numeric', 'min:0', 'max:100000000']]);

        $shift = $this->shifts->open($request->user(), $data['opening_cash']);

        return response()->json($this->shifts->present($shift), 201);
    }

    /** POST /api/shifts/{shift}/close { "counted_cash": 695, "notes": "..." } */
    public function close(Request $request, CashShift $shift): JsonResponse
    {
        $this->authorize('close', $shift);

        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $closed = $this->shifts->close($shift, $data['counted_cash'], $data['notes'] ?? null);
        app(AuditLogger::class)->record('shift.closed', $request->user(), $closed, 'Cash register shift closed', ['expected_cash' => $closed->expected_cash, 'counted_cash' => $closed->counted_cash, 'difference' => $closed->difference]);

        return response()->json($this->shifts->present($closed));
    }

    /** GET /api/shifts - history. Managers see everyone's shifts, everyone else only their own. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CashShift::class);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'in:open,closed'],
            'user_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tz = config('app.shop_timezone');
        $user = $request->user();
        $sees = $user->hasAnyRole(['Admin', 'Manager']);

        $query = CashShift::query()->with('user:id,name')
            ->when(! $sees, fn ($q) => $q->where('user_id', $user->id))
            ->when($sees && ($data['user_id'] ?? null), fn ($q) => $q->where('user_id', $data['user_id']))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('opened_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('opened_at', '<=', Carbon::parse($d, $tz)->endOfDay()->utc()));

        $page = $query->orderByDesc('opened_at')->orderByDesc('id')->paginate((int) ($data['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (CashShift $s) => $this->shifts->present($s));

        return response()->json($page);
    }

    /** GET /api/shifts/{shift} */
    public function show(CashShift $shift): JsonResponse
    {
        $this->authorize('view', $shift);

        return response()->json($this->shifts->present($shift));
    }
}
