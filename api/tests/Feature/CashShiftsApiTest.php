<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CashShift;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

class CashShiftsApiTest extends TestCase
{
    use OpensShifts;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PosDemoSeeder::class);
    }

    /** A signed-in user WITHOUT a shift: each test opens shifts through the API. */
    private function actingAsRole(string $role, ?string $name = null): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create(['name' => $name ?? $role.' User']);
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function openShift(string $cash = '500'): array
    {
        return $this->postJson('/api/shifts/open', ['opening_cash' => $cash])->assertCreated()->json();
    }

    private function napa(): Medicine
    {
        return Medicine::where('name', 'Napa')->firstOrFail();
    }

    private function sell(array $payments, string $unit = 'box', int $qty = 1)
    {
        return $this->postJson('/api/pos/sales', [
            'items' => [['medicine_id' => $this->napa()->id, 'sale_unit' => $unit, 'quantity' => $qty]],
            'payments' => $payments,
        ]);
    }

    private function cash(float|int $amount): array
    {
        return [['method' => 'cash', 'amount' => $amount]];
    }

    private function close(array $shift, string $counted = '0', ?string $notes = null)
    {
        return $this->postJson("/api/shifts/{$shift['id']}/close", array_filter(['counted_cash' => $counted, 'notes' => $notes], fn ($v) => $v !== null));
    }

    // ---- access ----

    public function test_shift_endpoints_need_login_and_a_role(): void
    {
        $this->getJson('/api/shifts/current')->assertUnauthorized();
        $this->postJson('/api/shifts/open', ['opening_cash' => 10])->assertUnauthorized();
        $this->getJson('/api/shifts')->assertUnauthorized();

        $this->actingAsRole('Delivery');
        $this->getJson('/api/shifts/current')->assertForbidden();
        $this->postJson('/api/shifts/open', ['opening_cash' => 10])->assertForbidden();
        $this->getJson('/api/shifts')->assertForbidden();
    }

    // ---- opening ----

    public function test_a_cashier_opens_a_shift_with_opening_cash(): void
    {
        $cashier = $this->actingAsRole('Cashier');

        $this->getJson('/api/shifts/current')->assertOk()->assertJsonPath('shift', null);

        $shift = $this->postJson('/api/shifts/open', ['opening_cash' => '500.50'])->assertCreated()
            ->assertJsonPath('status', 'open')
            ->assertJsonPath('opening_cash', '500.50')
            ->assertJsonPath('user.name', 'Cashier User')
            ->assertJsonPath('expected_cash', '500.50')
            ->assertJsonPath('sales_count', 0)
            ->json();

        $this->getJson('/api/shifts/current')->assertOk()->assertJsonPath('shift.id', $shift['id']);
        $this->assertDatabaseHas('cash_shifts', ['id' => $shift['id'], 'user_id' => $cashier->id, 'status' => 'open']);
    }

    public function test_opening_cash_is_validated(): void
    {
        $this->actingAsRole('Cashier');

        $this->postJson('/api/shifts/open', [])->assertUnprocessable()->assertJsonValidationErrors('opening_cash');
        $this->postJson('/api/shifts/open', ['opening_cash' => -1])->assertUnprocessable()->assertJsonValidationErrors('opening_cash');
        $this->postJson('/api/shifts/open', ['opening_cash' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('opening_cash');
        $this->postJson('/api/shifts/open', ['opening_cash' => 0])->assertCreated();   // an empty drawer is fine
    }

    public function test_a_user_can_have_only_one_open_shift(): void
    {
        $cashier = $this->actingAsRole('Cashier');
        $this->openShift();

        $this->postJson('/api/shifts/open', ['opening_cash' => 100])->assertUnprocessable()->assertJsonValidationErrors('shift');
        $this->assertSame(1, CashShift::count());

        // Someone else has their own.
        $this->actingAsRole('Pharmacist');
        $this->openShift('50');
        $this->assertSame(2, CashShift::count());
        $this->assertNotNull($cashier);
    }

    public function test_the_database_itself_allows_one_open_shift_per_user(): void
    {
        $cashier = $this->actingAsRole('Cashier');
        $this->openShiftFor($cashier);

        $this->expectException(QueryException::class);
        $this->openShiftFor($cashier);     // e.g. two requests racing past the check
    }

    public function test_a_closed_shift_lets_the_user_open_another(): void
    {
        $this->actingAsRole('Cashier');
        $first = $this->openShift();
        $this->close($first, '500')->assertOk();

        $second = $this->openShift('200');

        $this->assertNotSame($first['id'], $second['id']);
        $this->assertSame(2, CashShift::count());
    }

    // ---- selling needs a shift ----

    public function test_a_sale_needs_an_open_shift(): void
    {
        $this->actingAsRole('Cashier');
        $stock = (int) Batch::where('medicine_id', $this->napa()->id)->sum('qty_available');

        $this->sell($this->cash(200))->assertUnprocessable()->assertJsonValidationErrors('shift');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame($stock, (int) Batch::where('medicine_id', $this->napa()->id)->sum('qty_available'));
        $this->assertDatabaseCount('stock_movements', count(PosDemoSeeder::batchKeys()));   // only the demo purchases
    }

    public function test_every_sale_is_linked_to_the_sellers_open_shift(): void
    {
        $cashier = $this->actingAsRole('Cashier');
        $shift = $this->openShift();
        $sale = $this->sell($this->cash(200))->assertCreated()->json();

        $this->assertSame($shift['id'], Sale::findOrFail($sale['id'])->cash_shift_id);

        // Another user's sales go to their own shift, not this one.
        $this->actingAsRole('Pharmacist');
        $other = $this->openShift('0');
        $otherSale = $this->sell($this->cash(200))->assertCreated()->json();
        $this->assertSame($other['id'], Sale::findOrFail($otherSale['id'])->cash_shift_id);
        $this->assertNotNull($cashier);
    }

    public function test_selling_stops_once_the_shift_is_closed(): void
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift();
        $this->sell($this->cash(200))->assertCreated();
        $this->close($shift, '620')->assertOk();

        $this->sell($this->cash(200))->assertUnprocessable()->assertJsonValidationErrors('shift');
        $this->assertDatabaseCount('sales', 1);
    }

    // ---- figures ----

    private function tradeThroughTheDay(): array
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift('500');
        $a = $this->sell($this->cash(200))->assertCreated()->json();                     // 120 box, cash tendered 200 (change 80)
        $this->sell([['method' => 'bkash', 'amount' => 60, 'reference' => 'TRX-S1'], ['method' => 'cash', 'amount' => 60]])->assertCreated();   // 120
        $this->sell([['method' => 'card', 'amount' => 12, 'reference' => 'CARD-S1']], 'strip')->assertCreated();                                 // 12

        return [$shift, $a];
    }

    public function test_live_figures_show_takings_by_method_and_expected_cash(): void
    {
        [$shift] = $this->tradeThroughTheDay();

        $live = $this->getJson('/api/shifts/current')->assertOk()->json('shift');

        $this->assertSame(3, $live['sales_count']);
        $this->assertSame('252.00', $live['sales_total']);
        // Cash is what the drawer received: 120 (200 handed over, 80 change) + 60.
        $this->assertSame('180.00', $live['methods']['cash']['sales']);
        $this->assertSame('60.00', $live['methods']['bkash']['sales']);
        $this->assertSame('12.00', $live['methods']['card']['sales']);
        $this->assertSame('0.00', $live['methods']['nagad']['sales']);
        $this->assertSame('680.00', $live['expected_cash']);                              // 500 + 180
        $this->assertSame($shift['id'], $live['id']);
    }

    public function test_cash_refunds_reduce_expected_cash(): void
    {
        [$shift, $sale] = $this->tradeThroughTheDay();

        // A manager without a drawer of their own refunds half of the first sale: 60 cash, out of the sale's open shift.
        $this->actingAsRole('Manager');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'unit', 'quantity' => 50]]])
            ->assertCreated()->assertJsonPath('refund_total', '60.00');

        $this->actingAs(User::find($shift['user']['id']));
        $live = $this->getJson('/api/shifts/current')->json('shift');
        $this->assertSame('60.00', $live['methods']['cash']['refunds']);
        $this->assertSame('120.00', $live['methods']['cash']['net']);
        $this->assertSame('620.00', $live['expected_cash']);                              // 500 + 180 - 60
    }

    public function test_closing_saves_expected_counted_and_the_difference(): void
    {
        [$shift, $sale] = $this->tradeThroughTheDay();
        $this->actingAsRole('Manager');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'unit', 'quantity' => 50]]])->assertCreated();
        $this->actingAs(User::find($shift['user']['id']));

        // The drawer holds 615 but should hold 620: 5 short.
        $closed = $this->close($shift, '615', 'Two coins missing')->assertOk()->json();

        $this->assertSame('closed', $closed['status']);
        $this->assertSame('620.00', $closed['expected_cash']);
        $this->assertSame('615.00', $closed['counted_cash']);
        $this->assertSame('-5.00', $closed['difference']);
        $this->assertSame('Two coins missing', $closed['notes']);
        $this->assertNotNull($closed['closed_at']);

        $row = CashShift::findOrFail($shift['id']);
        $this->assertSame('620.00', $row->expected_cash);
        $this->assertSame('60.00', $row->expected_bkash);
        $this->assertSame('12.00', $row->expected_card);
        $this->assertSame('0.00', $row->expected_nagad);
        $this->assertSame('60.00', $row->cash_refunds);
        $this->assertSame('-5.00', $row->difference);
        $this->assertNull($row->open_user_id);
        $this->getJson('/api/shifts/current')->assertJsonPath('shift', null);
    }

    public function test_an_overage_is_a_positive_difference(): void
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift('100');
        $this->sell($this->cash(120))->assertCreated();                                   // expected 220

        $this->close($shift, '225.50')->assertOk()->assertJsonPath('expected_cash', '220.00')->assertJsonPath('difference', '5.50');
    }

    public function test_the_card_bkash_and_nagad_figures_are_net_of_refunds(): void
    {
        $cashier = $this->actingAsRole('Cashier');
        $shift = $this->openShift('0');
        $sale = $this->sell([['method' => 'bkash', 'amount' => 120, 'reference' => 'TRX-N1']])->assertCreated()->json();
        $this->sell([['method' => 'nagad', 'amount' => 12, 'reference' => 'NG-N1']], 'strip')->assertCreated();

        $this->actingAsRole('Manager');
        $this->openShift('0');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'strip', 'quantity' => 2]]])
            ->assertCreated()->assertJsonPath('refund_total', '24.00');

        // The bKash refund was paid by the manager, so it shows on the manager's shift.
        $manager = CashShift::where('status', 'open')->where('user_id', '!=', $cashier->id)->firstOrFail();
        $this->assertSame('-24.00', $this->getJson("/api/shifts/{$manager->id}")->json('methods.bkash.net'));

        $this->actingAs($cashier);
        $closed = $this->close($shift, '0')->assertOk()->json();
        $this->assertSame('120.00', $closed['methods']['bkash']['sales']);
        $this->assertSame('12.00', $closed['methods']['nagad']['net']);
    }

    // ---- who can close ----

    public function test_only_the_owner_a_manager_or_an_admin_can_close_a_shift(): void
    {
        $this->actingAsRole('Cashier', 'Owner');
        $shift = $this->openShift();

        $this->actingAsRole('Cashier', 'Other Cashier');
        $this->close($shift, '500')->assertForbidden();
        $this->actingAsRole('Pharmacist');
        $this->close($shift, '500')->assertForbidden();
        $this->assertSame('open', CashShift::find($shift['id'])->status);

        $this->actingAsRole('Manager');
        $this->close($shift, '500')->assertOk()->assertJsonPath('status', 'closed');
    }

    public function test_a_shift_cannot_be_closed_twice(): void
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift();
        $this->close($shift, '500')->assertOk();

        $this->close($shift, '999')->assertUnprocessable()->assertJsonValidationErrors('shift');
        $this->assertSame('500.00', CashShift::find($shift['id'])->counted_cash);
    }

    public function test_the_counted_cash_is_validated(): void
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift();

        $this->postJson("/api/shifts/{$shift['id']}/close", [])->assertUnprocessable()->assertJsonValidationErrors('counted_cash');
        $this->close($shift, '-5')->assertUnprocessable()->assertJsonValidationErrors('counted_cash');
        $this->close($shift, 'lots')->assertUnprocessable()->assertJsonValidationErrors('counted_cash');
        $this->assertSame('open', CashShift::find($shift['id'])->status);
    }

    // ---- refunds and shifts ----

    public function test_a_cash_refund_comes_out_of_the_refunding_users_own_shift(): void
    {
        $this->actingAsRole('Cashier');
        $cashierShift = $this->openShift('500');
        $sale = $this->sell($this->cash(120))->assertCreated()->json();

        $this->actingAsRole('Manager');
        $managerShift = $this->openShift('100');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'strip', 'quantity' => 3]]])
            ->assertCreated()->assertJsonPath('refund_total', '36.00');

        $this->assertSame('64.00', $this->getJson("/api/shifts/{$managerShift['id']}")->json('expected_cash'));     // 100 - 36
        $this->actingAs(User::find($cashierShift['user']['id']));
        $this->assertSame('620.00', $this->getJson('/api/shifts/current')->json('shift.expected_cash'));            // 500 + 120, untouched
    }

    public function test_a_cash_refund_needs_an_open_shift_somewhere(): void
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift('0');
        $sale = $this->sell($this->cash(120))->assertCreated()->json();
        $this->close($shift, '120')->assertOk();            // the sale's own shift is now closed

        $this->actingAsRole('Manager');                      // and the manager has none open
        $stock = (int) Batch::where('medicine_id', $this->napa()->id)->sum('qty_available');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('shift');

        // Nothing happened: no stock back, no return.
        $this->assertSame($stock, (int) Batch::where('medicine_id', $this->napa()->id)->sum('qty_available'));
        $this->assertDatabaseCount('sale_returns', 0);

        $this->openShift('100');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]]])->assertCreated();
    }

    public function test_a_card_refund_does_not_need_a_shift(): void
    {
        $this->actingAsRole('Cashier');
        $shift = $this->openShift('0');
        $sale = $this->sell([['method' => 'card', 'amount' => 120, 'reference' => 'CARD-X1']])->assertCreated()->json();
        $this->close($shift, '0')->assertOk();

        $this->actingAsRole('Manager');
        $this->postJson("/api/sales/{$sale['id']}/returns", ['items' => [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('refund_total', '12.00');
    }

    // ---- history ----

    public function test_history_shows_a_cashier_only_their_own_shifts_and_a_manager_all(): void
    {
        $a = $this->actingAsRole('Cashier', 'Anwar');
        $this->close($this->openShift('10'), '10');
        $this->openShift('20');
        $this->actingAsRole('Cashier', 'Babul');
        $this->openShift('30');

        $this->actingAs($a);
        $mine = $this->getJson('/api/shifts')->assertOk()->json('data');
        $this->assertSame(['20.00', '10.00'], array_column($mine, 'opening_cash'));         // newest first
        $this->assertSame(['Anwar', 'Anwar'], array_column(array_column($mine, 'user'), 'name'));

        $this->actingAsRole('Manager');
        $all = $this->getJson('/api/shifts')->json('data');
        $this->assertCount(3, $all);
        $this->assertCount(1, $this->getJson('/api/shifts?status=closed')->json('data'));
        $this->assertCount(2, $this->getJson('/api/shifts?status=open')->json('data'));
        $this->assertCount(2, $this->getJson('/api/shifts?user_id='.$a->id)->json('data'));
        $this->getJson('/api/shifts?status=bogus')->assertUnprocessable();

        // A cashier cannot widen the list with user_id.
        $this->actingAs($a);
        $this->assertCount(2, $this->getJson('/api/shifts?user_id=999')->json('data'));
    }

    public function test_history_can_be_filtered_by_dhaka_day(): void
    {
        $this->actingAsRole('Manager');
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'UTC'));
        $this->close($this->openShift('1'), '1');
        Carbon::setTestNow(Carbon::parse('2026-11-18 20:30:00', 'UTC'));      // 02:30 on the 19th in Dhaka
        $this->openShift('2');
        Carbon::setTestNow();

        $opening = fn (string $q) => array_column($this->getJson('/api/shifts?'.$q)->json('data'), 'opening_cash');
        $this->assertSame(['1.00'], $opening('from=2026-11-18&to=2026-11-18'));
        $this->assertSame(['2.00'], $opening('from=2026-11-19&to=2026-11-19'));
        $this->getJson('/api/shifts?from=2026-11-19&to=2026-11-01')->assertUnprocessable();
    }

    public function test_a_cashier_cannot_open_someone_elses_shift_details(): void
    {
        $this->actingAsRole('Cashier', 'Owner');
        $shift = $this->openShift();
        $this->getJson("/api/shifts/{$shift['id']}")->assertOk();

        $this->actingAsRole('Cashier', 'Snoop');
        $this->getJson("/api/shifts/{$shift['id']}")->assertForbidden();

        $this->actingAsRole('Manager');
        $this->getJson("/api/shifts/{$shift['id']}")->assertOk()->assertJsonPath('user.name', 'Owner');
    }
}
