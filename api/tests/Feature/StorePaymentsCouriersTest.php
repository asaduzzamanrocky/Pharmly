<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Payment and courier drivers, with the gateways' answers faked: nothing leaves the test. */
class StorePaymentsCouriersTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->token] = $this->registerCustomer();
        config(['store.storefront_url' => 'https://shop.test']);
    }

    private function order(string $method = 'cod', array $extra = []): array
    {
        $m = $this->medicine('Napa', ['selling_price' => '2.00']);
        $this->batch($m, 1000);

        return $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, ['payment_method' => $method] + $extra, 2, 'strip'))
            ->assertCreated()->json();
    }

    // ---- gateways: refuse to run without sandbox keys ----

    public function test_gateways_without_keys_do_not_lose_the_order(): void
    {
        foreach (['sslcommerz', 'bkash', 'nagad'] as $method) {
            $res = $this->order($method);
            $this->assertNull($res['payment']['redirect_url']);
            $this->assertStringContainsString('not configured', $res['payment']['error']);
            $this->assertSame('unpaid', $res['order']['payment']['status']);
            $this->assertTrue($res['order']['can_pay']);
        }
        $this->assertSame(3, Order::count());
    }

    // ---- SSLCommerz ----

    private function sslKeys(): void
    {
        config(['store.payments.sslcommerz.store_id' => 'test_store', 'store.payments.sslcommerz.store_password' => 'test_pass']);
    }

    public function test_sslcommerz_starts_a_payment_and_a_verified_callback_marks_the_order_paid(): void
    {
        $this->sslKeys();
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/abc']),
        ]);

        $res = $this->order('sslcommerz');
        $no = $res['order']['order_no'];
        $this->assertSame('https://sandbox.sslcommerz.com/pay/abc', $res['payment']['redirect_url']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gwprocess') && $r['tran_id'] === $no && $r['total_amount'] === '100.00' && $r['currency'] === 'BDT' && str_contains($r['success_url'], '/api/store/payments/sslcommerz/callback'));

        Http::fake([
            'sandbox.sslcommerz.com/validator/*' => Http::response(['status' => 'VALID', 'tran_id' => $no, 'amount' => '100.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK123']),
        ]);
        $this->post("/api/store/payments/sslcommerz/callback?order=$no", ['status' => 'VALID', 'val_id' => 'V1'])
            ->assertRedirect("https://shop.test/orders/$no?payment=success");

        $order = Order::first();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('BANK123', $order->payment_reference);
    }

    public function test_a_forged_or_mismatched_callback_does_not_mark_anything_paid(): void
    {
        $this->sslKeys();
        Http::fake(['sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://x.test'])]);
        $no = $this->order('sslcommerz')['order']['order_no'];

        // the browser says VALID, but the gateway has never heard of it
        Http::fake(['sandbox.sslcommerz.com/validator/*' => Http::response(['status' => 'INVALID_TRANSACTION'])]);
        $this->post("/api/store/payments/sslcommerz/callback?order=$no", ['status' => 'VALID', 'val_id' => 'FORGED'])->assertRedirect("https://shop.test/orders/$no?payment=failed");
        $this->assertSame('failed', Order::first()->payment_status);

        // the gateway confirms, but for another amount
        Http::fake(['sandbox.sslcommerz.com/validator/*' => Http::response(['status' => 'VALID', 'tran_id' => $no, 'amount' => '1.00', 'currency_type' => 'BDT'])]);
        $this->post("/api/store/payments/sslcommerz/callback?order=$no", ['status' => 'VALID', 'val_id' => 'V2'])->assertRedirect("https://shop.test/orders/$no?payment=failed");

        // the customer cancelled at the gateway
        $this->post("/api/store/payments/sslcommerz/callback?order=$no", ['status' => 'CANCELLED'])->assertRedirect("https://shop.test/orders/$no?payment=failed");
        $this->assertNotSame('paid', Order::first()->payment_status);

        // wrong provider for this order, unknown order
        $this->post("/api/store/payments/bkash/callback?order=$no", ['status' => 'success'])->assertNotFound();
        $this->post('/api/store/payments/sslcommerz/callback?order=NOPE')->assertNotFound();
    }

    public function test_a_failed_payment_can_be_restarted(): void
    {
        $this->sslKeys();
        Http::fake(['sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/again'])]);
        $no = $this->order('sslcommerz')['order']['order_no'];
        Order::first()->update(['payment_status' => 'failed']);

        $this->as($this->token)->postJson("/api/store/orders/$no/pay")->assertOk()->assertJsonPath('payment.redirect_url', 'https://sandbox.sslcommerz.com/pay/again');

        Order::first()->update(['payment_status' => 'paid']);
        $this->as($this->token)->postJson("/api/store/orders/$no/pay")->assertUnprocessable();
    }

    public function test_a_paid_online_order_can_be_confirmed_but_an_unpaid_one_cannot(): void
    {
        $this->sslKeys();
        Http::fake(['sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://x.test'])]);
        $order = $this->order('sslcommerz')['order'];
        $staff = $this->staff('Manager');

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertUnprocessable()->assertJsonValidationErrors('order');
        Order::first()->update(['payment_status' => 'paid']);
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk();
    }

    public function test_cancelling_a_paid_online_order_flags_the_refund_instead_of_forgetting_the_money(): void
    {
        $order = $this->order('cod')['order'];
        Order::first()->update(['payment_method' => 'bkash', 'payment_status' => 'paid']);

        $this->asStaff($this->staff('Manager'))->postJson("/api/online-orders/{$order['id']}/cancel", ['reason' => 'Out of stock'])
            ->assertOk()->assertJsonPath('payment.status', 'refund_due');
    }

    // ---- bKash ----

    public function test_bkash_creates_a_payment_and_confirms_it_by_executing_it(): void
    {
        config(['store.payments.bkash' => ['base_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta', 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Http::fake([
            '*/token/grant' => Http::response(['id_token' => 'TOKEN']),
            '*/checkout/create' => Http::response(['bkashURL' => 'https://sandbox.bka.sh/pay/1', 'paymentID' => 'PAY1']),
        ]);

        $res = $this->order('bkash');
        $no = $res['order']['order_no'];
        $this->assertSame('https://sandbox.bka.sh/pay/1', $res['payment']['redirect_url']);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/checkout/create') && $r['merchantInvoiceNumber'] === $no && $r['amount'] === '100.00'
            && $r->header('Authorization')[0] === 'TOKEN' && $r->header('X-APP-Key')[0] === 'k');

        Http::fake([
            '*/token/grant' => Http::response(['id_token' => 'TOKEN']),
            '*/checkout/execute' => Http::response(['transactionStatus' => 'Completed', 'trxID' => 'TRX9', 'merchantInvoiceNumber' => $no, 'amount' => '100.00']),
        ]);
        $this->get("/api/store/payments/bkash/callback?order=$no&paymentID=PAY1&status=success")->assertRedirect("https://shop.test/orders/$no?payment=success");
        $this->assertSame(['paid', 'TRX9'], [Order::first()->payment_status, Order::first()->payment_reference]);
    }

    public function test_bkash_cancel_and_unconfirmed_payments_stay_unpaid(): void
    {
        config(['store.payments.bkash' => ['base_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta', 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Http::fake(['*/token/grant' => Http::response(['id_token' => 'T']), '*/checkout/create' => Http::response(['bkashURL' => 'https://x.test', 'paymentID' => 'P'])]);
        $no = $this->order('bkash')['order']['order_no'];

        $this->get("/api/store/payments/bkash/callback?order=$no&paymentID=P&status=cancel")->assertRedirect("https://shop.test/orders/$no?payment=failed");

        Http::fake(['*/token/grant' => Http::response(['id_token' => 'T']), '*/checkout/execute' => Http::response(['transactionStatus' => 'Failed'])]);
        $this->get("/api/store/payments/bkash/callback?order=$no&paymentID=P&status=success")->assertRedirect("https://shop.test/orders/$no?payment=failed");
        $this->assertNotSame('paid', Order::first()->payment_status);
    }

    // ---- couriers ----

    private function confirmedAndPacked(): array
    {
        $order = $this->order('cod')['order'];
        $staff = $this->staff('Pharmacist');
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk();
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/pack")->assertOk();

        return [$order, $staff];
    }

    public function test_manual_courier_makes_up_a_tracking_number_when_none_is_typed(): void
    {
        [$order, $staff] = $this->confirmedAndPacked();

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship")
            ->assertOk()->assertJsonPath('delivery.courier', 'manual')->assertJsonPath('delivery.tracking_no', 'MAN-'.$order['order_no']);
    }

    public function test_steadfast_books_the_parcel_with_cash_to_collect(): void
    {
        config(['store.couriers.steadfast.api_key' => 'ak', 'store.couriers.steadfast.secret_key' => 'sk']);
        Http::fake(['portal.packzy.com/*' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 1234, 'tracking_code' => 'SF-TRACK']])]);
        [$order, $staff] = $this->confirmedAndPacked();

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship", ['courier' => 'steadfast'])
            ->assertOk()->assertJsonPath('delivery.courier', 'steadfast')->assertJsonPath('delivery.tracking_no', 'SF-TRACK');

        Http::assertSent(fn ($r) => str_contains($r->url(), '/create_order') && $r['invoice'] === $order['order_no'] && $r['cod_amount'] === 100
            && $r->header('Api-Key')[0] === 'ak' && $r['recipient_phone'] === '01712345678');
        $this->assertSame('1234', Delivery::first()->consignment_id);
    }

    public function test_pathao_logs_in_then_books_the_parcel(): void
    {
        config(['store.couriers.pathao' => ['base_url' => 'https://courier-api-sandbox.pathao.com', 'client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'store_id' => '77']]);
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'DP123']]),
        ]);
        [$order, $staff] = $this->confirmedAndPacked();

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship", ['courier' => 'pathao'])->assertOk()->assertJsonPath('delivery.tracking_no', 'DP123');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/aladdin/api/v1/orders') && $r['merchant_order_id'] === $order['order_no'] && $r['store_id'] === 77 && $r->header('Authorization')[0] === 'Bearer PT');
    }

    public function test_redx_looks_up_the_area_then_books_the_parcel(): void
    {
        config(['store.couriers.redx.access_token' => 'RT']);
        Http::fake([
            '*/areas*' => Http::response(['areas' => [['id' => 5, 'name' => 'Mirpur'], ['id' => 6, 'name' => 'Banani']]]),
            '*/parcel' => Http::response(['tracking_id' => 'RX-1']),
        ]);
        [$order, $staff] = $this->confirmedAndPacked();

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship", ['courier' => 'redx'])->assertOk()->assertJsonPath('delivery.tracking_no', 'RX-1');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/parcel') && $r['delivery_area_id'] === 5);
    }

    public function test_a_courier_that_is_not_configured_or_refuses_leaves_the_order_packed(): void
    {
        [$order, $staff] = $this->confirmedAndPacked();

        foreach (['steadfast', 'pathao', 'redx'] as $courier) {
            $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship", ['courier' => $courier])->assertUnprocessable()->assertJsonValidationErrors('courier');
        }
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship", ['courier' => 'dhl'])->assertUnprocessable();

        config(['store.couriers.steadfast.api_key' => 'ak', 'store.couriers.steadfast.secret_key' => 'sk']);
        Http::fake(['portal.packzy.com/*' => Http::response(['message' => 'Invalid address'], 400)]);
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship", ['courier' => 'steadfast'])->assertUnprocessable();

        $this->assertSame('packed', Order::first()->status);
        $this->assertSame(0, Delivery::count());
    }
}
