<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\WebhookEvent;
use App\Services\Payments\SnsMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/**
 * Payment notifications: off by default, signature / gateway checks, replay protection, and no order becomes "paid" on a sender's word.
 * The certificate is made here at run time (no key is kept in the repository); nothing leaves the test.
 */
class PaymentWebhookTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private const TOPIC = 'arn:aws:sns:ap-southeast-1:123456789012:bkash-test';

    private const CERT_URL = 'https://sns.ap-southeast-1.amazonaws.com/SimpleNotificationService-test.pem';

    private static ?array $keys = null;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->token] = $this->registerCustomer();
        Http::preventStrayRequests();
    }

    /** @return array{0:\OpenSSLAsymmetricKey,1:string} private key, certificate PEM */
    private function certificate(): array
    {
        if (self::$keys === null) {
            $cnf = tempnam(sys_get_temp_dir(), 'ssl');
            file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
            $opts = ['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
            $key = openssl_pkey_new($opts);
            $csr = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $key, $opts);
            openssl_x509_export(openssl_csr_sign($csr, null, $key, 1, $opts), $cert);
            self::$keys = [$key, $cert];
        }

        return self::$keys;
    }

    private function signed(array $m, string $version = '1'): array
    {
        $m += ['SignatureVersion' => $version, 'SigningCertURL' => self::CERT_URL];
        openssl_sign(SnsMessage::stringToSign($m), $sig, $this->certificate()[0], $version === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1);

        return $m + ['Signature' => base64_encode($sig)];
    }

    private function notification(string $orderNo, array $extra = []): array
    {
        $pay = str_replace('{ORDER_NO}', $orderNo, file_get_contents(base_path('tests/Fixtures/gateways/bkash-ipn-message.json')));

        return $this->signed(array_merge(['Type' => 'Notification', 'MessageId' => 'm-'.uniqid(), 'TopicArn' => self::TOPIC, 'Message' => $pay, 'Timestamp' => now()->utc()->format('Y-m-d\TH:i:s.v\Z')], $extra));
    }

    private function sendBkash(array $m)
    {
        return $this->call('POST', '/api/webhooks/payments/bkash', [], [], [], ['CONTENT_TYPE' => 'text/plain; charset=UTF-8', 'HTTP_ACCEPT' => 'application/json'], json_encode($m));
    }

    private function enableBkash(): void
    {
        config(['store.webhooks.bkash.enabled' => true, 'store.webhooks.bkash.topic_arn' => self::TOPIC]);
        Http::fake([self::CERT_URL => Http::response($this->certificate()[1])]);
    }

    private function order(string $method): Order
    {
        config(['store.payments.sslcommerz.store_id' => 'test_store', 'store.payments.sslcommerz.store_password' => 'test_pass']);
        Http::fake(['sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x']), 'tokenized.sandbox.bka.sh/*' => Http::response([], 500)]);
        $m = $this->medicine('Napa '.$method, ['selling_price' => '2.00']);
        $this->batch($m, 1000);
        $no = $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, ['payment_method' => $method], 2, 'strip'))->assertCreated()->json('order.order_no');
        app('auth')->forgetGuards();
        $this->flushHeaders();

        return Order::where('order_no', $no)->firstOrFail();
    }

    // ---- off by default ----

    public function test_both_webhooks_are_off_by_default_and_bkash_needs_its_topic(): void
    {
        $this->sendBkash(['Type' => 'Notification'])->assertNotFound();
        $this->postJson('/api/webhooks/payments/sslcommerz', ['tran_id' => 'X', 'val_id' => 'Y', 'status' => 'VALID'])->assertNotFound();
        config(['store.webhooks.bkash.enabled' => true, 'store.webhooks.bkash.topic_arn' => null]);
        $this->sendBkash(['Type' => 'Notification'])->assertNotFound();
        $this->assertSame(0, WebhookEvent::count());
    }

    // ---- bKash ----

    public function test_a_signed_bkash_notification_is_recorded_once_and_never_marks_the_order_paid(): void
    {
        $order = $this->order('bkash');
        $this->enableBkash();
        $m = $this->notification($order->order_no);

        $this->sendBkash($m)->assertOk()->assertJson(['status' => 'ok']);
        $this->sendBkash($m)->assertOk()->assertJson(['status' => 'already received']);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $event = WebhookEvent::sole();
        $this->assertSame([$order->id, 'recorded'], [$event->order_id, $event->outcome]);
        $this->assertStringContainsString('trxID 4J420ANOXC', $event->summary);
        $this->assertStringNotContainsString('8801700000001', $event->summary, 'no phone number is kept');
        $this->assertSame(1, AuditLog::where('action', 'payment.webhook')->count());
        $v2 = $this->notification($order->order_no);
        unset($v2['Signature']);
        $v2['SignatureVersion'] = '2';
        $this->sendBkash($this->signed($v2, '2'))->assertOk();
    }

    public function test_bkash_refuses_a_bad_signature_a_changed_message_another_topic_an_old_message_and_a_foreign_certificate(): void
    {
        $this->enableBkash();
        $good = $this->notification('NONE');
        $this->sendBkash(['Message' => str_replace('"100"', '"1"', $good['Message'])] + $good)->assertForbidden();
        $this->sendBkash(['Signature' => base64_encode('nonsense')] + $good)->assertForbidden();
        $this->sendBkash($this->notification('NONE', ['TopicArn' => 'arn:aws:sns:x:1:other']))->assertForbidden();
        $this->sendBkash($this->notification('NONE', ['Timestamp' => now()->subDays(2)->utc()->format('Y-m-d\TH:i:s.v\Z')]))->assertForbidden();
        foreach (['http://sns.ap-southeast-1.amazonaws.com/c.pem', 'https://sns.ap-southeast-1.amazonaws.com.evil.test/c.pem', 'https://evil.test/c.pem', 'https://127.0.0.1/c.pem', 'https://sns.ap-southeast-1.amazonaws.com/c.txt'] as $url) {
            $this->sendBkash(['SigningCertURL' => $url] + $good)->assertForbidden();
        }
        $this->call('POST', '/api/webhooks/payments/bkash', [], [], [], ['CONTENT_TYPE' => 'text/plain'], 'not json')->assertStatus(400);
        $this->assertSame(0, WebhookEvent::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil'));
    }

    public function test_a_signed_subscription_confirmation_is_confirmed_only_on_amazon(): void
    {
        $this->enableBkash();
        $sub = fn (string $url) => $this->signed(['Type' => 'SubscriptionConfirmation', 'MessageId' => 'c-1', 'TopicArn' => self::TOPIC, 'Message' => 'You have chosen to subscribe', 'SubscribeURL' => $url, 'Token' => 'tok', 'Timestamp' => now()->utc()->format('Y-m-d\TH:i:s.v\Z')]);
        Http::fake([self::CERT_URL => Http::response($this->certificate()[1]), 'sns.ap-southeast-1.amazonaws.com/?Action=ConfirmSubscription*' => Http::response('ok')]);
        $this->sendBkash($sub('https://sns.ap-southeast-1.amazonaws.com/?Action=ConfirmSubscription&Token=tok'))->assertOk();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ConfirmSubscription'));
        $this->sendBkash($sub('https://evil.test/?Action=ConfirmSubscription'))->assertOk();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil'));
    }

    // ---- SSLCommerz ----

    private function ipn(string $orderNo): array
    {
        $d = json_decode(str_replace('{ORDER_NO}', $orderNo, file_get_contents(base_path('tests/Fixtures/gateways/sslcommerz-ipn.json'))), true);
        unset($d['_source']);

        return $d;
    }

    public function test_sslcommerz_pays_only_when_the_validation_api_agrees_and_ignores_replays(): void
    {
        $order = $this->order('sslcommerz');
        config(['store.webhooks.sslcommerz.enabled' => true, 'store.webhooks.sslcommerz.allow_ips' => '103.26.139.87']);
        $post = fn (array $d, string $ip = '103.26.139.87') => $this->call('POST', '/api/webhooks/payments/sslcommerz', $d, [], [], ['REMOTE_ADDR' => $ip, 'HTTP_ACCEPT' => 'application/json']);

        $post($this->ipn($order->order_no), '198.51.100.7')->assertForbidden();

        // the validation API does not confirm it: nothing changes (a notification never marks a failure either)
        $answer = ['status' => 'INVALID_TRANSACTION'];
        Http::fake(['sandbox.sslcommerz.com/validator/*' => function () use (&$answer) {
            return Http::response($answer);
        }]);
        $post(['val_id' => 'FORGED'] + $this->ipn($order->order_no))->assertOk();
        $this->assertSame('unpaid', $order->fresh()->payment_status);

        $answer = ['status' => 'VALID', 'tran_id' => $order->order_no, 'amount' => '40.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK9'];
        $order->update(['total' => '40.00']);
        $post($this->ipn($order->order_no))->assertOk()->assertJson(['status' => 'ok']);
        $this->assertSame(['paid', 'BANK9'], [$order->fresh()->payment_status, $order->fresh()->payment_reference]);
        $post($this->ipn($order->order_no))->assertOk()->assertJson(['status' => 'already received']);
        $this->assertSame(2, WebhookEvent::count());
        $post(['tran_id' => 'NOPE'] + $this->ipn($order->order_no))->assertNotFound();
        $post(['val_id' => '../x'] + $this->ipn($order->order_no))->assertUnprocessable();
    }

    public function test_a_gateway_outage_asks_for_the_message_again(): void
    {
        $order = $this->order('sslcommerz');
        config(['store.webhooks.sslcommerz.enabled' => true, 'store.webhooks.sslcommerz.allow_ips' => '', 'store.payments.sslcommerz.store_id' => '']);
        $this->postJson('/api/webhooks/payments/sslcommerz', $this->ipn($order->order_no))->assertStatus(503);
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_only_an_admin_sees_the_driver_status_and_every_gateway_says_unverified(): void
    {
        $this->asStaff($this->staff('Manager'))->getJson('/api/settings/integrations')->assertForbidden();
        $d = $this->asStaff($this->staff('Admin'))->getJson('/api/settings/integrations')->assertOk()->json();
        $this->assertSame([false, false, false], array_column($d['payments'], 'verified'));
        $this->assertSame([false, false, false], array_column($d['couriers'], 'verified'));
        $this->assertSame([false, false], array_column($d['webhooks'], 'enabled'));
        $this->assertSame(['Pathao', 'Steadfast', 'RedX', 'Nagad'], $d['no_webhook_docs']);
        $this->assertStringNotContainsString('password', strtolower((string) json_encode($d['payments'])));
    }
}
