<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\ReturnService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleReturnController extends Controller
{
    public function __construct(private ReturnService $returns)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/sale-returns?search=&page= - every return, newest first (Admin, Manager). */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('return', Sale::class);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SaleReturn::query()->with(['sale:id,invoice_no', 'user:id,name', 'refunds']);

        if ($search = trim($data['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('reason', 'like', $like)
                ->orWhereHas('sale', fn ($s) => $s->where('invoice_no', 'like', $like)));
        }

        $page = $query->latest('id')->paginate((int) ($data['per_page'] ?? 15))->withQueryString();

        $page->getCollection()->transform(fn (SaleReturn $r) => [
            'id' => $r->id,
            'sale_id' => $r->sale_id,
            'invoice_no' => $r->sale?->invoice_no,
            'created_at' => $r->created_at->toIso8601String(),
            'user' => $r->user?->name,
            'reason' => $r->reason,
            'refund_total' => $r->refund_total,
            'refunds' => $r->refunds->map(fn ($f) => ['method' => $f->method, 'amount' => $f->amount]),
        ]);

        return response()->json($page);
    }

    /**
     * POST /api/sales/{sale}/returns
     * { "items": [{ "line_no": 1, "unit": "strip", "quantity": 1 }], "reason": "Wrong medicine" }
     */
    public function store(Request $request, Sale $sale): JsonResponse
    {
        $this->authorize('return', $sale);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.line_no' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json($this->returns->create($request->user(), $sale, $data), 201);
    }
}
