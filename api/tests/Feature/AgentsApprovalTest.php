<?php

namespace Tests\Feature;

use App\Agents\AgentRegistry;
use App\Agents\AgentTaskService;
use App\Models\AgentTask;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** The core promise of the AI layer: agents propose, a person approves, and nothing changes before that. */
class AgentsApprovalTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private Supplier $supplier;

    private Medicine $low;

    private Batch $expired;

    private Batch $soon;

    protected function setUp(): void
    {
        parent::setUp();
        config(['agents.driver' => 'fake']);
        $this->supplier = Supplier::create(['name' => 'Square Distributors']);
        $manager = $this->as('Manager');

        // A medicine below its reorder level that a supplier delivered before.
        $this->low = $this->medicine('Lowstock', ['reorder_level' => 50]);
        $this->postJson('/api/goods-receipts', [
            'supplier_id' => $this->supplier->id, 'received_date' => Batch::today(),
            'items' => [['medicine_id' => $this->low->id, 'batch_no' => 'LOW-1', 'expiry_date' => Carbon::parse(Batch::today())->addYear()->toDateString(), 'purchase_unit' => 'unit', 'quantity' => 5, 'pack_cost' => '1.50']],
        ])->assertCreated();

        // An expired batch and one expiring in 40 days, both from the same supplier.
        $exp = $this->medicine('Oldmed');
        $this->postJson('/api/goods-receipts', [
            'supplier_id' => $this->supplier->id, 'received_date' => Batch::today(),
            'items' => [
                ['medicine_id' => $exp->id, 'batch_no' => 'OLD-1', 'expiry_date' => Carbon::parse(Batch::today())->addDays(40)->toDateString(), 'purchase_unit' => 'unit', 'quantity' => 100, 'pack_cost' => '1.00'],
                ['medicine_id' => $exp->id, 'batch_no' => 'OLD-2', 'expiry_date' => Carbon::parse(Batch::today())->addDays(300)->toDateString(), 'purchase_unit' => 'unit', 'quantity' => 100, 'pack_cost' => '1.00'],
            ],
        ])->assertCreated();
        $this->soon = Batch::where('batch_no', 'OLD-1')->firstOrFail();
        $this->expired = Batch::where('batch_no', 'OLD-2')->firstOrFail();
        $this->expired->update(['expiry_date' => Carbon::parse(Batch::today())->subDays(3)->toDateString()]);
        $this->assertNotNull($manager);
    }

    private function as(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $u = User::factory()->create();
        $u->assignRole($role);
        $this->actingAs($u);

        return $u;
    }

    /** What an agent must never change by itself. */
    private function snapshot(): array
    {
        return [
            'stock' => (int) DB::table('batches')->sum('qty_available'),
            'movements' => DB::table('stock_movements')->count(),
            'purchase_orders' => DB::table('purchase_orders')->count(),
            'supplier_returns' => DB::table('supplier_returns')->count(),
            'orders' => DB::table('orders')->count(),
            'order_status' => DB::table('orders')->pluck('status', 'id')->all(),
            'prescriptions' => DB::table('prescriptions')->pluck('status', 'id')->all(),
            'sales' => DB::table('sales')->count(),
        ];
    }

    private function runAgent(string $key): int
    {
        return app(AgentRegistry::class)->get($key)->run();
    }

    // ---- nothing happens before approval ----

    public function test_running_reorder_and_expiry_agents_changes_nothing(): void
    {
        $before = $this->snapshot();
        $this->assertGreaterThan(0, $this->runAgent('reorder'));
        $this->assertGreaterThan(0, $this->runAgent('expiry'));
        $this->assertSame($before, $this->snapshot());
        $this->assertGreaterThan(0, AgentTask::where('status', 'proposed')->count());
        $this->runAgent('weekly_report');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_rejecting_leaves_everything_untouched(): void
    {
        $this->runAgent('reorder');
        $this->runAgent('expiry');
        $before = $this->snapshot();
        foreach (AgentTask::where('status', 'proposed')->get() as $task) {
            $this->postJson("/api/agent-tasks/{$task->id}/reject", ['reason' => 'Not now'])->assertOk()->assertJsonPath('status', 'rejected');
        }
        $this->assertSame($before, $this->snapshot());
    }

    // ---- approval executes exactly once ----

    public function test_approving_a_reorder_proposal_creates_a_draft_po_only(): void
    {
        $this->runAgent('reorder');
        $task = AgentTask::where('agent', 'reorder')->where('status', 'proposed')->firstOrFail();
        $this->postJson("/api/agent-tasks/{$task->id}/approve")->assertOk()->assertJsonPath('status', 'done');
        $po = DB::table('purchase_orders')->first();
        $this->assertNotNull($po);
        $this->assertSame('draft', $po->status, 'an agent never sends an order to a supplier');
        $this->assertSame(1, DB::table('purchase_orders')->count());
        $this->postJson("/api/agent-tasks/{$task->id}/approve")->assertUnprocessable();   // second time
        $this->assertSame(1, DB::table('purchase_orders')->count());
        $this->postJson("/api/agent-tasks/{$task->id}/reject", ['reason' => 'late'])->assertUnprocessable();
    }

    public function test_approving_the_expired_write_off_writes_one_movement(): void
    {
        $this->runAgent('expiry');
        $task = AgentTask::where('agent', 'expiry')->where('type', 'write_off_batch')->where('status', 'proposed')->firstOrFail();
        $before = DB::table('stock_movements')->where('type', 'expiry_write_off')->count();
        $this->postJson("/api/agent-tasks/{$task->id}/approve")->assertOk();
        $this->assertSame($before + 1, DB::table('stock_movements')->where('type', 'expiry_write_off')->count());
        $this->assertSame(0, (int) $this->expired->fresh()->qty_available);
        $this->assertSame(100, (int) $this->soon->fresh()->qty_available, 'only the expired batch is written off');
    }

    public function test_a_proposal_that_can_no_longer_run_fails_cleanly(): void
    {
        $this->runAgent('expiry');
        $task = AgentTask::where('agent', 'expiry')->where('type', 'write_off_batch')->where('status', 'proposed')->firstOrFail();
        $this->expired->update(['qty_available' => 0]);   // sold or written off by hand meanwhile
        $this->postJson("/api/agent-tasks/{$task->id}/approve")->assertUnprocessable();
        $this->assertSame('failed', $task->fresh()->status);
        $this->assertNotEmpty($task->fresh()->error);
        $this->assertSame(0, DB::table('stock_movements')->where('type', 'expiry_write_off')->count());
    }

    public function test_a_second_run_does_not_duplicate_open_proposals(): void
    {
        $first = $this->runAgent('reorder');
        $this->assertGreaterThan(0, $first);
        $this->assertSame(0, $this->runAgent('reorder'));
    }

    // ---- who may decide ----

    public function test_only_approver_roles_decide_and_others_can_only_look(): void
    {
        $this->runAgent('reorder');
        $task = AgentTask::where('status', 'proposed')->firstOrFail();

        $this->as('Pharmacist');
        $this->getJson('/api/agent-tasks')->assertOk();
        $this->postJson("/api/agent-tasks/{$task->id}/approve")->assertForbidden();
        $this->postJson("/api/agent-tasks/{$task->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->postJson('/api/agents/reorder/run')->assertForbidden();

        foreach (['Cashier', 'Delivery'] as $role) {
            $this->as($role);
            $this->getJson('/api/agent-tasks')->assertForbidden();
        }
        $this->assertSame('proposed', $task->fresh()->status);
    }

    public function test_run_now_is_for_manager_and_admin_and_only_for_scheduled_agents(): void
    {
        $this->as('Manager');
        $this->postJson('/api/agents/reorder/run')->assertOk()->assertJsonStructure(['created']);
        $this->postJson('/api/agents/nope/run')->assertNotFound();
        $this->postJson('/api/agents/customer_chat/run')->assertUnprocessable();
    }

    // ---- framework ----

    public function test_propose_writes_an_audit_row_and_dedupes_open_tasks_only(): void
    {
        $svc = app(AgentTaskService::class);
        $a = $svc->propose('reorder', 'x', 'Title', null, ['k' => 1], [], null, 'dup-1');
        $this->assertNotNull($a);
        $this->assertNull($svc->propose('reorder', 'x', 'Title', null, ['k' => 1], [], null, 'dup-1'));
        $this->assertTrue(AuditLog::where('action', 'agent.proposed')->exists());
        $a->update(['status' => AgentTask::REJECTED]);
        $this->assertNotNull($svc->propose('reorder', 'x', 'Title', null, ['k' => 1], [], null, 'dup-1'));
    }

    public function test_the_audit_log_cannot_be_changed_or_deleted(): void
    {
        $svc = app(AgentTaskService::class);
        $svc->propose('reorder', 'x', 'Title', null, ['k' => 1]);
        $row = AuditLog::firstOrFail();
        $this->expectException(\LogicException::class);
        $row->update(['description' => 'tampered']);
    }

    public function test_audit_log_delete_is_refused_too(): void
    {
        app(AgentTaskService::class)->propose('reorder', 'x', 'Title', null, ['k' => 1]);
        $this->expectException(\LogicException::class);
        AuditLog::firstOrFail()->delete();
    }

    public function test_artisan_agents_run_knows_only_real_agents(): void
    {
        $this->artisan('agents:run', ['agent' => 'nope'])->assertFailed();
        $this->artisan('agents:run', ['agent' => 'reorder'])->assertSuccessful();
    }
}
