<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The audit trail, read-only, for Admins. */
class AuditLogController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/audit-logs?action=&actor=&user_id=&from=&to=&search= */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin can read the audit log.');

        $f = $request->validate([
            'action' => ['nullable', 'string', 'max:60'],
            'actor' => ['nullable', 'in:user,agent,system'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tz = config('app.shop_timezone');

        $page = AuditLog::query()->with('user:id,name')
            ->when($f['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', str_replace(['%', '_'], '', $a).'%'))
            ->when($f['actor'] ?? null, fn ($q, $a) => $q->where('actor', $a))
            ->when($f['user_id'] ?? null, fn ($q, $u) => $q->where('user_id', $u))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d, $tz)->endOfDay()->utc()))
            ->when(trim($f['search'] ?? ''), fn ($q, $s) => $q->where('description', 'like', '%'.str_replace(['%', '_', '\\'], '', $s).'%'))
            ->latest('id')->paginate((int) ($f['per_page'] ?? 25))->withQueryString();

        $page->getCollection()->transform(fn (AuditLog $l) => [
            'id' => $l->id, 'at' => $l->created_at->toIso8601String(), 'action' => $l->action, 'actor' => $l->actor,
            'who' => $l->user?->name ?? $l->actor_name, 'description' => $l->description, 'meta' => $l->meta,
            'tokens_in' => $l->tokens_in, 'tokens_out' => $l->tokens_out, 'cost' => $l->cost, 'ip' => $l->ip,
        ]);

        return response()->json($page);
    }
}
