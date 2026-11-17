<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Batches that still hold stock and are expired or about to expire.
 * Windows are cumulative: "30" means expiring within the next 30 days, so it
 * includes the "7" window. "expired" means the last valid day has passed.
 */
class ExpiryController extends Controller
{
    private const WINDOWS = ['expired' => null, 'within_7' => 7, 'within_30' => 30, 'within_60' => 60, 'within_90' => 90];

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/expiry?window=expired|7|30|60|90&search=&page= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Batch::class);

        $data = $request->validate([
            'window' => ['required', 'in:expired,7,30,60,90'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->window($data['window'] === 'expired' ? null : (int) $data['window'])
            ->with('medicine.unit')
            ->orderBy('expiry_date')->orderBy('id');

        if ($search = trim($data['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('batch_no', 'like', $like)
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)));
        }

        return response()->json($query->paginate((int) ($data['per_page'] ?? 15))->withQueryString());
    }

    /** GET /api/expiry/summary - batches, units and purchase value in each window. */
    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Batch::class);

        $out = [];
        foreach (self::WINDOWS as $key => $days) {
            $row = $this->window($days)
                ->selectRaw('COUNT(*) AS batches, COALESCE(SUM(qty_available), 0) AS qty, COALESCE(SUM(qty_available * purchase_price), 0) AS value')
                ->toBase()->first();

            $out[$key] = [
                'batches' => (int) $row->batches,
                'qty' => (int) $row->qty,
                'value' => number_format((float) $row->value, 2, '.', ''),
            ];
        }

        return response()->json($out);
    }

    /** $days = null: already expired; otherwise expiring from today up to $days days ahead. */
    private function window(?int $days): Builder
    {
        $today = Batch::today();
        $query = Batch::query()->where('qty_available', '>', 0);

        return $days === null
            ? $query->whereDate('expiry_date', '<', $today)
            : $query->whereDate('expiry_date', '>=', $today)
                ->whereDate('expiry_date', '<=', Carbon::parse($today)->addDays($days)->toDateString());
    }
}
