<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DeliveryPartner;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\Order;
use App\Services\Store\OrderInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class OnlineInvoiceTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    private function order(array $medicine = [], array $extra = []): array
    {
        [$this->token] = $this->registerCustomer();
        $m = $this->medicine('Napa', $medicine + ['selling_price' => '2.00', 'units_per_strip' => 10, 'tax_rate' => 5]);
        $this->batch($m, 500);

        return $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, $extra, 2))->assertCreated()->json('order');
    }

    private function shop(): void
    {
        $this->setting('shop_name', 'Rahman Pharmacy');
        $this->setting('shop_address', '12 Road, Dhaka');
        $this->setting('bin', '000123456-0101');
        $this->setting('licence_no', 'DGDA-777');
    }

    public function test_the_invoice_has_seller_bin_vat_per_rate_and_the_delivery_as_its_own_line(): void
    {
        $this->shop();
        $order = $this->order();
        $d = app(OrderInvoice::class)->data(Order::findOrFail($order['id']));

        $this->assertSame('RECEIPT', $d['title']);                       // TAX INVOICE only when the shop turned it on
        $this->assertSame(['name' => 'Rahman Pharmacy', 'name_bn' => '', 'email' => '', 'address' => '12 Road, Dhaka', 'phone' => '', 'bin' => '000123456-0101', 'licence' => 'DGDA-777'], $d['seller']);
        $this->assertSame($order['order_no'], $d['order_no']);
        $this->assertTrue($d['prices_include_vat']);
        // 2 strips x 10 units x 2.00 = 40.00 including 5% VAT: VAT = 40 x 5 / 105 = 1.90, net 38.10
        $this->assertSame([5.0 => ['net' => 3810, 'vat' => 190]], collect($d['vat_by_rate'])->mapWithKeys(fn ($v, $k) => [(float) $k => $v])->all());
        $this->assertSame(3810, $d['goods_net']);
        $this->assertSame(190, $d['goods_vat']);
        $this->assertSame(4000, $d['goods_total']);
        $this->assertSame(6000, $d['delivery_charge']);                  // the flat fee, its own line
        $this->assertSame(10000, $d['total']);                           // goods + delivery
        $this->assertSame(10000, $d['cash_to_collect']);                 // cash on delivery
        $this->assertSame($d['total'], $d['goods_total'] + $d['delivery_charge']);
        $this->assertSame(2000, $d['lines'][0]['pack_price']);          // a strip of 10 x 2.00 = 20.00
    }

    public function test_the_title_follows_the_tax_invoice_setting_and_the_vat_mode_of_the_order(): void
    {
        $this->setting('tax_invoice_enabled', '1');
        $this->setting('prices_include_vat', '0');                       // VAT added on top of the prices
        $order = $this->order();
        $d = app(OrderInvoice::class)->data(Order::findOrFail($order['id']));

        $this->assertSame('TAX INVOICE', $d['title']);
        $this->assertFalse($d['prices_include_vat']);
        $this->assertSame(4000, $d['goods_net']);                        // 40.00 + 5% on top
        $this->assertSame(200, $d['goods_vat']);
        $this->assertSame(4200, $d['goods_total']);

        // the order keeps its VAT mode even if the shop changes the setting later
        $this->setting('prices_include_vat', '1');
        $this->assertFalse(app(OrderInvoice::class)->data(Order::findOrFail($order['id']))['prices_include_vat']);
    }

    public function test_the_zone_and_the_pickup_case_are_shown(): void
    {
        $this->setting('delivery_zones_enabled', '1');
        $dhaka = Location::where('type', 'district')->where('name', 'Dhaka')->first();
        Branch::where('is_main', true)->update(['district_id' => $dhaka->id]);
        $partner = DeliveryPartner::create(['name' => 'Own', 'type' => 'own_riders']);
        $zone = DeliveryZone::create(['name' => 'Dhaka city', 'kind' => 'inside', 'delivery_partner_id' => $partner->id, 'estimated_time' => 'Same day']);
        $zone->locations()->sync([$dhaka->id]);
        DeliveryRate::create(['delivery_zone_id' => $zone->id, 'base_charge' => '70', 'extra_per_item' => '0', 'effective_from' => now()->toDateString()]);

        [$this->token] = $this->registerCustomer();
        $m = $this->medicine('Napa', ['selling_price' => '2.00']);
        $this->batch($m, 100);
        $payload = $this->checkout($m);
        $payload['address'] = $this->address(['district_id' => $dhaka->id]);
        $order = $this->as($this->token)->postJson('/api/store/orders', $payload)->assertCreated()->json('order');

        $html = app(OrderInvoice::class)->html(Order::findOrFail($order['id']));
        $this->assertStringContainsString('Dhaka city', $html);
        $this->assertStringContainsString('Same day', $html);
        $this->assertStringContainsString('Delivery charge', $html);
        $this->assertStringContainsString('not part of the goods VAT', $html);
        $this->assertStringContainsString('70.00', $html);

        $pickup = $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, ['delivery_option' => 'pickup']))->assertCreated()->json('order');
        $d = app(OrderInvoice::class)->data(Order::findOrFail($pickup['id']));
        $this->assertSame(0, $d['delivery_charge']);
        $this->assertNull($d['address']);
        $this->assertStringContainsString('Store pickup', app(OrderInvoice::class)->html(Order::findOrFail($pickup['id'])));
    }

    public function test_the_customer_gets_a_real_pdf_of_their_own_order_only(): void
    {
        $order = $this->order();
        $res = $this->as($this->token)->get("/api/store/orders/{$order['order_no']}/invoice")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));

        [$other] = $this->registerCustomer('01911112222', 'Karim');
        $this->as($other)->get("/api/store/orders/{$order['order_no']}/invoice")->assertNotFound();
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson("/api/store/orders/{$order['order_no']}/invoice")->assertUnauthorized();
        $this->as($this->token)->get('/api/store/orders/ON-NOPE/invoice')->assertNotFound();
    }

    public function test_a_cancelled_order_has_no_invoice(): void
    {
        $order = $this->order();
        $this->as($this->token)->postJson("/api/store/orders/{$order['order_no']}/cancel", [])->assertOk();
        $this->as($this->token)->get("/api/store/orders/{$order['order_no']}/invoice")->assertNotFound();
    }

    public function test_staff_roles_for_the_invoice_and_a_manager_never_gets_a_prescription_order(): void
    {
        $order = $this->order();
        foreach (['Admin', 'Manager', 'Pharmacist'] as $role) {
            $res = $this->asStaff($this->staff($role))->get("/api/online-orders/{$order['id']}/invoice")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }
        foreach (['Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->get("/api/online-orders/{$order['id']}/invoice")->assertForbidden();
        }
        $this->as($this->token)->get("/api/online-orders/{$order['id']}/invoice")->assertForbidden();   // a customer token on a staff route

        Order::whereKey($order['id'])->update(['requires_prescription' => true]);
        $this->asStaff($this->staff('Manager'))->get("/api/online-orders/{$order['id']}/invoice")->assertForbidden();   // same as the order detail
        $this->asStaff($this->staff('Pharmacist'))->get("/api/online-orders/{$order['id']}/invoice")->assertOk();
    }
}
