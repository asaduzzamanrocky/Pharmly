<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

/** Branch-scoped stock, the branch header, the branches API and approved stock transfers. */
class BranchesTest extends TestCase
{
    use MakesStoreData;
    use OpensShifts;
    use RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private Medicine $med;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->main = Branch::where('is_main', true)->firstOrFail();
        $this->north = Branch::create(['name' => 'North Shop', 'code' => 'NTH', 'is_active' => true]);
        $this->med = $this->medicine('Branchol', ['selling_price' => '2.00']);
    }

    private function inBranch(Branch $b, callable $fn)
    {
        return app(BranchContext::class)->withBranch($b->id, $fn);
    }

    private function stock(Branch $b, int $qty, string $no): Batch
    {
        return $this->inBranch($b, fn () => $this->batch($this->med, $qty, 365, $no));
    }

    private function staff(string $role, ?Branch $b = null): User
    {
        $u = User::factory()->create(['branch_id' => ($b ?? $this->main)->id]);
        $u->assignRole($role);

        return $u;
    }

    private function sellAs(User $u, int $qty = 1)
    {
        $this->openShiftFor($u);
        $this->actingAs($u);

        return $this->postJson('/api/pos/sales', ['items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'unit', 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);
    }

    // ---- isolation ----

    public function test_a_branch_only_sells_its_own_stock(): void
    {
        $a = $this->stock($this->main, 50, 'MAIN-1');
        $b = $this->stock($this->north, 50, 'NTH-1');
        $this->sellAs($this->staff('Cashier', $this->north), 5)->assertCreated();
        $this->assertSame(50, (int) $a->fresh()->qty_available, 'main branch stock untouched');
        $this->assertSame(45, (int) $b->fresh()->qty_available);

        // Branch with nothing cannot sell, even though another branch has plenty.
        $south = Branch::create(['name' => 'South', 'code' => 'STH', 'is_active' => true]);
        $this->sellAs($this->staff('Cashier', $south))->assertUnprocessable();
    }

    public function test_the_same_batch_number_can_exist_in_two_branches(): void
    {
        $this->stock($this->main, 10, 'SAME-1');
        $this->stock($this->north, 10, 'SAME-1');
        $this->assertSame(2, Batch::withoutGlobalScopes()->where('batch_no', 'SAME-1')->count());
    }

    public function test_new_rows_are_filed_under_the_workers_branch(): void
    {
        $this->stock($this->north, 50, 'NTH-2');
        $user = $this->staff('Cashier', $this->north);
        $this->actingAs($user);
        $this->postJson('/api/shifts/open', ['opening_cash' => '0'])->assertCreated();
        $id = $this->postJson('/api/pos/sales', ['items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'unit', 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '100']]])->assertCreated()->json('id');
        $this->assertSame($this->north->id, (int) DB::table('sales')->where('id', $id)->value('branch_id'));
        $this->assertSame($this->north->id, (int) DB::table('stock_movements')->where('type', 'sale')->value('branch_id'));
        $this->assertSame($this->north->id, (int) DB::table('cash_shifts')->where('user_id', $user->id)->value('branch_id'));
    }

    public function test_only_an_admin_can_pick_a_branch_with_the_header(): void
    {
        $this->stock($this->main, 10, 'MAIN-2');
        $this->stock($this->north, 25, 'NTH-3');

        $admin = $this->staff('Admin');
        $this->actingAs($admin);
        $count = fn (array $h) => $this->withHeaders($h)->getJson('/api/batches')->assertOk()->json('data');
        $this->assertCount(1, $count([]));                                            // own (main) branch
        $this->assertSame('NTH-3', $count(['X-Branch-Id' => (string) $this->north->id])[0]['batch_no']);
        $this->assertCount(2, $count(['X-Branch-Id' => 'all']));

        $manager = $this->staff('Manager');
        $this->actingAs($manager);
        $rows = $this->withHeaders(['X-Branch-Id' => (string) $this->north->id])->getJson('/api/batches')->assertOk()->json('data');
        $this->assertSame('MAIN-2', $rows[0]['batch_no'], 'a manager cannot read another branch by sending the header');
    }

    // ---- branches API ----

    public function test_only_admin_writes_branches_and_the_rules_hold(): void
    {
        $this->actingAs($this->staff('Manager'));
        $this->getJson('/api/branches')->assertOk();
        $this->postJson('/api/branches', ['name' => 'X', 'code' => 'XX'])->assertForbidden();

        $this->actingAs($this->staff('Admin'));
        $this->postJson('/api/branches', ['name' => 'East', 'code' => 'NTH'])->assertUnprocessable();   // duplicate code
        $east = $this->postJson('/api/branches', ['name' => 'East', 'code' => 'EST'])->assertCreated()->json('id');

        $put = fn ($id, $b, $active) => $this->putJson("/api/branches/$id", ['name' => $b->name ?? 'East', 'code' => $b->code ?? 'EST', 'is_active' => $active]);
        $put($this->main->id, $this->main, false)->assertUnprocessable();                            // main
        $this->stock($this->north, 5, 'NTH-4');
        $put($this->north->id, $this->north, false)->assertUnprocessable();                          // has stock
        $this->staff('Cashier', $this->north);
        $put($east, (object) [], false)->assertOk();                                                 // empty branch can go
        $this->postJson("/api/branches/$east/online")->assertUnprocessable();                        // switched off
        $this->postJson("/api/branches/{$this->north->id}/online")->assertOk();
        $put($this->north->id, $this->north, false)->assertUnprocessable();                          // serves the store
    }

    // ---- transfers ----

    private function request(User $by, Batch $batch, int $qty, Branch $to)
    {
        $this->actingAs($by);

        return $this->postJson('/api/stock-transfers', ['to_branch_id' => $to->id, 'items' => [['batch_id' => $batch->id, 'purchase_unit' => 'unit', 'quantity' => $qty]]]);
    }

    public function test_a_transfer_moves_nothing_until_approved_by_the_right_person(): void
    {
        $src = $this->stock($this->main, 100, 'T-1');
        $mainManager = $this->staff('Manager', $this->main);
        $id = $this->request($mainManager, $src, 30, $this->north)->assertCreated()->json('id');
        $this->assertSame(100, (int) $src->fresh()->qty_available);
        $this->assertSame(0, Batch::withoutGlobalScopes()->where('branch_id', $this->north->id)->count());

        foreach ([$this->staff('Manager', $this->north), $this->staff('Pharmacist', $this->main), $this->staff('Cashier', $this->main)] as $nope) {
            $this->actingAs($nope);
            $this->postJson("/api/stock-transfers/$id/approve")->assertForbidden();
        }
        $this->actingAs($this->staff('Manager', Branch::create(['name' => 'Third', 'code' => 'THR', 'is_active' => true])));
        $this->postJson("/api/stock-transfers/$id/approve")->assertForbidden();
        $this->assertSame(100, (int) $src->fresh()->qty_available);

        $this->actingAs($this->staff('Manager', $this->main));
        $this->postJson("/api/stock-transfers/$id/approve")->assertOk();
        $this->assertSame(70, (int) $src->fresh()->qty_available);
        $dest = Batch::withoutGlobalScopes()->where('branch_id', $this->north->id)->where('batch_no', 'T-1')->firstOrFail();
        $this->assertSame(30, (int) $dest->qty_available);
        $this->assertEquals($src->expiry_date, $dest->expiry_date);
        $this->assertSame(2, StockMovement::where('type', 'transfer')->count());
        $this->assertSame(0, (int) StockMovement::where('type', 'transfer')->sum('quantity'), 'what leaves one branch arrives in the other');
        $this->postJson("/api/stock-transfers/$id/approve")->assertUnprocessable();                  // second approval
    }

    public function test_an_admin_can_approve_and_a_second_transfer_tops_up_the_destination_batch(): void
    {
        $src = $this->stock($this->main, 100, 'T-2');
        $admin = $this->staff('Admin');
        foreach ([10, 15] as $qty) {
            $id = $this->request($admin, $src, $qty, $this->north)->assertCreated()->json('id');
            $this->postJson("/api/stock-transfers/$id/approve")->assertOk();
        }
        $this->assertSame(75, (int) $src->fresh()->qty_available);
        $this->assertSame(1, Batch::withoutGlobalScopes()->where('branch_id', $this->north->id)->where('batch_no', 'T-2')->count());
        $this->assertSame(25, (int) Batch::withoutGlobalScopes()->where('branch_id', $this->north->id)->value('qty_available'));
    }

    public function test_a_transfer_cannot_ask_for_more_than_is_there_and_can_be_rejected(): void
    {
        $src = $this->stock($this->main, 10, 'T-3');
        $m = $this->staff('Manager', $this->main);
        $this->request($m, $src, 11, $this->north)->assertUnprocessable();
        $id = $this->request($m, $src, 5, $this->north)->assertCreated()->json('id');
        $this->postJson("/api/stock-transfers/$id/reject", ['reason' => 'Not needed'])->assertOk();
        $this->actingAs($this->staff('Admin'));
        $this->postJson("/api/stock-transfers/$id/approve")->assertUnprocessable();   // already decided
        $this->assertSame(10, (int) $src->fresh()->qty_available);
    }

    public function test_a_sale_made_in_another_branch_can_still_be_returned(): void
    {
        $this->stock($this->north, 20, 'R-1');
        $cashier = $this->staff('Cashier', $this->north);
        $id = $this->sellAs($cashier, 4)->assertCreated()->json('id');
        $manager = $this->staff('Manager', $this->main);
        $this->openShiftFor($manager);
        $this->actingAs($manager);
        $line = $this->getJson("/api/sales/$id")->assertOk()->json('lines.0.line_no');
        $this->postJson("/api/sales/$id/returns", ['items' => [['line_no' => $line, 'unit' => 'unit', 'quantity' => 4]], 'reason' => 'x'])->assertCreated();
        $this->assertSame(20, (int) Batch::withoutGlobalScopes()->where('batch_no', 'R-1')->value('qty_available'));
    }
}
