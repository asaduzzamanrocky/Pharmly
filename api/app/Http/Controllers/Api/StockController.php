<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Medicine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stock levels per medicine, worked out from batches (never stored as a flag).
 * Quantities are in the smallest unit; the admin shows them as boxes / strips / tablets.
 */
class StockController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/stock?search=&status=in|low|out&page=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Batch::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:in,low,out'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->base();

        if ($search = trim($filters['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('medicines.name', 'like', $like)
                ->orWhere('medicines.generic_name', 'like', $like)
                ->orWhere('medicines.barcode', 'like', $like));
        }

        match ($filters['status'] ?? null) {
            'out' => $query->whereRaw('COALESCE(s.stock_qty, 0) = 0'),
            'low' => $query->whereRaw('COALESCE(s.stock_qty, 0) > 0 AND COALESCE(s.stock_qty, 0) <= medicines.reorder_level'),
            'in' => $query->whereRaw('COALESCE(s.stock_qty, 0) > medicines.reorder_level'),
            default => null,
        };

        $page = $query->orderBy('medicines.name')->paginate((int) ($filters['per_page'] ?? 15));

        $page->getCollection()->transform(fn (Medicine $m) => [
            'id' => $m->id,
            'name' => $m->name,
            'strength' => $m->strength,
            'dosage_form' => $m->dosage_form,
            'generic_name' => $m->generic_name,
            'brand' => $m->brand?->name,
            'unit' => $m->unit ? ['name' => $m->unit->name] : null,
            'units_per_strip' => $m->units_per_strip,
            'strips_per_box' => $m->strips_per_box,
            'reorder_level' => $m->reorder_level,
            'stock_qty' => (int) $m->stock_qty,
            'expired_qty' => (int) $m->expired_qty,
            'next_expiry' => $m->next_expiry ? substr((string) $m->next_expiry, 0, 10) : null,
            'stock_value' => number_format((float) $m->stock_value, 2, '.', ''),
            'status' => $this->status((int) $m->stock_qty, (int) $m->reorder_level),
        ]);

        return response()->json(array_merge($page->toArray(), ['summary' => $this->summary()]));
    }

    private function status(int $stock, int $reorderLevel): string
    {
        return $stock === 0 ? 'out' : ($stock <= $reorderLevel ? 'low' : 'in');
    }

    /** Active medicines joined with what their batches hold today. */
    private function base(): Builder
    {
        $today = Batch::today();

        $stock = Batch::query()
            ->selectRaw(
                'medicine_id,
                 SUM(CASE WHEN qty_available > 0 AND expiry_date >= ? THEN qty_available ELSE 0 END) AS stock_qty,
                 SUM(CASE WHEN qty_available > 0 AND expiry_date < ? THEN qty_available ELSE 0 END) AS expired_qty,
                 MIN(CASE WHEN qty_available > 0 AND expiry_date >= ? THEN expiry_date END) AS next_expiry,
                 SUM(CASE WHEN qty_available > 0 AND expiry_date >= ? THEN qty_available * purchase_price ELSE 0 END) AS stock_value',
                [$today, $today, $today, $today]
            )
            ->groupBy('medicine_id');

        return Medicine::query()
            ->with(['brand', 'unit'])
            ->leftJoinSub($stock, 's', 's.medicine_id', '=', 'medicines.id')
            ->select('medicines.*', 's.stock_qty', 's.expired_qty', 's.next_expiry', 's.stock_value')
            ->where('medicines.is_active', true);
    }

    /** @return array{total:int,in:int,low:int,out:int,stock_value:string} */
    private function summary(): array
    {
        $row = DB::query()->fromSub($this->base()->toBase(), 'm')->selectRaw(
            'COUNT(*) AS total,
             SUM(CASE WHEN COALESCE(stock_qty, 0) = 0 THEN 1 ELSE 0 END) AS out_count,
             SUM(CASE WHEN COALESCE(stock_qty, 0) > 0 AND COALESCE(stock_qty, 0) <= reorder_level THEN 1 ELSE 0 END) AS low_count,
             SUM(CASE WHEN COALESCE(stock_qty, 0) > reorder_level THEN 1 ELSE 0 END) AS in_count,
             SUM(COALESCE(stock_value, 0)) AS value'
        )->first();

        return [
            'total' => (int) $row->total,
            'in' => (int) $row->in_count,
            'low' => (int) $row->low_count,
            'out' => (int) $row->out_count,
            'stock_value' => number_format((float) $row->value, 2, '.', ''),
        ];
    }
}
