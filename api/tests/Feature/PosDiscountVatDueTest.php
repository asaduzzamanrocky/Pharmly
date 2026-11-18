<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\CustomerDue;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnRefund;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

/** Money rules at the till: VAT modes, bill discounts, returns of discounted sales, and sales on account (due). */
class PosDiscountVatDueTest extends TestCase
{
    use MakesStoreData;
    use OpensShifts;
    use RefreshDatabase;

    private Medicine $vat15;

    private Medicine $vat0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vat15 = $this->medicine('Vatox', ['selling_price' => '2.00', 'tax_rate' => 15]);
        $this->vat0 = $this->medicine('Plainol', ['selling_price' => '1.20', 'tax_rate' => 0]);
        $this->batch($this->vat15, 1000);
        $this->batch($this->vat0, 1000);
    }

    private function as(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $u = User::factory()->create();
        $u->assignRole($role);
        $this->openShiftFor($u);
        $this->actingAs($u);

        return $u;
    }

    private function sell(array $lines, array $extra = [], string $paid = '1000')
    {
        $items = array_map(fn ($l) => ['medicine_id' => $l[0]->id, 'sale_unit' => $l[2] ?? 'unit', 'quantity' => $l[1]], $lines);

        return $this->postJson('/api/pos/sales', array_merge(['items' => $items, 'payments' => [['method' => 'cash', 'amount' => $paid]]], $extra));
    }

    private function returnAll(int $saleId, int $qty, string $reason = 'x')
    {
        $line = $this->getJson("/api/sales/$saleId")->json('lines.0.line_no');

        return $this->postJson("/api/sales/$saleId/returns", ['items' => [['line_no' => $line, 'unit' => 'unit', 'quantity' => $qty]], 'reason' => $reason]);
    }

    private function customer(): Customer
    {
        return Customer::create(['name' => 'Karim', 'phone' => '01711111111']);
    }

    // ---- VAT modes ----

    public function test_inclusive_prices_total_equals_the_sum_of_prices(): void
    {
        $this->as('Cashier');
        $this->sell([[$this->vat15, 10]])->assertCreated()
            ->assertJsonPath('total', '20.00')->assertJsonPath('tax_total', '2.61')->assertJsonPath('subtotal', '17.39');
        $sale = Sale::firstOrFail();
        $this->assertTrue((bool) $sale->prices_include_vat);
        $this->assertEqualsWithDelta((float) $sale->subtotal + (float) $sale->tax_total, (float) $sale->total, 0.001);
    }

    public function test_exclusive_prices_add_vat_on_top(): void
    {
        $this->setting('prices_include_vat', '0');
        $this->as('Cashier');
        $this->sell([[$this->vat15, 10]])->assertCreated()
            ->assertJsonPath('subtotal', '20.00')->assertJsonPath('tax_total', '3.00')->assertJsonPath('total', '23.00');
        $this->assertFalse((bool) Sale::firstOrFail()->prices_include_vat);
    }

    public function test_changing_the_setting_later_does_not_change_the_old_sale_or_its_refund(): void
    {
        $this->as('Manager');
        $id = $this->sell([[$this->vat15, 10]])->assertCreated()->json('id');
        $this->setting('prices_include_vat', '0');

        $this->getJson("/api/sales/$id")->assertOk()->assertJsonPath('prices_include_vat', true)->assertJsonPath('total', '20.00');
        $this->returnAll($id, 10)->assertCreated();
        $this->assertEqualsWithDelta(20.0, (float) SaleReturn::firstOrFail()->refund_total, 0.001);
    }

    // ---- discounts ----

    public function test_discount_by_amount_and_by_percent_but_not_both(): void
    {
        $this->as('Manager');
        $this->sell([[$this->vat0, 10]], ['discount' => '2.00'])->assertCreated()->assertJsonPath('total', '10.00');
        $this->sell([[$this->vat0, 10]], ['discount_percent' => 10])->assertCreated()->assertJsonPath('total', '10.80');
        $this->assertSame(10.0, (float) Sale::latest('id')->first()->discount_percent);
        $this->sell([[$this->vat0, 10]], ['discount' => '1', 'discount_percent' => 5])->assertUnprocessable();
    }

    public function test_cashier_is_capped_manager_is_not_and_the_override_is_recorded(): void
    {
        $this->setting('max_discount_percent', '10');
        $this->as('Cashier');
        $this->sell([[$this->vat0, 10]], ['discount_percent' => 10.5])->assertUnprocessable()->assertJsonValidationErrors('discount');
        $this->sell([[$this->vat0, 10]], ['discount_percent' => 10])->assertCreated();
        $this->assertNull(Sale::latest('id')->first()->discount_override_by);

        $manager = $this->as('Manager');
        $this->sell([[$this->vat0, 10]], ['discount_percent' => 30])->assertCreated();
        $this->assertSame($manager->id, Sale::latest('id')->first()->discount_override_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sale.discount_override']);
    }

    public function test_discount_cannot_exceed_the_bill(): void
    {
        $this->as('Manager');
        $this->sell([[$this->vat0, 10]], ['discount' => '12.01'])->assertUnprocessable()->assertJsonValidationErrors('discount');
        $this->sell([[$this->vat0, 10]], ['discount' => '12.00'])->assertCreated()->assertJsonPath('total', '0.00');
    }

    public function test_discount_with_vat_and_several_lines_always_adds_up_to_the_paisa(): void
    {
        $this->as('Manager');
        foreach ([true, false] as $inclusive) {
            $this->setting('prices_include_vat', $inclusive ? '1' : '0');
            foreach ([7, 13, 29] as $qty) {
                $res = $this->sell([[$this->vat15, $qty], [$this->vat0, $qty, 'strip']], ['discount_percent' => 7.5])->assertCreated();
                $sale = Sale::findOrFail($res->json('id'));
                $this->assertEqualsWithDelta((float) $sale->subtotal + (float) $sale->tax_total, (float) $sale->total, 0.001);
                $rowSum = $sale->items->sum(fn ($i) => (float) $i->line_total + (float) $i->tax_amount);
                $this->assertEqualsWithDelta((float) $sale->total, $rowSum, 0.001, 'rows add up to the bill after the discount');
            }
        }
    }

    public function test_return_after_a_discounted_sale_refunds_what_was_paid(): void
    {
        $this->as('Manager');
        $r = $this->sell([[$this->vat15, 10]], ['discount_percent' => 10])->assertCreated();   // 20.00 - 2.00 = 18.00
        $r->assertJsonPath('total', '18.00');
        $id = $r->json('id');

        $this->returnAll($id, 4)->assertCreated();
        $this->returnAll($id, 6)->assertCreated();
        $this->assertEqualsWithDelta(18.0, SaleReturn::all()->sum(fn ($x) => (float) $x->refund_total), 0.001);
        $this->returnAll($id, 1)->assertUnprocessable();
    }

    // ---- sales on account (due) ----

    public function test_due_needs_a_customer_and_cannot_exceed_the_bill(): void
    {
        $this->as('Cashier');
        $due = fn ($amount, $extra = []) => $this->sell([[$this->vat0, 10]], array_merge(['payments' => [['method' => 'due', 'amount' => $amount]]], $extra));
        $due('12.00')->assertUnprocessable()->assertJsonValidationErrors('payments');
        $c = $this->customer();
        $due('12.01', ['customer_id' => $c->id])->assertUnprocessable();
        $due('12.00', ['customer_id' => $c->id])->assertCreated()->assertJsonPath('total', '12.00');
        $this->assertDatabaseHas('customer_dues', ['customer_id' => $c->id, 'type' => 'charge', 'amount' => '12.00']);
    }

    public function test_part_cash_part_due_and_part_payments_reduce_the_balance(): void
    {
        $this->as('Cashier');
        $c = $this->customer();
        $this->sell([[$this->vat0, 10]], ['customer_id' => $c->id, 'payments' => [['method' => 'cash', 'amount' => '5.00'], ['method' => 'due', 'amount' => '7.00']]])->assertCreated();
        $this->getJson("/api/customers/{$c->id}/dues")->assertOk()->assertJsonPath('balance', '7.00');

        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '3.00', 'method' => 'cash'])->assertCreated()->assertJsonPath('balance', '4.00');
        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '4.01', 'method' => 'cash'])->assertUnprocessable();
        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '4.00', 'method' => 'bkash'])->assertUnprocessable();   // reference needed
        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '4.00', 'method' => 'bkash', 'reference' => 'TX-DUE-1'])->assertCreated()->assertJsonPath('balance', '0.00');
        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '1.00', 'method' => 'bkash', 'reference' => 'TX-DUE-1'])->assertUnprocessable();
        $this->assertSame(2, CustomerDue::where('type', 'payment')->count());
    }

    public function test_cash_due_payment_needs_an_open_shift(): void
    {
        $c = $this->customer();
        $user = $this->as('Cashier');
        $this->sell([[$this->vat0, 10]], ['customer_id' => $c->id, 'payments' => [['method' => 'due', 'amount' => '12.00']]])->assertCreated();
        CashShift::where('user_id', $user->id)->update(['status' => 'closed', 'closed_at' => now()]);
        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '1.00', 'method' => 'cash'])->assertUnprocessable();
        $this->assertSame(0, CustomerDue::where('type', 'payment')->count());
    }

    public function test_return_of_a_sale_partly_on_account_credits_the_due_share(): void
    {
        $this->as('Manager');
        $c = $this->customer();
        $id = $this->sell([[$this->vat0, 10]], ['customer_id' => $c->id, 'payments' => [['method' => 'cash', 'amount' => '5.00'], ['method' => 'due', 'amount' => '7.00']]])->json('id');
        $this->returnAll($id, 10)->assertCreated();
        $this->getJson("/api/customers/{$c->id}/dues")->assertJsonPath('balance', '0.00');
        $this->assertDatabaseHas('customer_dues', ['customer_id' => $c->id, 'type' => 'credit', 'amount' => '7.00']);
        $this->assertEqualsWithDelta(12.0, (float) SaleReturn::firstOrFail()->refund_total, 0.001);
        $this->assertEqualsWithDelta(5.0, (float) SaleReturnRefund::where('method', 'cash')->sum('amount'), 0.001, 'only the cash share is paid out');
    }

    public function test_due_permissions_and_dues_list(): void
    {
        $c = $this->customer();
        $this->getJson('/api/customer-dues')->assertUnauthorized();
        $this->as('Delivery');
        $this->getJson('/api/customer-dues')->assertForbidden();
        $this->as('Cashier');
        $this->sell([[$this->vat0, 10]], ['customer_id' => $c->id, 'payments' => [['method' => 'due', 'amount' => '12.00']]])->assertCreated();
        $this->getJson('/api/customer-dues?search=0171')->assertOk()->assertJsonPath('total_owed', '12.00')->assertJsonCount(1, 'data');
        $this->deleteJson("/api/customers/{$c->id}")->assertForbidden();
    }
}
