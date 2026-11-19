<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Staff accounts (users with a role and a branch). An Admin manages them; a Manager can look. Accounts are never
 * deleted (their sales and movements refer to them): they are switched off instead.
 */
class StaffController extends Controller
{
    public const ROLES = ['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'];

    public function __construct(private AuditLogger $audit)
    {
        $this->middleware('auth:sanctum');
    }

    private function present(User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'roles' => $u->getRoleNames()->values()->all(),
            'branch' => $u->branch ? ['id' => $u->branch->id, 'name' => $u->branch->name] : null,
            'is_active' => (bool) $u->is_active, 'must_change_password' => (bool) $u->must_change_password,
            'last_login_at' => $u->last_login_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin can change staff accounts.');
    }

    private function passwordRule(): Password
    {
        return Password::min(10)->letters()->numbers();
    }

    /** GET /api/staff?search=&role=&active= */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager']), 403, 'You cannot see staff accounts.');

        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:'.implode(',', self::ROLES)],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = User::query()->with(['roles', 'branch:id,name'])
            ->when($f['role'] ?? null, fn ($q, $r) => $q->role($r))
            ->when(isset($f['active']), fn ($q) => $q->where('is_active', (bool) $f['active']))
            ->when(trim($f['search'] ?? ''), function ($q, $s) {
                $like = '%'.str_replace(['%', '_', '\\'], '', $s).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderBy('name')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (User $u) => $this->present($u));

        return response()->json($page);
    }

    public function store(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', $this->passwordRule()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['in:'.implode(',', self::ROLES)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password']), 'branch_id' => $data['branch_id'] ?? null]);
        $user->forceFill(['must_change_password' => true])->save();      // they choose their own at the first login
        $user->syncRoles($data['roles']);
        $this->audit->record('staff.created', $request->user(), $user, "Staff account {$user->email} created", ['roles' => $data['roles']]);

        return response()->json($this->present($user->load(['roles', 'branch'])), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['in:'.implode(',', self::ROLES)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        $losingAdmin = $user->hasRole('Admin') && (! in_array('Admin', $data['roles'], true) || ! $data['is_active']);
        if ($losingAdmin && User::role('Admin')->where('is_active', true)->where('id', '!=', $user->id)->doesntExist()) {
            throw ValidationException::withMessages(['roles' => __('There must always be at least one active Admin.')]);
        }
        if ($user->id === $request->user()->id && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('You cannot switch off your own account.')]);
        }

        $before = $user->getRoleNames()->sort()->values()->all();
        $user->update(['name' => $data['name'], 'email' => $data['email'], 'branch_id' => $data['branch_id'] ?? null]);
        $user->forceFill(['is_active' => $data['is_active']])->save();
        $user->syncRoles($data['roles']);

        if (! $data['is_active']) {
            $this->endSessions($user);
        }
        $after = collect($data['roles'])->sort()->values()->all();
        $this->audit->record($before !== $after ? 'staff.roles_changed' : 'staff.updated', $request->user(), $user, "Staff account {$user->email} updated", ['roles_before' => $before, 'roles_after' => $after, 'active' => $data['is_active']]);

        return response()->json($this->present($user->fresh(['roles', 'branch'])));
    }

    /** POST /api/staff/{user}/reset-password - a new temporary password, shown once; they must choose their own at the next login. */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->admin($request);

        $temporary = Str::password(14, symbols: false);
        $user->forceFill(['password' => Hash::make($temporary), 'must_change_password' => true])->save();
        $this->endSessions($user);
        $this->audit->record('staff.password_reset', $request->user(), $user, "Password of {$user->email} reset by an Admin");

        return response()->json(['temporary_password' => $temporary]);
    }

    /** GET /api/roles - the roles, who has them, and what each can do. */
    public function roles(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager']), 403, 'You cannot see roles.');

        $counts = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->groupBy('roles.name')->selectRaw('roles.name, COUNT(*) AS n')->pluck('n', 'name');
        $caps = config('capabilities');

        return response()->json([
            'roles' => collect(self::ROLES)->map(fn ($r) => ['name' => $r, 'users' => (int) ($counts[$r] ?? 0), 'summary' => $caps['summaries'][$r]])->values(),
            'capabilities' => collect($caps['matrix'])->map(fn ($roles, $what) => ['what' => $what, 'roles' => $roles])->values(),
            'note' => 'Roles are fixed: what each one may do is built into the system. Give a person the role that matches their job.',
        ]);
    }

    private function endSessions(User $user): void
    {
        $user->tokens()->delete();
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    public static function roleExists(string $name): bool
    {
        return Role::where('name', $name)->exists();
    }
}
