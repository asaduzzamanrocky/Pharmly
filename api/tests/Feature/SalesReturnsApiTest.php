<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\ControlledDrugRegister;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnRefund;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

class SalesReturnsApiTest extends TestCase
{
    use OpensShifts;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PosDemoSeeder::class);
    }

    private function actingAsRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create(['name' => $role.' User']);
        $user->assignRole($role);
        if ($role !== 'Delivery') {
            $this->openShiftFor($user);
        }
        $this->actingAs($user);

        return $user;
    }

    private function napa(): Medicine
    {
        return Medicine::where('name', 'Napa')->firstOrFail();
    }

    private function line(string $unit, int $qty, ?Medicine $m = null): array
    {
        return ['medicine_id' => ($m ?? $this->napa())->id, 'sale_unit' => $unit, 'quantity' => $qty];
    }

    /** Sell as a cashier, then return to being whoever the test needs. */
    private function sell(array $items, array $extra = []): array
    {
        $this->actingAsRole('Cashier');
        Setting::updateOrCreate(['key' => 'max_discount_percent'], ['value' => '100']);   // these tests are about returns, not the discount cap

        return $this->postJson('/api/pos/sales', array_merge([
            'items' => $items,
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ], $extra))->assertCreated()->json();
    }

    private function giveBack(array $sale, array $items, array $extra = [])
    {
        return $this->postJson("/api/sales/{$sale['id']}/returns", array_merge(['items' => $items], $extra));
    }

    private function batchQty(string $no): int
    {
        return (int) Batch::where('batch_no', $no)->value('qty_available');
    }

    private function refundsOf(array $response): array
    {
        return collect($response['refunds'])->mapWithKeys(fn ($r) => [$r['method'] => $r['amount']])->all();
    }

    // ---- sales list ----

    public function test_sales_endpoints_need_login_and_a_role(): void
    {
        $this->getJson('/api/sales')->assertUnauthorized();
        $this->getJson('/api/sales/1')->assertUnauthorized();
        $this->postJson('/api/sales/1/returns', [])->assertUnauthorized();

        $this->actingAsRole('Delivery');
        $this->getJson('/api/sales')->assertForbidden();
    }

    public function test_sales_can_be_found_by_invoice_customer_phone_or_name(): void
    {
        $karim = Customer::create(['name' => 'Karim Uddin', 'phone' => '01712345678']);
        $salma = Customer::create(['name' => 'Salma Begum', 'phone' => '01898765432']);
        $a = $this->sell([$this->line('strip', 1)], ['customer_id' => $karim->id]);
        $b = $this->sell([$this->line('unit', 3)], ['customer_id' => $salma->id]);
        $c = $this->sell([$this->line('unit', 1)]);   // walk-in

        $this->actingAsRole('Cashier');
        $find = fn (string $q) => array_column($this->getJson('/api/sales?search='.urlencode($q))->assertOk()->json('data'), 'invoice_no');

        $this->assertSame([$a['invoice_no']], $find($a['invoice_no']));
        $this->assertSame([$c['invoice_no']], $find(substr($c['invoice_no'], -6)));
        $this->assertSame([$a['invoice_no']], $find('345678'));
        $this->assertSame([$a['invoice_no']], $find('+880 1712'));        // phone typed in another format
        $this->assertSame([$b['invoice_no']], $find('salma'));
        $this->assertSame([], $find('nobody'));
        $this->assertCount(3, $this->getJson('/api/sales')->json('data'));
        // Newest first.
        $this->assertSame([$c['invoice_no'], $b['invoice_no'], $a['invoice_no']], array_column($this->getJson('/api/sales')->json('data'), 'invoice_no'));
    }

    public function test_sales_list_rows_and_filters(): void
    {
        $karim = Customer::create(['name' => 'Karim Uddin', 'phone' => '01712345678']);
        $sale = $this->sell([$this->line('strip', 2)], ['customer_id' => $karim->id, 'payments' => [['method' => 'bkash', 'amount' => 24, 'reference' => 'TRX-L1']]]);
        $this->sell([$this->line('unit', 1)]);

        $manager = $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]])->assertCreated();

        $rows = collect($this->getJson('/api/sales')->json('data'))->keyBy('invoice_no');
        $row = $rows[$sale['invoice_no']];
        $this->assertSame('24.00', $row['total']);
        $this->assertSame('12.00', $row['refunded_total']);
        $this->assertSame('partially_returned', $row['status']);
        $this->assertSame(['bkash'], $row['payment_methods']);
        $this->assertSame('Karim Uddin', $row['customer']['name']);
        $this->assertSame('Cashier User', $row['cashier']);
        $this->assertSame(1, $row['items_count']);

        $this->assertCount(1, $this->getJson('/api/sales?status=partially_returned')->json('data'));
        $this->assertCount(1, $this->getJson('/api/sales?status=completed')->json('data'));
        $this->assertCount(0, $this->getJson('/api/sales?status=returned')->json('data'));
        $this->getJson('/api/sales?status=bogus')->assertUnprocessable();
        $this->assertNotNull($manager);
    }

    public function test_sales_can_be_filtered_by_dhaka_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'UTC'));
        $early = $this->sell([$this->line('unit', 1)]);
        Carbon::setTestNow(Carbon::parse('2026-11-18 20:30:00', 'UTC'));   // already the 19th in Dhaka
        $late = $this->sell([$this->line('unit', 1)]);
        Carbon::setTestNow();

        $this->actingAsRole('Cashier');
        $day = fn (string $d) => array_column($this->getJson("/api/sales?from={$d}&to={$d}")->json('data'), 'invoice_no');

        $this->assertSame([$early['invoice_no']], $day('2026-11-18'));
        $this->assertSame([$late['invoice_no']], $day('2026-11-19'));
        $this->getJson('/api/sales?from=2026-11-19&to=2026-11-01')->assertUnprocessable();
    }

    public function test_sale_detail_has_lines_batches_payments_and_returns(): void
    {
        $sale = $this->sell([$this->line('box', 1), $this->line('unit', 3)], [
            'payments' => [['method' => 'bkash', 'amount' => 100, 'reference' => 'TRX-D1'], ['method' => 'cash', 'amount' => 50]],
        ]);

        $this->actingAsRole('Cashier');
        $detail = $this->getJson("/api/sales/{$sale['id']}")->assertOk()->json();

        $this->assertSame($sale['invoice_no'], $detail['invoice_no']);
        $this->assertSame('completed', $detail['status']);
        $this->assertCount(2, $detail['lines']);
        $box = $detail['lines'][0];
        $this->assertSame('box', $box['sale_unit']);
        $this->assertSame(100, $box['unit_size']);
        $this->assertSame(100, $box['base_qty']);
        $this->assertSame(100, $box['remaining_base_qty']);
        $this->assertSame('120.00', $box['line_total']);
        $this->assertSame(['NAPA-24A', 'NAPA-24B'], array_column($box['batches'], 'batch_no'));   // one line, two batches
        $this->assertSame(10, $box['medicine']['units_per_strip']);
        $this->assertSame('3.60', $detail['lines'][1]['line_total']);
        $this->assertSame(['bkash', 'cash'], array_column($detail['payments'], 'method'));
        $this->assertSame('TRX-D1', $detail['payments'][0]['reference']);
        $this->assertSame([], $detail['returns']);
        // The raw rows a receipt needs.
        $this->assertSame('Napa', $detail['items'][0]['medicine']['name']);
    }

    // ---- who may return ----

    public function test_only_a_manager_or_admin_can_take_a_return(): void
    {
        $sale = $this->sell([$this->line('strip', 1)]);
        $request = [['line_no' => 1, 'unit' => 'unit', 'quantity' => 1]];

        foreach (['Cashier', 'Pharmacist', 'Delivery'] as $role) {
            $this->actingAsRole($role);
            $this->giveBack($sale, $request)->assertForbidden();
        }
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame(530, $this->batchQty('NAPA-24A') + $this->batchQty('NAPA-24B'));

        foreach (['Manager', 'Admin'] as $role) {
            $this->actingAsRole($role);
            $this->giveBack($sale, $request)->assertCreated();
        }
    }

    public function test_the_returns_list_is_for_managers(): void
    {
        $sale = $this->sell([$this->line('strip', 1)]);
        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]], ['reason' => 'Wrong medicine'])->assertCreated();

        $row = $this->getJson('/api/sale-returns')->assertOk()->json('data.0');
        $this->assertSame($sale['invoice_no'], $row['invoice_no']);
        $this->assertSame('12.00', $row['refund_total']);
        $this->assertSame('Wrong medicine', $row['reason']);
        $this->assertSame('Manager User', $row['user']);
        $this->assertCount(1, $this->getJson('/api/sale-returns?search=wrong')->json('data'));
        $this->assertCount(0, $this->getJson('/api/sale-returns?search=zzz')->json('data'));

        $this->actingAsRole('Cashier');
        $this->getJson('/api/sale-returns')->assertForbidden();
    }

    // ---- stock goes back to the same batch ----

    public function test_a_return_puts_stock_back_into_the_same_batch_with_a_return_movement(): void
    {
        $sale = $this->sell([$this->line('strip', 2)]);                  // 20 tablets, all from NAPA-24A (40)
        $this->assertSame(20, $this->batchQty('NAPA-24A'));

        $manager = $this->actingAsRole('Manager');
        $response = $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]], ['reason' => 'Customer changed mind'])
            ->assertCreated()
            ->assertJsonPath('refund_total', '12.00');

        $this->assertSame(30, $this->batchQty('NAPA-24A'));
        $this->assertSame(500, $this->batchQty('NAPA-24B'));              // untouched

        $return = SaleReturn::findOrFail($response->json('id'));
        $this->assertDatabaseHas('stock_movements', [
            'type' => StockMovement::RETURN, 'quantity' => 10, 'batch_id' => Batch::where('batch_no', 'NAPA-24A')->value('id'),
            'user_id' => $manager->id, 'reference_type' => $return->getMorphClass(), 'reference_id' => $return->id,
        ]);
        $this->assertSame(10, SaleItem::where('sale_id', $sale['id'])->value('returned_qty'));
        $this->assertSame('partially_returned', Sale::find($sale['id'])->status);
        $this->assertSame('Customer changed mind', $return->reason);
        $this->assertSame($manager->id, $return->user_id);
    }

    public function test_a_line_taken_from_two_batches_goes_back_into_each_of_them(): void
    {
        $sale = $this->sell([$this->line('box', 1)]);                    // 40 from NAPA-24A, 60 from NAPA-24B
        $this->assertSame([0, 440], [$this->batchQty('NAPA-24A'), $this->batchQty('NAPA-24B')]);

        $this->actingAsRole('Manager');
        // 70 tablets back: the last batch sold from is refilled first (60), the rest goes to the first (10).
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 70]])->assertCreated()->assertJsonPath('refund_total', '84.00');
        $this->assertSame([10, 500], [$this->batchQty('NAPA-24A'), $this->batchQty('NAPA-24B')]);

        // The last 30 tablets finish the job and every batch is back where it started.
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 30]])->assertCreated()->assertJsonPath('refund_total', '36.00');
        $this->assertSame([40, 500], [$this->batchQty('NAPA-24A'), $this->batchQty('NAPA-24B')]);
        $this->assertSame('returned', Sale::find($sale['id'])->status);
    }

    public function test_a_return_can_be_in_a_different_unit_from_the_sale(): void
    {
        $sale = $this->sell([$this->line('box', 1)]);

        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 3]])->assertCreated()->assertJsonPath('refund_total', '36.00');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 5]])->assertCreated()->assertJsonPath('refund_total', '6.00');

        $detail = $this->getJson("/api/sales/{$sale['id']}")->json();
        $this->assertSame(35, $detail['lines'][0]['returned_base_qty']);
        $this->assertSame(65, $detail['lines'][0]['remaining_base_qty']);
        $this->assertCount(2, $detail['returns']);
    }

    public function test_an_expired_batch_still_takes_its_stock_back(): void
    {
        $sale = $this->sell([$this->line('strip', 1)]);
        Batch::where('batch_no', 'NAPA-24A')->update(['expiry_date' => now()->subDays(2)->toDateString()]);

        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]])->assertCreated();

        $this->assertSame(40, $this->batchQty('NAPA-24A'));
        $this->assertSame('expired', Batch::where('batch_no', 'NAPA-24A')->first()->status);   // it is back, but not sellable
    }

    // ---- limits ----

    public function test_you_cannot_return_more_than_was_sold(): void
    {
        $sale = $this->sell([$this->line('strip', 1)]);                  // 10 tablets
        $this->actingAsRole('Manager');
        $before = $this->batchQty('NAPA-24A');

        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 2]])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 11]])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');

        $this->assertSame($before, $this->batchQty('NAPA-24A'));
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame(0, SaleItem::where('sale_id', $sale['id'])->value('returned_qty'));
    }

    public function test_the_limit_counts_earlier_returns(): void
    {
        $sale = $this->sell([$this->line('strip', 1)]);
        $this->actingAsRole('Manager');

        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 6]])->assertCreated();
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 5]])->assertUnprocessable();   // only 4 left
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 4]])->assertCreated();
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 1]])->assertUnprocessable();   // all returned

        $this->assertSame(40, $this->batchQty('NAPA-24A'));
        $this->assertDatabaseCount('sale_returns', 2);
    }

    public function test_a_failed_return_changes_nothing(): void
    {
        $sale = $this->sell([$this->line('strip', 1), $this->line('unit', 2)]);
        $this->actingAsRole('Manager');
        $stock = $this->batchQty('NAPA-24A');

        // First line is fine, the second asks for more than was sold: the whole return is refused.
        $this->giveBack($sale, [
            ['line_no' => 1, 'unit' => 'unit', 'quantity' => 5],
            ['line_no' => 2, 'unit' => 'unit', 'quantity' => 3],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.1.quantity');

        $this->assertSame($stock, $this->batchQty('NAPA-24A'));
        $this->assertSame(0, SaleItem::where('sale_id', $sale['id'])->sum('returned_qty'));
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertDatabaseCount('sale_return_items', 0);
        $this->assertSame(0, StockMovement::where('type', StockMovement::RETURN)->count());
        $this->assertSame('completed', Sale::find($sale['id'])->status);
    }

    public function test_return_input_is_validated(): void
    {
        $sale = $this->sell([$this->line('strip', 1)]);
        $this->actingAsRole('Manager');
        $ok = ['line_no' => 1, 'unit' => 'unit', 'quantity' => 1];

        $this->giveBack($sale, [])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->giveBack($sale, [array_merge($ok, ['quantity' => 0])])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->giveBack($sale, [array_merge($ok, ['quantity' => -2])])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->giveBack($sale, [array_merge($ok, ['unit' => 'carton'])])->assertUnprocessable()->assertJsonValidationErrors('items.0.unit');
        $this->giveBack($sale, [array_merge($ok, ['line_no' => 7])])->assertUnprocessable()->assertJsonValidationErrors('items.0.line_no');
        $this->giveBack($sale, [$ok, $ok])->assertUnprocessable();                                    // same line twice
        $this->giveBack($sale, [$ok], ['reason' => str_repeat('x', 300)])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_a_pack_the_medicine_does_not_have_cannot_be_used(): void
    {
        $syrup = Medicine::create([
            'name' => 'Single Bottle', 'dosage_form' => 'Syrup', 'strength' => '100 ml',
            'unit_id' => Unit::first()->id, 'selling_price' => '50.00', 'mrp' => '55.00', 'tax_rate' => 0, 'is_active' => true,
        ]);
        app(StockService::class)->receive($syrup, ['batch_no' => 'SB-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 10]);
        $sale = $this->sell([$this->line('unit', 2, $syrup)]);

        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]])->assertUnprocessable()->assertJsonValidationErrors('items.0.unit');
    }

    // ---- money ----

    public function test_the_refund_goes_back_by_the_original_payment_methods(): void
    {
        // 120.00 bill: bKash 100 + cash 50 tendered (so cash applied 20, change 30).
        $sale = $this->sell([$this->line('box', 1)], ['payments' => [
            ['method' => 'bkash', 'amount' => 100, 'reference' => 'TRX-R1'],
            ['method' => 'cash', 'amount' => 50],
        ]]);

        $this->actingAsRole('Manager');
        $first = $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 50]])->assertCreated()->json();
        $this->assertSame('60.00', $first['refund_total']);
        $this->assertSame(['bkash' => '50.00', 'cash' => '10.00'], $this->refundsOf($first));

        $second = $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 50]])->assertCreated()->json();
        $this->assertSame(['bkash' => '50.00', 'cash' => '10.00'], $this->refundsOf($second));

        // In total each method got back exactly what it paid, and no more.
        $payments = Payment::where('sale_id', $sale['id'])->get()->keyBy('method');
        $this->assertSame('100.00', number_format((float) SaleReturnRefund::where('payment_id', $payments['bkash']->id)->sum('amount'), 2, '.', ''));
        $this->assertSame('20.00', number_format((float) SaleReturnRefund::where('payment_id', $payments['cash']->id)->sum('amount'), 2, '.', ''));

        $detail = $this->getJson("/api/sales/{$sale['id']}")->json();
        $this->assertSame(['100.00', '20.00'], array_column($detail['payments'], 'refunded'));
        $this->assertSame('returned', $detail['status']);
    }

    public function test_a_card_sale_is_refunded_to_the_card(): void
    {
        $sale = $this->sell([$this->line('strip', 1)], ['payments' => [['method' => 'card', 'amount' => 12, 'reference' => 'CARD-77']]]);

        $this->actingAsRole('Manager');
        $response = $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]])->assertCreated()->json();

        $this->assertSame(['card' => '12.00'], $this->refundsOf($response));
    }

    public function test_the_bills_discount_is_shared_by_the_refund(): void
    {
        $sale = $this->sell([$this->line('box', 1)], ['discount' => 12, 'payments' => [['method' => 'cash', 'amount' => 108]]]);   // 120 - 12
        $this->assertSame('108.00', $sale['total']);

        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 50]])->assertCreated()->assertJsonPath('refund_total', '54.00');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 50]])->assertCreated()->assertJsonPath('refund_total', '54.00');
    }

    public function test_tax_is_refunded_with_the_goods(): void
    {
        Setting::updateOrCreate(['key' => 'prices_include_vat'], ['value' => '0']);   // these tests are about VAT added on top
        $taxed = Medicine::create([
            'name' => 'Taxed Syrup', 'dosage_form' => 'Syrup', 'strength' => '100 ml',
            'unit_id' => Unit::first()->id, 'selling_price' => '10.00', 'mrp' => '12.00', 'tax_rate' => '5.00', 'is_active' => true,
        ]);
        app(StockService::class)->receive($taxed, ['batch_no' => 'TX-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 10]);
        $sale = $this->sell([$this->line('unit', 2, $taxed)]);
        $this->assertSame('21.00', $sale['total']);

        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 1]])->assertCreated()->assertJsonPath('refund_total', '10.50');
    }

    public function test_many_small_returns_never_refund_more_than_was_paid(): void
    {
        // 7 tablets = 8.40, less 1.00 discount = 7.40. One tablet at a time rounds oddly (1.057...).
        $sale = $this->sell([$this->line('unit', 7)], ['discount' => 1, 'payments' => [['method' => 'cash', 'amount' => 7.40]]]);
        $this->assertSame('7.40', $sale['total']);

        $this->actingAsRole('Manager');
        $sum = 0;
        for ($i = 1; $i <= 7; $i++) {
            $refund = (float) $this->giveBack($sale, [['line_no' => 1, 'unit' => 'unit', 'quantity' => 1]])->assertCreated()->json('refund_total');
            $this->assertGreaterThanOrEqual(0, $refund);
            $sum = round($sum + $refund, 2);
            $this->assertLessThanOrEqual(7.40, $sum);
        }

        $this->assertSame(7.40, $sum);                                    // the last return absorbs the rounding
        $this->assertSame('returned', Sale::find($sale['id'])->status);
        $this->assertSame(7.4, round((float) SaleReturn::where('sale_id', $sale['id'])->sum('refund_total'), 2));
    }

    // ---- other ----

    public function test_a_controlled_sale_can_be_returned_and_the_register_is_left_alone(): void
    {
        $diazepam = Medicine::create([
            'name' => 'Diazepam', 'dosage_form' => 'Tablet', 'strength' => '5 mg', 'unit_id' => Unit::first()->id,
            'units_per_strip' => 10, 'selling_price' => '3.00', 'mrp' => '3.50', 'tax_rate' => 0, 'is_controlled' => true, 'is_active' => true,
        ]);
        app(StockService::class)->receive($diazepam, ['batch_no' => 'DZ-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 50]);
        $doctor = Doctor::create(['name' => 'Dr. Rahman', 'registration_no' => 'A-1']);

        $this->actingAsRole('Pharmacist');
        $sale = $this->postJson('/api/pos/sales', [
            'items' => [['medicine_id' => $diazepam->id, 'sale_unit' => 'strip', 'quantity' => 1, 'pharmacist_confirmed' => true]],
            'payments' => [['method' => 'cash', 'amount' => 30]],
            'controlled' => ['patient_name' => 'Karim', 'patient_phone' => '01712345678', 'doctor_id' => $doctor->id],
        ])->assertCreated()->json();
        $entry = ControlledDrugRegister::firstOrFail()->toArray();

        $this->actingAsRole('Manager');
        $this->giveBack($sale, [['line_no' => 1, 'unit' => 'strip', 'quantity' => 1]])->assertCreated();

        $this->assertSame(50, $this->batchQty('DZ-1'));
        $this->assertSame(1, ControlledDrugRegister::count());
        $this->assertSame($entry, ControlledDrugRegister::firstOrFail()->toArray());   // what was dispensed stays on record
    }
}
