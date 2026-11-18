<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

/** Expenses, the nine reports (hand-checked numbers, exports, permissions) and the dashboard per role. */
class ReportsDashboardExpensesTest extends TestCase
{
    use MakesStoreData;
    use OpensShifts;
    use RefreshDatabase;

    private Medicine $vat;

    private Medicine $plain;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->vat = $this->medicine('Vatol', ['selling_price' => '2.00', 'tax_rate' => 15]);
        $this->plain = $this->medicine('Plainex', ['selling_price' => '1.00', 'tax_rate' => 0]);
        $this->batch($this->vat, 1000);     // cost 1.00 each (MakesStoreData)
        $this->batch($this->plain, 1000);
    }

    private function as(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        $this->openShiftFor($u);
        $this->actingAs($u);

        return $u;
    }

    private function sell(Medicine $m, int $qty, array $extra = [])
    {
        return $this->postJson('/api/pos/sales', array_merge([
            'items' => [['medicine_id' => $m->id, 'sale_unit' => 'unit', 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => '1000']],
        ], $extra));
    }

    // ---- expenses ----

    public function test_expense_crud_validation_and_summary(): void
    {
        $this->as('Manager');
        $cat = $this->postJson('/api/expense-categories', ['name' => 'Shop cleaning'])->assertCreated()->json('id');
        $this->postJson('/api/expense-categories', ['name' => 'Shop cleaning'])->assertUnprocessable();

        $base = ['expense_category_id' => $cat, 'amount' => '500.50', 'method' => 'cash', 'expense_date' => Batch::today(), 'note' => 'November'];
        $this->postJson('/api/expenses', array_merge($base, ['amount' => '0']))->assertUnprocessable();
        $this->postJson('/api/expenses', array_merge($base, ['amount' => '-5']))->assertUnprocessable();
        $this->postJson('/api/expenses', array_merge($base, ['expense_date' => Carbon::parse(Batch::today())->addDay()->toDateString()]))->assertUnprocessable();
        $this->postJson('/api/expenses', array_merge($base, ['method' => 'cheque']))->assertUnprocessable();
        $this->postJson('/api/expenses', array_merge($base, ['expense_category_id' => 999]))->assertUnprocessable();

        $id = $this->postJson('/api/expenses', $base)->assertCreated()->json('id');
        $this->postJson('/api/expenses', array_merge($base, ['amount' => '99.99', 'note' => 'Electricity']))->assertCreated();
        $this->getJson('/api/expenses')->assertOk()->assertJsonPath('summary.total', '600.49');
        $this->getJson('/api/expenses?search=Electricity')->assertJsonPath('summary.total', '99.99');
        $this->putJson("/api/expenses/$id", array_merge($base, ['amount' => '100.00']))->assertOk();
        $this->getJson('/api/expenses')->assertJsonPath('summary.total', '199.99');
        $this->deleteJson("/api/expenses/$id")->assertSuccessful();
        $this->getJson('/api/expenses')->assertJsonPath('summary.total', '99.99');
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.deleted']);
    }

    public function test_expense_categories_rename_and_delete_only_when_empty(): void
    {
        $this->as('Admin');
        $a = $this->postJson('/api/expense-categories', ['name' => 'Cat A'])->json('id');
        $b = $this->postJson('/api/expense-categories', ['name' => 'Cat B'])->json('id');
        $this->putJson("/api/expense-categories/$a", ['name' => 'Cat B'])->assertUnprocessable();
        $this->putJson("/api/expense-categories/$a", ['name' => 'Cat A2'])->assertOk();
        $this->postJson('/api/expenses', ['expense_category_id' => $b, 'amount' => '5', 'method' => 'cash', 'expense_date' => Batch::today()])->assertCreated();
        $this->deleteJson("/api/expense-categories/$b")->assertUnprocessable();
        $this->deleteJson("/api/expense-categories/$a")->assertNoContent();
    }

    public function test_expense_permissions(): void
    {
        $this->getJson('/api/expenses')->assertUnauthorized();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->as($role);
            $this->getJson('/api/expenses')->assertForbidden();
            $this->postJson('/api/expenses', [])->assertForbidden();
        }
    }

    // ---- reports ----

    private function fixture(): void
    {
        $this->as('Manager');
        $this->sell($this->vat, 10)->assertCreated();       // 20.00 gross, 2.61 VAT, cost 10.00
        $this->sell($this->plain, 5)->assertCreated();      // 5.00
        $cat = $this->postJson('/api/expense-categories', ['name' => 'Misc'])->json('id');
        $this->postJson('/api/expenses', ['expense_category_id' => $cat, 'amount' => '3.00', 'method' => 'cash', 'expense_date' => Batch::today()])->assertCreated();
    }

    public function test_sales_vat_and_profit_loss_match_hand_calculated_numbers(): void
    {
        $this->fixture();
        $sales = $this->getJson('/api/reports/sales')->assertOk();
        $sales->assertJsonPath('totals.bills', 2)->assertJsonPath('totals.total', '25.00')->assertJsonPath('totals.vat', '2.61')->assertJsonPath('totals.net', '25.00');

        $this->getJson('/api/reports/vat')->assertOk()->assertJsonPath('totals.vat', '2.61')->assertJsonPath('totals.pos_net', '22.39');

        $pl = collect($this->getJson('/api/reports/profit-loss')->assertOk()->json('rows'))->keyBy('label');
        $this->assertSame('22.39', $pl['Revenue']['amount']);                   // 17.39 + 5.00
        $this->assertSame('-15.00', $pl['Cost of goods sold (batch purchase prices)']['amount']);   // 15 units at cost 1.00
        $this->assertSame('7.39', $pl['Gross profit']['amount']);
    }

    public function test_a_return_reduces_net_sales_vat_and_revenue(): void
    {
        $this->fixture();
        $id = DB::table('sales')->orderBy('id')->value('id');
        $line = $this->getJson("/api/sales/$id")->json('lines.0.line_no');
        $this->postJson("/api/sales/$id/returns", ['items' => [['line_no' => $line, 'unit' => 'unit', 'quantity' => 10]], 'reason' => 'x'])->assertCreated();
        $this->getJson('/api/reports/sales')->assertJsonPath('totals.returned', '20.00')->assertJsonPath('totals.net', '5.00');
        $this->getJson('/api/reports/vat')->assertJsonPath('totals.vat', '0.00');
        $pl = collect($this->getJson('/api/reports/profit-loss')->json('rows'))->keyBy('label');
        $this->assertSame('5.00', $pl['Revenue']['amount']);
        $this->assertSame('-5.00', $pl['Cost of goods sold (batch purchase prices)']['amount']);
    }

    public function test_sales_by_day_uses_dhaka_midnight(): void
    {
        $this->as('Manager');
        // 23:30 Dhaka on the 10th = 17:30 UTC; 00:30 Dhaka on the 11th = 18:30 UTC the same UTC day.
        $a = $this->sell($this->plain, 1)->json('id');
        $b = $this->sell($this->plain, 1)->json('id');
        DB::table('sales')->where('id', $a)->update(['created_at' => '2026-10-10 17:30:00']);
        DB::table('sales')->where('id', $b)->update(['created_at' => '2026-10-10 18:30:00']);
        $rows = $this->getJson('/api/reports/sales?from=2026-10-10&to=2026-10-11')->assertOk()->json('rows');
        $this->assertSame(['2026-10-10', '2026-10-11'], array_column($rows, 'group'));
        $this->assertSame([1, 1], array_column($rows, 'bills'));
    }

    public function test_stock_value_and_expiry_reports(): void
    {
        $this->as('Manager');
        $this->getJson('/api/reports/stock-value')->assertOk()->assertJsonPath('totals.cost', '2000.00')->assertJsonPath('totals.retail', '3000.00');
        $old = $this->batch($this->plain, 10, 30, 'EXP-SOON');
        $this->getJson('/api/reports/expiry?days=60')->assertOk()->assertJsonCount(1, 'rows');
        $old->update(['qty_available' => 0]);
        $this->getJson('/api/reports/expiry?days=60')->assertJsonCount(0, 'rows');   // depleted batches never listed
    }

    public function test_exports_are_real_files(): void
    {
        $this->fixture();
        $x = $this->get('/api/reports/sales?format=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $x->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', $x->headers->get('Content-Disposition'));
        $file = $x->baseResponse->getFile()->getPathname();
        $this->assertSame('PK', substr(file_get_contents($file), 0, 2), 'an xlsx is a zip file');

        $p = $this->get('/api/reports/profit-loss?format=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $p->getContent());
        $this->assertStringContainsString('.pdf', $p->headers->get('Content-Disposition'));
    }

    public function test_report_permissions_and_validation(): void
    {
        $this->as('Pharmacist');
        $ids = array_column($this->getJson('/api/reports')->assertOk()->json(), 'id');
        sort($ids);
        $this->assertSame(['controlled-register', 'expiry', 'stock-value'], $ids);
        $this->getJson('/api/reports/stock-value')->assertOk();
        $this->getJson('/api/reports/sales')->assertForbidden();
        $this->getJson('/api/reports/profit-loss')->assertForbidden();
        $this->getJson('/api/reports/nope')->assertNotFound();
        foreach (['Cashier', 'Delivery'] as $role) {
            $this->as($role);
            $this->getJson('/api/reports/sales')->assertForbidden();
        }
        $this->as('Admin');
        $this->getJson('/api/reports/sales?group_by=weird')->assertUnprocessable();
        $this->getJson('/api/reports/sales?from=2026-11-10&to=2026-11-01')->assertUnprocessable();
        $this->getJson('/api/reports/expiry?days=45')->assertUnprocessable();
        $this->assertCount(9, $this->getJson('/api/reports')->json());
    }

    // ---- dashboard ----

    public function test_dashboard_per_role(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
        $this->fixture();
        $d = $this->getJson('/api/dashboard')->assertOk();
        $d->assertJsonPath('sales.today.total', '25.00')->assertJsonPath('sales.today.bills', 2)->assertJsonCount(14, 'chart');
        $this->assertSame('25.00', end($d->json()['chart'])['total']);
        $this->assertSame(2, $d->json('stock.medicines'));

        $this->as('Pharmacist');
        $p = $this->getJson('/api/dashboard')->assertOk();
        foreach (['sales', 'chart', 'top_sellers', 'dues'] as $k) {
            $this->assertNull($p->json($k), "$k hidden from a pharmacist");
        }
        $this->assertNotNull($p->json('stock'));

        $this->as('Cashier');
        $c = $this->getJson('/api/dashboard')->assertOk();
        $this->assertNotNull($c->json('recent_sales'));
        $this->assertNull($c->json('sales'));
        $this->assertNull($c->json('stock'));

        $this->as('Delivery');
        $del = $this->getJson('/api/dashboard')->assertOk();
        $this->assertNotNull($del->json('orders'));
        $this->assertNull($del->json('recent_sales'));
    }

    public function test_empty_shop_dashboard_shows_zeros(): void
    {
        Batch::query()->update(['qty_available' => 0]);
        $this->as('Admin');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('sales.today.total', '0.00')->assertJsonPath('stock.out', 2)->assertJsonPath('stock.low', 0);
    }
}
