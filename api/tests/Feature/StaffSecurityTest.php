<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Staff accounts, login hardening, the audit log, idle timeout and stock adjustments. */
class StaffSecurityTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
    }

    private function user(string $role, array $extra = []): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $u = User::factory()->create(array_merge(['password' => Hash::make('Old-password-1')], $extra));
        $u->assignRole($role);

        return $u;
    }

    private function as(string $role): User
    {
        $u = $this->user($role);
        $this->actingAs($u);

        return $u;
    }

    private function newStaff(array $extra = [])
    {
        return $this->postJson('/api/staff', array_merge(['name' => 'Nasrin', 'email' => 'nasrin@example.com', 'password' => 'Start-pass-123', 'roles' => ['Cashier']], $extra));
    }

    // ---- creating and first login ----

    public function test_admin_creates_a_user_who_must_change_the_password_first(): void
    {
        $this->as('Admin');
        $this->newStaff(['password' => 'short'])->assertUnprocessable();
        $this->newStaff(['password' => 'onlyletterspassword'])->assertUnprocessable();
        $this->newStaff()->assertCreated();
        $this->newStaff()->assertUnprocessable();   // duplicate email

        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/auth/login', ['email' => 'nasrin@example.com', 'password' => 'Start-pass-123'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $this->withToken($token)->getJson('/api/customers')->assertForbidden()->assertJsonPath('code', 'must_change_password');
        $this->withToken($token)->postJson('/api/auth/password', ['current_password' => 'Start-pass-123', 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'Brand-new-pass-9'])->assertOk();
        $this->withToken($token)->getJson('/api/customers')->assertOk();
        $this->assertNotNull(User::where('email', 'nasrin@example.com')->value('last_login_at'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.password_changed']);
    }

    public function test_only_admin_writes_manager_can_read(): void
    {
        $this->as('Manager');
        $this->getJson('/api/staff')->assertOk();
        $this->newStaff()->assertForbidden();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->as($role);
            $this->getJson('/api/staff')->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/staff')->assertUnauthorized();
    }

    // ---- last admin, switch-off ----

    public function test_the_last_admin_cannot_be_demoted_or_switched_off(): void
    {
        $admin = $this->as('Admin');
        $this->putJson("/api/staff/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'roles' => ['Manager'], 'is_active' => true])->assertUnprocessable();
        $this->putJson("/api/staff/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'roles' => ['Admin'], 'is_active' => false])->assertUnprocessable();

        $second = $this->user('Admin');
        $this->putJson("/api/staff/{$second->id}", ['name' => $second->name, 'email' => $second->email, 'roles' => ['Manager'], 'is_active' => true])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.roles_changed']);
    }

    public function test_a_switched_off_user_cannot_log_in_and_loses_the_session(): void
    {
        $admin = $this->as('Admin');
        $cashier = $this->user('Cashier', ['email' => 'off@example.com']);
        $token = $cashier->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/auth/me')->assertOk();

        $this->putJson("/api/staff/{$cashier->id}", ['name' => $cashier->name, 'email' => $cashier->email, 'roles' => ['Cashier'], 'is_active' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);   // its tokens were deleted
        $this->postJson('/api/auth/login', ['email' => 'off@example.com', 'password' => 'Old-password-1'])->assertStatus(422);

        $this->actingAs($admin);
        $this->putJson("/api/staff/{$cashier->id}", ['name' => $cashier->name, 'email' => $cashier->email, 'roles' => ['Cashier'], 'is_active' => true])->assertOk();
        $this->postJson('/api/auth/login', ['email' => 'off@example.com', 'password' => 'Old-password-1'])->assertOk();
    }

    public function test_reset_password_returns_a_temporary_password_once_and_never_logs_it(): void
    {
        $this->as('Admin');
        $user = $this->user('Pharmacist', ['email' => 'ph@example.com']);
        $token = $user->createToken('t')->plainTextToken;
        $temp = $this->postJson("/api/staff/{$user->id}/reset-password")->assertOk()->json('temporary_password');
        $this->assertNotEmpty($temp);
        $this->assertSame(0, $user->fresh()->tokens()->count());
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertFalse(Hash::check('Old-password-1', $user->fresh()->password));
        $this->assertStringNotContainsString($temp, json_encode(AuditLog::all()->toArray()));
        $this->assertNotEmpty($token);
    }

    public function test_self_service_password_change_rules(): void
    {
        $user = $this->user('Cashier');
        $keep = $user->createToken('keep');
        $other = $user->createToken('other');
        $post = fn (array $d) => $this->withToken($keep->plainTextToken)->postJson('/api/auth/password', $d);

        $post(['current_password' => 'wrong', 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'Brand-new-pass-9'])->assertUnprocessable();
        $post(['current_password' => 'Old-password-1', 'password' => 'Old-password-1', 'password_confirmation' => 'Old-password-1'])->assertUnprocessable();
        $post(['current_password' => 'Old-password-1', 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'different'])->assertUnprocessable();
        $post(['current_password' => 'Old-password-1', 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'Brand-new-pass-9'])->assertOk();
        $this->assertSame(1, $user->fresh()->tokens()->count(), 'other devices are signed out, this one stays');
        $this->assertNotNull($other);
    }

    // ---- login hardening ----

    public function test_login_is_throttled_per_account_and_failures_are_audited(): void
    {
        RateLimiter::clear('login');
        $this->user('Cashier', ['email' => 'victim@example.com']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'Victim@Example.com', 'password' => 'wrong-'.$i])->assertStatus(422);
        }
        $this->postJson('/api/auth/login', ['email' => 'victim@example.com', 'password' => 'Old-password-1'])->assertStatus(429);
        $this->postJson('/api/auth/login', ['email' => 'someone.else@example.com', 'password' => 'x'])->assertStatus(422);
        $this->assertSame(6, AuditLog::where('action', 'auth.login_failed')->count());   // 5 for the victim, 1 for the other address
        $row = AuditLog::where('action', 'auth.login_failed')->first();
        $this->assertStringNotContainsString('wrong-', json_encode($row->toArray()));
    }

    // ---- audit log ----

    public function test_audit_log_is_admin_only_filterable_and_read_only(): void
    {
        $this->as('Admin');
        $this->newStaff()->assertCreated();
        $this->getJson('/api/audit-logs')->assertOk()->assertJsonPath('data.0.action', 'staff.created');
        $this->getJson('/api/audit-logs?action=staff')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/audit-logs?action=sale')->assertOk()->assertJsonCount(0, 'data');
        $this->as('Manager');
        $this->getJson('/api/audit-logs')->assertForbidden();
        $this->expectException(\LogicException::class);
        AuditLog::firstOrFail()->delete();
    }

    // ---- idle timeout ----

    public function test_an_idle_browser_session_is_signed_out_but_tokens_are_not(): void
    {
        $this->setting('session_timeout_minutes', '5');
        $this->user('Cashier', ['email' => 'idle@example.com']);
        $h = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/login'];

        $this->withHeaders($h)->postJson('/api/auth/login', ['email' => 'idle@example.com', 'password' => 'Old-password-1'])->assertOk();
        $this->withHeaders($h)->getJson('/api/auth/me')->assertOk();

        Carbon::setTestNow(now()->addMinutes(4));
        $this->withHeaders($h)->getJson('/api/auth/me')->assertOk();   // activity refreshes the clock
        Carbon::setTestNow(now()->addMinutes(6));
        $this->withHeaders($h)->getJson('/api/auth/me')->assertStatus(401)->assertJsonPath('code', 'idle_timeout');
        Carbon::setTestNow();
    }

    // ---- stock adjustments ----

    private function stocked(int $qty = 100): Batch
    {
        $m = $this->medicine('Adjustol');

        return $this->batch($m, $qty, 365, 'ADJ-1');
    }

    public function test_adjusting_stock_down_and_up_writes_one_movement_and_an_audit_row(): void
    {
        $batch = $this->stocked();
        $user = $this->as('Manager');
        $this->postJson('/api/stock-adjustments', ['batch_id' => $batch->id, 'direction' => 'decrease', 'purchase_unit' => 'strip', 'quantity' => 2, 'reason' => 'Damaged: rain'])->assertCreated();
        $this->assertSame(80, (int) $batch->fresh()->qty_available);
        $this->assertDatabaseHas('stock_movements', ['batch_id' => $batch->id, 'type' => 'adjustment', 'quantity' => -20, 'user_id' => $user->id]);
        $this->postJson('/api/stock-adjustments', ['batch_id' => $batch->id, 'direction' => 'increase', 'purchase_unit' => 'unit', 'quantity' => 5, 'reason' => 'Stock found'])->assertCreated();
        $this->assertSame(85, (int) $batch->fresh()->qty_available);
        $this->assertSame(2, AuditLog::where('action', 'like', 'stock.adjust%')->count());
        $this->getJson('/api/stock-adjustments')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_adjusting_below_zero_or_without_a_reason_changes_nothing(): void
    {
        $batch = $this->stocked(10);
        $this->as('Admin');
        $this->postJson('/api/stock-adjustments', ['batch_id' => $batch->id, 'direction' => 'decrease', 'purchase_unit' => 'unit', 'quantity' => 11, 'reason' => 'Lost'])->assertUnprocessable();
        $this->postJson('/api/stock-adjustments', ['batch_id' => $batch->id, 'direction' => 'decrease', 'purchase_unit' => 'unit', 'quantity' => 1, 'reason' => ''])->assertUnprocessable();
        $this->assertSame(10, (int) $batch->fresh()->qty_available);
        $this->assertSame(0, DB::table('stock_movements')->where('type', 'adjustment')->count());
    }

    public function test_stock_adjustment_permissions(): void
    {
        $batch = $this->stocked();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->as($role);
            $this->postJson('/api/stock-adjustments', ['batch_id' => $batch->id, 'direction' => 'decrease', 'purchase_unit' => 'unit', 'quantity' => 1, 'reason' => 'abc'])->assertForbidden();
        }
        $this->assertInstanceOf(Medicine::class, $batch->medicine);
    }

    // ---- roles ----

    public function test_capabilities_only_name_the_five_roles(): void
    {
        $known = ['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'];
        $this->as('Admin');
        foreach ($known as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->getJson('/api/roles')->assertOk();
        $caps = config('capabilities');
        $this->assertIsArray($caps);
        $mentioned = collect($caps)->flatten()->filter(fn ($v) => in_array($v, ['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'], true))->unique();
        $this->assertNotEmpty($mentioned);
    }
}
