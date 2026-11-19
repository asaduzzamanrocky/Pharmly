<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** "Mark refunded" for cancelled paid online orders, VAT modes online, and typo-tolerant store search. */
class OnlineRefundsAndSearchTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    private Medicine $med;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->token] = $this->registerCustomer();
        $this->med = $this->medicine('Napafix', ['selling_price' => '2.00', 'tax_rate' => 15]);
        $this->batch($this->med, 1000);
        $this->setting('delivery_fee', '0');
    }

    private function order(array $extra = []): Order
    {
        $id = $this->as($this->token)->postJson('/api/store/orders', $this->checkout($this->med, $extra))->assertCreated()->json('order.id');

        return Order::findOrFail($id);
    }

    private function refundDue(): Order
    {
        $o = $this->order();
        $o->update(['status' => 'cancelled', 'payment_status' => 'refund_due']);

        return $o->fresh();
    }

    // ---- refunds ----

    public function test_only_a_refund_due_order_can_be_refunded_once_for_the_full_total(): void
    {
        $manager = $this->staff('Manager');
        $o = $this->refundDue();
        $this->asStaff($manager)->postJson("/api/online-orders/{$o->id}/refund", ['method' => 'cash'])->assertOk();
        $this->assertSame('refunded', $o->fresh()->payment_status);
        $this->assertSame(1, DB::table('order_refunds')->count());
        $this->assertEqualsWithDelta((float) $o->total, (float) DB::table('order_refunds')->value('amount'), 0.001);
        $this->asStaff($manager)->postJson("/api/online-orders/{$o->id}/refund", ['method' => 'cash'])->assertUnprocessable();
        $this->assertSame(1, DB::table('order_refunds')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.refunded']);
    }

    public function test_unpaid_and_delivered_orders_cannot_be_refunded(): void
    {
        $manager = $this->staff('Manager');
        $unpaid = $this->order();
        $this->asStaff($manager)->postJson("/api/online-orders/{$unpaid->id}/refund", ['method' => 'cash'])->assertUnprocessable();
        $paid = $this->order();
        $paid->update(['status' => 'delivered', 'payment_status' => 'paid']);
        $this->asStaff($manager)->postJson("/api/online-orders/{$paid->id}/refund", ['method' => 'cash'])->assertUnprocessable();
        $this->assertSame(0, DB::table('order_refunds')->count());
    }

    public function test_non_cash_refunds_need_a_reference_and_only_manager_and_admin_may_refund(): void
    {
        $o = $this->refundDue();
        $manager = $this->staff('Manager');
        $this->asStaff($manager)->postJson("/api/online-orders/{$o->id}/refund", ['method' => 'bkash'])->assertUnprocessable();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->postJson("/api/online-orders/{$o->id}/refund", ['method' => 'cash'])->assertForbidden();
            $this->asStaff($this->staff($role))->getJson('/api/online-orders/refunds')->assertForbidden();
        }
        $this->asStaff($manager)->postJson("/api/online-orders/{$o->id}/refund", ['method' => 'bkash', 'reference' => 'RF-1'])->assertOk();
    }

    public function test_the_refund_list_sums_a_shop_date_range(): void
    {
        $manager = $this->staff('Manager');
        $a = $this->refundDue();
        $b = $this->refundDue();
        $this->asStaff($manager)->postJson("/api/online-orders/{$a->id}/refund", ['method' => 'cash'])->assertOk();
        $this->asStaff($manager)->postJson("/api/online-orders/{$b->id}/refund", ['method' => 'cash'])->assertOk();
        // Push one refund to another Dhaka day: 23:30 Dhaka the day before.
        DB::table('order_refunds')->where('order_id', $b->id)->update(['refunded_at' => Carbon::now('Asia/Dhaka')->subDay()->setTime(23, 30)->utc()]);
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $one = $this->asStaff($manager)->getJson("/api/online-orders/refunds?from=$today&to=$today")->assertOk();
        $this->assertCount(1, $one->json('data'));
        $this->assertEqualsWithDelta((float) $a->total, (float) $one->json('total'), 0.001);
        $this->asStaff($manager)->getJson('/api/online-orders/refunds')->assertJsonCount(2, 'data');
    }

    // ---- VAT modes online ----

    public function test_orders_store_the_vat_mode_and_the_total_follows_it(): void
    {
        $inclusive = $this->order();                       // 1 strip = 10 x 2.00 = 20.00 paid
        $this->assertTrue((bool) $inclusive->prices_include_vat);
        $this->assertSame('20.00', number_format((float) $inclusive->total, 2, '.', ''));
        $this->assertSame('2.61', number_format((float) $inclusive->tax_total, 2, '.', ''));

        $this->setting('prices_include_vat', '0');
        $exclusive = $this->order();
        $this->assertFalse((bool) $exclusive->prices_include_vat);
        $this->assertSame('23.00', number_format((float) $exclusive->total, 2, '.', ''));
        $this->assertSame('20.00', number_format((float) $inclusive->fresh()->total, 2, '.', ''), 'the old order keeps its mode');
    }

    // ---- search ----

    private function names(string $term): array
    {
        return array_column($this->getJson('/api/store/products?search='.urlencode($term))->assertOk()->json('data'), 'name');
    }

    public function test_search_finds_a_misspelled_medicine_but_never_controlled_or_inactive_ones(): void
    {
        $para = $this->medicine('Paracetamol', ['strength' => '500 mg']);
        $this->batch($para, 100);
        $this->assertContains('Paracetamol', $this->names('paracetmol'));
        $this->assertContains('Paracetamol', $this->names('Paracetamol 500'));

        $controlled = $this->medicine('Paracetamolx', ['is_controlled' => true, 'requires_prescription' => true]);
        $this->batch($controlled, 100);
        $offline = $this->medicine('Paracetamoly', ['is_online' => false]);
        $this->batch($offline, 100);
        $inactive = $this->medicine('Paracetamolz', ['is_active' => false]);
        $this->batch($inactive, 100);
        $this->medicine('Paracetamolw');   // no stock at all: listed as out of stock, so a customer can request it
        $names = $this->names('paracetmol');
        foreach (['Paracetamolx', 'Paracetamolz'] as $hidden) {   // controlled and inactive are never shown
            $this->assertNotContains($hidden, $names);
        }
        foreach (['Paracetamoly', 'Paracetamolw'] as $listed) {
            $this->assertContains($listed, $names);
        }
    }

    public function test_very_short_terms_do_not_use_typo_matching(): void
    {
        $this->assertSame([], $this->names('zq'));
    }
}
