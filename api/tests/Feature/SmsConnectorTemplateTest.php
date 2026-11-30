<?php

namespace Tests\Feature;

use App\Models\SmsMessage;
use App\Services\Messaging\Sms\GatewayManager;
use App\Services\Messaging\Sms\SmsGateway;
use App\Services\Messaging\Sms\SmsPermanentException;
use App\Services\Messaging\Sms\SmsRequest;
use App\Services\Messaging\Sms\SmsTransientException;
use App\Services\Messaging\Sms\TemplateSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The connector template (docs/sms-connector.md): request shape, error mapping, Bangla as Unicode, delivery reports. Faked answers only. */
class SmsConnectorTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['store.message_driver' => 'sms', 'sms.url' => 'https://sms.example.test/send', 'sms.api_key' => 'SECRET-KEY-123', 'sms.sender_id' => 'MyShop', 'sms.report_token' => str_repeat('r', 40)]);
    }

    private function send(string $text = 'Your code is 123456')
    {
        return (new TemplateSmsGateway)->send(new SmsRequest('01712345678', $text, 'ref-1'));
    }

    public function test_the_template_is_not_registered_so_it_can_never_send_by_mistake(): void
    {
        $this->assertSame([], GatewayManager::GATEWAYS);
    }

    public function test_it_sends_bangla_as_unicode_and_reads_an_accepted_answer(): void
    {
        Http::fake(['sms.example.test/*' => Http::response(['code' => 0, 'message_id' => 'MID-1'])]);
        $this->assertSame('MID-1', $this->send()->providerMessageId);
        $this->send('আপনার কোড 123456');
        $sent = Http::recorded()->map(fn ($pair) => $pair[0]->data())->all();
        $this->assertSame(['text', 'unicode'], array_column($sent, 'type'));
        $this->assertSame(['8801712345678', 'ref-1'], [$sent[0]['to'], $sent[0]['client_ref']]);
    }

    public function test_errors_are_retried_or_not_and_never_carry_the_number_text_or_key(): void
    {
        $answers = [
            [Http::response('busy', 429), SmsTransientException::class],
            [Http::response('oops', 503), SmsTransientException::class],
            [Http::response(['error' => 'no'], 401), SmsPermanentException::class],
            [Http::response(['code' => 105]), SmsTransientException::class],
            [Http::response(['code' => 7]), SmsPermanentException::class],
            [Http::response('not json'), SmsPermanentException::class],
        ];
        $i = 0;
        Http::fake(['sms.example.test/*' => function () use (&$i, $answers) {
            return $answers[$i][0];
        }]);
        foreach ($answers as $n => [, $class]) {
            $i = $n;
            try {
                $this->send('Secret 987654');
                $this->fail("answer $n was accepted");
            } catch (SmsTransientException|SmsPermanentException $e) {
                $this->assertInstanceOf($class, $e, "answer $n");
                foreach (['01712345678', '987654', 'SECRET-KEY-123'] as $secret) {
                    $this->assertStringNotContainsString($secret, $e->getMessage());
                }
            }
        }
    }

    public function test_a_network_timeout_is_worth_retrying(): void
    {
        Http::fake(fn (Request $r) => throw new ConnectionException('timed out'));
        $this->expectException(SmsTransientException::class);
        $this->send();
    }

    public function test_delivery_reports_need_the_secret_and_a_gateway_that_takes_them(): void
    {
        $row = SmsMessage::create(['reference' => (string) Str::uuid(), 'phone_hash' => str_repeat('a', 64), 'phone_masked' => '017******78', 'characters' => 20, 'segments' => 1, 'encoding' => 'GSM-7', 'status' => SmsMessage::SENT, 'provider_message_id' => 'MID-9']);

        // no gateway: the route does not exist
        $this->postJson('/api/webhooks/sms/delivery', [])->assertNotFound();
        $this->app->bind(SmsGateway::class, TemplateSmsGateway::class);
        $this->postJson('/api/webhooks/sms/delivery', ['message_id' => 'MID-9', 'status' => 'DELIVERED'])->assertForbidden();
        $this->postJson('/api/webhooks/sms/delivery?token='.str_repeat('x', 40), ['message_id' => 'MID-9', 'status' => 'DELIVERED'])->assertForbidden();

        $url = '/api/webhooks/sms/delivery';
        $headers = ['X-Report-Token' => str_repeat('r', 40)];
        $this->postJson($url, ['reports' => [['message_id' => 'MID-9', 'status' => 'DELIVERED'], ['message_id' => 'NOPE', 'status' => 'DELIVERED'], ['message_id' => 'MID-9', 'status' => 'WEIRD']]], $headers)->assertOk()->assertJson(['applied' => 1]);
        $this->postJson($url, ['message_id' => 'MID-9', 'status' => 'REJECTED'], $headers)->assertOk()->assertJson(['applied' => 0]);
        $this->assertSame(SmsMessage::DELIVERED, $row->fresh()->status);

        config(['sms.report_token' => 'short']);
        $this->postJson($url, ['message_id' => 'MID-9', 'status' => 'DELIVERED'], ['X-Report-Token' => 'short'])->assertForbidden();
    }
}
