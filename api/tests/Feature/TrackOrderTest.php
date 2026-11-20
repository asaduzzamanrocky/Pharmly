<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Order tracking without a login: order number + phone, one answer for everything that does not match, rate limits, a short-lived signed invoice link. */
class TrackOrderTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('x');
        $this->setting('shop_name', 'Karim Pharmacy');
        [$token, $account] = $this->registerCustomer('01712345678', 'Rahim Uddin');
        $m = $this->medicine('Napa', ['selling_price' => '2.00', 'strength' => '500 mg']);
        $this->batch($m, 200);
        $id = $this->as($token)->postJson('/api/store/orders', $this->checkout($m, [
            'address' => $this->address(['recipient_name' => 'Karim Ali', 'recipient_phone' => '01899887766', 'address_line' => 'House 5, Road 3, Secret Street', 'area' => 'Mirpur', 'city' => 'Dhaka']),
            'note' => 'Ring the bell twice', 'payment_method' => 'cod',
        ], 2))->assertCreated()->json('order.id');
        $this->order = Order::findOrFail($id);
        $this->order->forceFill(['payment_reference' => 'TRX-SECRET-123'])->save();
        app('auth')->forgetGuards();
        $this->flushHeaders();
    }

    private function track(array $body, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/store/orders/track', $body);
    }

    private function ok(): array
    {
        return ['order_no' => $this->order->order_no, 'phone' => '01712345678'];
    }

    // ---- a match ----

    public function test_the_order_number_with_the_account_phone_or_the_delivery_phone_in_any_format_shows_the_order(): void
    {
        foreach (['01712345678', '+8801712345678', '880 1712-345678', '01899887766', '+880 1899 887766'] as $phone) {
            RateLimiter::clear('x');
            $this->track(['order_no' => strtolower($this->order->order_no), 'phone' => $phone], '10.1.'.random_int(1, 250).'.1')->assertOk()->assertJsonPath('order_no', $this->order->order_no);
        }
    }

    public function test_the_answer_has_what_a_customer_needs_and_nothing_private(): void
    {
        Delivery::create(['order_id' => $this->order->id, 'courier' => 'pathao', 'tracking_no' => 'PT-778899', 'status' => 'in_transit']);
        $this->order->forceFill(['delivery_zone_name' => 'Dhaka city', 'delivery_eta' => 'Same day', 'ship_district' => 'Dhaka'])->save();
        $res = $this->track($this->ok())->assertOk();

        $res->assertJsonPath('status', $this->order->status)->assertJsonPath('payment_method', 'cod')->assertJsonPath('items.0.name', 'Napa 500 mg')->assertJsonPath('items.0.quantity', 2)
            ->assertJsonPath('delivery.option', 'delivery')->assertJsonPath('delivery.area', 'Mirpur')->assertJsonPath('delivery.district', 'Dhaka')->assertJsonPath('delivery.zone', 'Dhaka city')
            ->assertJsonPath('delivery.estimated_time', 'Same day')->assertJsonPath('delivery.courier', 'pathao')->assertJsonPath('delivery.tracking_no', 'PT-778899')->assertJsonPath('delivery.courier_status', 'in_transit');
        $this->assertSame('private, no-store', $res->headers->get('Cache-Control') ? str_replace('no-store, private', 'private, no-store', $res->headers->get('Cache-Control')) : '');

        $body = $res->getContent();
        foreach (['Secret Street', 'House 5', 'Ring the bell', 'TRX-SECRET-123', 'Karim Ali', '01899887766', '01712345678', 'Rahim Uddin', 'prescription_image', 'image_path'] as $private) {
            $this->assertStringNotContainsString($private, $body, "tracking must not show [$private]");
        }
    }

    public function test_the_invoice_link_is_signed_short_lived_and_not_given_for_a_cancelled_order(): void
    {
        $url = $this->track($this->ok())->assertOk()->json('invoice_url');
        $this->assertStringStartsWith('/api/store/track/invoice/'.$this->order->id, $url);
        $this->assertStringContainsString('signature=', $url);

        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get("/api/store/track/invoice/{$this->order->id}")->assertForbidden();                         // no signature
        $this->get(preg_replace('/signature=[^&]+/', 'signature=abc', $url))->assertForbidden();             // a wrong signature
        $other = str_replace('/invoice/'.$this->order->id, '/invoice/'.($this->order->id + 1), $url);
        $this->get($other)->assertForbidden();                                                                // the link of another order
        $this->travel(16)->minutes();
        $this->get($url)->assertForbidden();                                                                  // expired after 15 minutes
        $this->travelBack();

        $this->order->forceFill(['status' => Order::CANCELLED, 'cancelled_at' => now()])->save();
        $this->track($this->ok())->assertOk()->assertJsonPath('invoice_url', null)->assertJsonPath('status', 'cancelled');
    }

    // ---- no match: one answer for everything ----

    public function test_an_unknown_number_a_wrong_phone_and_a_badly_written_phone_all_get_the_same_answer(): void
    {
        $answers = [];
        foreach ([
            ['order_no' => 'ON-20990101-999999', 'phone' => '01712345678'],              // no such order
            ['order_no' => $this->order->order_no, 'phone' => '01712345679'],            // right order, wrong phone
            ['order_no' => $this->order->order_no, 'phone' => '01812345678'],
            ['order_no' => $this->order->order_no, 'phone' => '12345'],                  // not a phone number
            ['order_no' => $this->order->order_no, 'phone' => 'abcdefghijk'],
            ['order_no' => $this->order->order_no, 'phone' => '+44 20 7946 0958'],       // a foreign number
            ['order_no' => '%', 'phone' => '01712345678'],
        ] as $i => $body) {
            $res = $this->track($body, '10.2.0.'.($i + 1))->assertNotFound();
            $answers[] = [$res->getStatusCode(), $res->getContent(), $res->headers->get('Cache-Control')];
        }
        $this->assertCount(1, array_unique($answers, SORT_REGULAR), 'the answers cannot tell a missing order from a wrong phone');
        $this->assertStringContainsString('could not find an order with that number and phone', $answers[0][1]);
        $this->assertStringNotContainsString($this->order->order_no, $answers[1][1]);
    }

    public function test_both_fields_are_required(): void
    {
        $this->track(['order_no' => $this->order->order_no])->assertUnprocessable();
        $this->track(['phone' => '01712345678'])->assertUnprocessable();
        $this->track([])->assertUnprocessable();
    }

    // ---- rate limits ----

    public function test_one_address_can_try_only_ten_times_a_minute(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->track(['order_no' => "ON-X-$i", 'phone' => '0171234567'.($i % 10)], '10.3.0.1')->assertNotFound();
        }
        $res = $this->track($this->ok(), '10.3.0.1')->assertStatus(429);              // even the right pair is refused over the limit
        $this->assertNotNull($res->headers->get('Retry-After'));
        $this->track($this->ok(), '10.3.0.2')->assertOk();                             // another address is fine
    }

    public function test_one_order_number_cannot_be_guessed_at_from_many_addresses(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->track(['order_no' => $this->order->order_no, 'phone' => '0181234567'.$i], '10.4.0.'.$i)->assertNotFound();
        }
        $this->track(['order_no' => $this->order->order_no, 'phone' => '01812345670'], '10.4.0.99')->assertStatus(429);
        $this->track($this->ok(), '10.4.0.100')->assertStatus(429);                    // the order is locked for the hour, for everyone
    }

    public function test_one_phone_number_cannot_be_used_to_walk_through_many_order_numbers(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->track(['order_no' => "ON-WALK-$i", 'phone' => '01712345678'], '10.5.0.'.$i)->assertNotFound();
        }
        $this->track(['order_no' => 'ON-WALK-16', 'phone' => '01712345678'], '10.5.0.200')->assertStatus(429);
    }
}
