<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Couriers\CourierManager;
use App\Services\Payments\PaymentManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/**
 * Sandbox-style tests that were missing: Nagad (start, confirm, refuse), and courier answers that fail. The answers are shaped like the drivers
 * expect; none was recorded from a real sandbox (there are no sandbox accounts yet), and the drivers stay "unverified".
 */
class NagadAndCourierErrorsTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->token] = $this->registerCustomer();
        config(['store.storefront_url' => 'https://shop.test']);
        Http::preventStrayRequests();
    }

    /** Fresh RSA keys, made at run time: no key is kept in the repository. */
    private function nagadKeys(): void
    {
        $cnf = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private, null, ['config' => $cnf]);
        $public = openssl_pkey_get_details($key)['key'];
        $body = fn (string $pem) => preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);
        config(['store.payments.nagad.merchant_id' => '683002007104225', 'store.payments.nagad.merchant_number' => '01700000001', 'store.payments.nagad.public_key' => $body($public), 'store.payments.nagad.private_key' => $body($private)]);
    }

    private function order(string $method): Order
    {
        $m = $this->medicine('Napa', ['selling_price' => '2.00']);
        $this->batch($m, 1000);
        $res = $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, ['payment_method' => $method], 2, 'strip'))->assertCreated();

        return Order::where('order_no', $res->json('order.order_no'))->firstOrFail();
    }

    public function test_nagad_starts_a_payment_and_confirms_it_only_when_the_gateway_says_success_for_this_order_and_amount(): void
    {
        $this->nagadKeys();
        Http::fake([
            'sandbox-ssl.mynagad.com/api/dfs/check-out/initialize/*' => Http::response(['paymentReferenceId' => 'REF1', 'challenge' => 'abc']),
            'sandbox-ssl.mynagad.com/api/dfs/check-out/complete/*' => Http::response(['callBackUrl' => 'https://sandbox-ssl.mynagad.com/pay/REF1']),
        ]);
        $order = $this->order('nagad');
        $this->assertSame('REF1', $order->payment_reference);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/initialize/') && $r['sensitiveData'] !== '' && $r['signature'] !== '' && $r->hasHeader('X-KM-Api-Version'));

        $nagad = app(PaymentManager::class)->for('nagad');
        $reply = [];
        Http::fake(['sandbox-ssl.mynagad.com/api/dfs/verify/payment/*' => function () use (&$reply) {
            return Http::response($reply);
        }]);
        foreach ([
            ['status' => 'Aborted', 'orderId' => $order->order_no, 'amount' => $order->total],
            ['status' => 'Success', 'orderId' => 'OTHER', 'amount' => $order->total],
            ['status' => 'Success', 'orderId' => $order->order_no, 'amount' => '1.00'],
        ] as $answer) {
            $reply = $answer;
            $this->assertFalse($nagad->verify($order, ['payment_ref_id' => 'REF1'])->paid);
        }
        $reply = ['status' => 'Success', 'orderId' => $order->order_no, 'amount' => $order->total, 'issuerPaymentRefNo' => 'ISS9'];
        $paid = $nagad->verify($order, ['payment_ref_id' => 'REF1']);
        $this->assertSame([true, 'ISS9'], [$paid->paid, $paid->reference]);
        $this->assertFalse($nagad->verify($order, [])->paid);
    }

    public function test_a_courier_that_answers_with_an_error_or_without_a_tracking_number_books_nothing(): void
    {
        $order = $this->order('cod');
        config([
            'store.couriers.steadfast.api_key' => 'k', 'store.couriers.steadfast.secret_key' => 's',
            'store.couriers.pathao' => ['base_url' => 'https://courier-api-sandbox.pathao.com', 'client_id' => 'a', 'client_secret' => 'b', 'username' => 'c', 'password' => 'd', 'store_id' => '1'],
            'store.couriers.redx.access_token' => 't',
        ]);
        $order->forceFill(['ship_city' => 'Dhaka', 'ship_area' => 'Nowhere', 'ship_name' => 'X', 'ship_phone' => '01700000001', 'ship_address' => 'Road 1'])->save();
        Http::fake([
            'portal.packzy.com/*' => Http::response(['status' => 401, 'message' => 'Unauthorized'], 401),
            'courier-api-sandbox.pathao.com/aladdin/api/v1/issue-token' => Http::response(['message' => 'invalid'], 401),
            'sandbox.redx.com.bd/v1.0.0-beta/areas*' => Http::response(['areas' => [['id' => 1, 'name' => 'Dhanmondi']]]),
        ]);
        foreach (['steadfast' => 'Unauthorized', 'pathao' => 'login was refused', 'redx' => 'area Nowhere not found'] as $courier => $why) {
            try {
                app(CourierManager::class)->for($courier)->book($order);
                $this->fail("$courier booked");
            } catch (ValidationException $e) {
                $this->assertStringContainsString($why, $e->errors()['courier'][0]);
            }
        }
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/parcel'));
    }
}
