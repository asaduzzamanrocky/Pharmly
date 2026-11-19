<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Branch;
use App\Models\Location;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BusinessSettings;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Branches. Every staff member can list them (for transfers); only an Admin changes them. */
class BranchController extends Controller
{
    public function __construct(private BranchContext $context, private BusinessSettings $settings, private AuditLogger $audit)
    {
        $this->middleware('auth:sanctum');
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin can change branches.');
    }

    private function present(Branch $b, int $onlineId): array
    {
        return [
            'id' => $b->id, 'name' => $b->name, 'code' => $b->code, 'address' => $b->address, 'phone' => $b->phone,
            'is_main' => $b->is_main, 'is_active' => $b->is_active, 'is_online' => $b->id === $onlineId,
            'district_id' => $b->district_id, 'district' => $b->district_id ? Location::query()->whereKey($b->district_id)->value('name') : null,
            'staff' => User::where('branch_id', $b->id)->count(),
        ];
    }

    /** GET /api/branches - also tells the caller which branch they work in. */
    public function index(Request $request): JsonResponse
    {
        $online = $this->context->onlineId();
        $mine = $request->user()->branch_id ?: $this->context->mainId();

        return response()->json([
            'my_branch_id' => $mine,
            'current_branch_id' => $this->context->id(),          // null = an Admin looking at all branches
            'branches' => Branch::orderByDesc('is_main')->orderBy('name')->get()->map(fn ($b) => $this->present($b, $online))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:10', 'alpha_dash', 'unique:branches,code'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);
        $data['code'] = strtoupper($data['code']);

        $branch = Branch::create($data + ['is_active' => true]);
        $this->audit->record('branch.created', $request->user(), $branch, "Branch {$branch->name} created");

        return response()->json($this->present($branch, $this->context->onlineId()), 201);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:10', 'alpha_dash', Rule::unique('branches', 'code')->ignore($branch->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['required', 'boolean'],
            // The shop's own district: "inside city" for delivery zones.
            'district_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->where('type', 'district')],
        ]);
        $data['code'] = strtoupper($data['code']);

        if (! $data['is_active']) {
            if ($branch->is_main) {
                throw ValidationException::withMessages(['is_active' => __('The main branch cannot be switched off.')]);
            }
            if (Batch::withoutGlobalScopes()->where('branch_id', $branch->id)->where('qty_available', '>', 0)->exists()) {
                throw ValidationException::withMessages(['is_active' => __('This branch still has stock. Transfer it out first.')]);
            }
            if (User::where('branch_id', $branch->id)->exists()) {
                throw ValidationException::withMessages(['is_active' => __('Staff are still assigned to this branch.')]);
            }
            if ($branch->id === $this->context->onlineId() && ! $branch->is_main) {
                throw ValidationException::withMessages(['is_active' => __('This branch serves the online store. Choose another one first.')]);
            }
        }

        $old = $branch->only(array_keys($data));
        $branch->update($data);
        $changes = AuditLogger::changes($old, $branch->fresh()->only(array_keys($data)));
        $this->audit->record('branch.updated', $request->user(), $branch, "Branch {$branch->name} updated", ['changes' => $changes]);

        return response()->json($this->present($branch->fresh(), $this->context->onlineId()));
    }

    /** POST /api/branches/{branch}/online - the online store sells this branch's stock from now on. */
    public function makeOnline(Request $request, Branch $branch): JsonResponse
    {
        $this->adminOnly($request);

        if (! $branch->is_active) {
            throw ValidationException::withMessages(['branch' => __('A branch that is switched off cannot serve the online store.')]);
        }
        $before = $this->settings->all();
        $after = $this->settings->update(['online_branch_id' => $branch->is_main ? '0' : (string) $branch->id]);
        $this->audit->record('branch.online', $request->user(), $branch, "Online store now uses {$branch->name}", ['changes' => AuditLogger::changes($before, array_intersect_key($after, ['online_branch_id' => 1]))]);

        return $this->index($request);
    }
}
