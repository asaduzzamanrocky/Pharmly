<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\Setting;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class OnlineOrdersApiTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->token] = $this->registerCustomer();
    }

    /** Place an order as the customer and return the order JSON. */
    private function place(array $payload, ?string $token = null, int $status = 201): array
    {
        return $this->as($token ?? $this->token)->postJson('/api/store/orders', $payload)->assertStatus($status)->json();
    }

    private function stock(Medicine $m): int
    {
        return (int) Batch::where('medicine_id', $m->id)->sum('qty_available');
    }

    // ---- placing an order ----

    public function test_an_order_is_priced_by_the_server_with_vat_and_delivery_fee(): void
    {
        Setting::updateOrCreate(['key' => 'prices_include_vat'], ['value' => '0']);   // these tests are about VAT added on top
        $m = $this->medicine('Napa', ['selling_price' => '1.50', 'tax_rate' => 5]);
        $this->batch($m, 1000);
        $this->setting('delivery_fee', '60.00');

        // a strip of 10 tablets at 1.50 = 15.00, VAT 5% = 0.75; prices sent by the browser are ignored
        $payload = $this->checkout($m, ['items' => [['medicine_id' => $m->id, 'sale_unit' => 'strip', 'quantity' => 2, 'unit_price' => '0.01']]]);
        $res = $this->place($payload);

        $o = $res['order'];
        $this->assertMatchesRegularExpression('/^ON-\d{8}-\d{6}$/', $o['order_no']);
        $this->assertSame('pending', $o['status']);
        $this->assertSame('30.00', $o['subtotal']);
        $this->assertSame('1.50', $o['tax_total']);
        $this->assertSame('60.00', $o['delivery_fee']);
        $this->assertSame('91.50', $o['total']);
        $this->assertSame(20, $o['items'][0]['base_qty']);
        $this->assertSame('1.50', $o['items'][0]['unit_price']);
        $this->assertSame('Mirpur', $o['address']['area']);
        $this->assertNull($res['payment']['redirect_url']);
        $this->assertSame(1000, $this->stock($m));        // nothing is taken from stock until staff confirm
    }

    public function test_pickup_orders_have_no_delivery_fee_or_address(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);

        $o = $this->place(['items' => [['medicine_id' => $m->id, 'sale_unit' => 'unit', 'quantity' => 3]], 'delivery_option' => 'pickup', 'payment_method' => 'cod'])['order'];

        $this->assertSame('0.00', $o['delivery_fee']);
        $this->assertSame('6.00', $o['total']);
        $this->assertNull($o['address']);
    }

    public function test_quote_returns_totals_without_creating_an_order(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);

        $this->as($this->token)->postJson('/api/store/checkout/quote', ['items' => [['medicine_id' => $m->id, 'sale_unit' => 'unit', 'quantity' => 5]], 'delivery_option' => 'delivery'])
            ->assertOk()->assertJsonPath('subtotal', '10.00')->assertJsonPath('total', '70.00')->assertJsonPath('requires_prescription', false);
        $this->assertSame(0, Order::count());
    }

    public function test_a_saved_address_can_be_used(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $id = $this->as($this->token)->postJson('/api/store/addresses', $this->address(['area' => 'Banani']))->json('id');

        $payload = $this->checkout($m);
        unset($payload['address']);
        $o = $this->place($payload + ['address_id' => $id])['order'];

        $this->assertSame('Banani', $o['address']['area']);
    }

    public function test_bad_carts_are_refused_and_create_nothing(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 15);                                    // 1 strip + 5 tablets
        $controlled = $this->medicine('Diazepam', ['is_controlled' => true]);
        $this->batch($controlled, 100);
        $offline = $this->medicine('Offline', ['is_online' => false]);
        $this->batch($offline, 100);
        $rx = $this->medicine('Amoxil', ['requires_prescription' => true]);
        $this->batch($rx, 100);
        $strips = $this->medicine('Syrup', ['units_per_strip' => 1, 'strips_per_box' => 1]);
        $this->batch($strips, 100);

        $bad = [
            'too many' => [$this->checkout($m, [], 2, 'strip'), 'items.0.quantity'],
            'controlled' => [$this->checkout($controlled, [], 1, 'unit'), 'items.0.medicine_id'],
            'not online' => [$this->checkout($offline, [], 1, 'unit'), 'items.0.medicine_id'],
            'rx while switched off' => [$this->checkout($rx, [], 1, 'unit'), 'items.0.medicine_id'],
            'no strips for a bottle' => [$this->checkout($strips, [], 1, 'strip'), 'items.0.sale_unit'],
            'unknown medicine' => [['items' => [['medicine_id' => 9999, 'sale_unit' => 'unit', 'quantity' => 1]]] + $this->checkout($m), 'items.0.medicine_id'],
            'two lines oversell together' => [['items' => [
                ['medicine_id' => $m->id, 'sale_unit' => 'strip', 'quantity' => 1],
                ['medicine_id' => $m->id, 'sale_unit' => 'unit', 'quantity' => 6],
            ]] + $this->checkout($m), 'items.1.quantity'],
            'no address for delivery' => [array_diff_key($this->checkout($m), ['address' => 1]), 'address.recipient_name'],
            'bad phone' => [$this->checkout($m, ['address' => $this->address(['recipient_phone' => '123'])]), 'address.recipient_phone'],
            'bad payment method' => [$this->checkout($m, ['payment_method' => 'cheque']), 'payment_method'],
            'zero quantity' => [$this->checkout($m, [], 0), 'items.0.quantity'],
        ];

        foreach ($bad as $label => [$payload, $field]) {
            $this->as($this->token)->postJson('/api/store/orders', $payload)->assertUnprocessable()->assertJsonValidationErrors($field, responseKey: 'errors');
        }
        $this->assertSame(0, Order::count());
    }

    public function test_expired_stock_cannot_be_ordered(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100, -1);

        $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, [], 1, 'unit'))->assertUnprocessable();
    }

    public function test_customers_only_see_their_own_orders(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $no = $this->place($this->checkout($m))['order']['order_no'];
        [$other] = $this->registerCustomer('01911111111', 'Other');

        $this->as($other)->getJson("/api/store/orders/$no")->assertNotFound();
        $this->as($other)->postJson("/api/store/orders/$no/cancel")->assertNotFound();
        $this->as($other)->getJson('/api/store/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->as($this->token)->getJson("/api/store/orders/$no")->assertOk()->assertJsonPath('order_no', $no);
        $this->as($this->token)->getJson('/api/store/orders')->assertJsonCount(1, 'data');
    }

    // ---- prescriptions ----

    private function rxOrder(): array
    {
        $this->setting('online_rx_enabled', '1');
        $rx = $this->medicine('Amoxil', ['requires_prescription' => true]);
        $this->batch($rx, 100);

        return [$rx, $this->place($this->checkout($rx))['order']];
    }

    public function test_a_prescription_order_is_on_hold_until_a_pharmacist_verifies_the_prescription(): void
    {
        \Storage::fake('local');
        [$rx, $order] = $this->rxOrder();
        $this->assertSame('on_hold', $order['status']);
        $this->assertTrue($order['needs_prescription_upload']);

        $file = UploadedFile::fake()->image('rx.jpg');
        $up = $this->as($this->token)->post("/api/store/orders/{$order['order_no']}/prescriptions", ['file' => $file, 'doctor_name' => 'Dr. Akter', 'issued_date' => now()->toDateString()], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $this->assertFalse($up['needs_prescription_upload']);
        $this->assertSame('pending', $up['prescriptions'][0]['status']);
        $this->assertArrayNotHasKey('image_path', $up['prescriptions'][0]);

        // stored on the private disk, never in public storage
        $path = Prescription::first()->image_path;
        \Storage::disk('local')->assertExists($path);
        \Storage::disk('public')->assertMissing($path);

        // still on hold: staff cannot confirm it
        $manager = $this->staff('Manager');
        $this->asStaff($manager)->postJson("/api/online-orders/{$order['id']}/confirm")->assertUnprocessable();

        $pid = Prescription::first()->id;
        $this->asStaff($manager)->postJson("/api/prescriptions/$pid/verify")->assertForbidden();   // a pharmacist verifies
        $pharmacist = $this->staff('Pharmacist');
        $this->asStaff($pharmacist)->postJson("/api/prescriptions/$pid/verify")->assertOk()->assertJsonPath('status', 'verified');

        $this->assertSame('pending', Order::first()->status);
        $this->asStaff($pharmacist)->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk()->assertJsonPath('status', 'confirmed');
    }

    public function test_prescription_files_are_validated_and_only_the_pharmacy_team_can_open_them_and_it_is_logged(): void
    {
        \Storage::fake('local');
        [$rx, $order] = $this->rxOrder();
        $url = "/api/store/orders/{$order['order_no']}/prescriptions";
        $accept = ['Accept' => 'application/json'];

        $this->as($this->token)->post($url, ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')], $accept)->assertUnprocessable();
        $this->as($this->token)->post($url, ['file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')], $accept)->assertUnprocessable();
        $this->as($this->token)->post($url, [], $accept)->assertUnprocessable();
        $this->as($this->token)->post($url, ['file' => UploadedFile::fake()->create('rx.pdf', 100, 'application/pdf')], $accept)->assertCreated();

        $pid = Prescription::first()->id;
        $this->as($this->token)->getJson("/api/prescriptions/$pid/file")->assertForbidden();      // customer token on a staff route
        $this->asStaff($this->staff('Cashier'))->getJson("/api/prescriptions/$pid/file")->assertForbidden();
        $this->asStaff($this->staff('Delivery'))->getJson('/api/prescriptions')->assertForbidden();

        $pharmacist = $this->staff('Pharmacist');
        $this->asStaff($pharmacist)->get("/api/prescriptions/$pid/file")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('prescription_access_logs', ['prescription_id' => $pid, 'user_id' => $pharmacist->id, 'action' => 'view']);
    }

    public function test_a_rejected_prescription_leaves_the_order_on_hold_and_the_customer_can_upload_again(): void
    {
        \Storage::fake('local');
        [$rx, $order] = $this->rxOrder();
        $url = "/api/store/orders/{$order['order_no']}/prescriptions";
        $this->as($this->token)->post($url, ['file' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated();

        $pid = Prescription::first()->id;
        $pharmacist = $this->staff('Pharmacist');
        $this->asStaff($pharmacist)->postJson("/api/prescriptions/$pid/reject")->assertUnprocessable();       // a reason is required
        $this->asStaff($pharmacist)->postJson("/api/prescriptions/$pid/reject", ['reason' => 'Unreadable'])->assertOk();
        $this->asStaff($pharmacist)->postJson("/api/prescriptions/$pid/verify")->assertUnprocessable();         // already decided

        $again = $this->as($this->token)->getJson("/api/store/orders/{$order['order_no']}")->json();
        $this->assertSame('on_hold', $again['status']);
        $this->assertTrue($again['needs_prescription_upload']);
        $this->assertSame('Unreadable', $again['prescriptions'][0]['reject_reason']);
        $this->as($this->token)->post($url, ['file' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_a_manager_sees_only_order_no_total_and_status_of_a_prescription_order_and_gets_403_on_the_details(): void
    {
        \Storage::fake('local');
        [$rx, $order] = $this->rxOrder();
        $this->as($this->token)->post("/api/store/orders/{$order['order_no']}/prescriptions", ['file' => UploadedFile::fake()->image('a.jpg'), 'doctor_name' => 'Dr. Akter'], ['Accept' => 'application/json'])->assertCreated();
        $pid = Prescription::first()->id;
        $manager = $this->staff('Manager');

        // prescription endpoints: patient, doctor and image are Admin / Pharmacist only
        $this->asStaff($manager)->getJson('/api/prescriptions')->assertForbidden();
        $this->asStaff($manager)->getJson("/api/prescriptions/$pid")->assertForbidden();
        $this->asStaff($manager)->getJson("/api/prescriptions/$pid/file")->assertForbidden();
        $this->asStaff($this->staff('Cashier'))->getJson("/api/prescriptions/$pid")->assertForbidden();
        foreach (['Pharmacist', 'Admin'] as $role) {
            $this->asStaff($this->staff($role))->getJson("/api/prescriptions/$pid")->assertOk()->assertJsonPath('doctor_name', 'Dr. Akter');
        }

        // order list: only order no, total and status; the detail is 403
        $row = $this->asStaff($manager)->getJson('/api/online-orders')->assertOk()->json('data.0');
        $this->assertSame(['id', 'order_no', 'requires_prescription', 'restricted', 'status', 'total'], collect($row)->keys()->sort()->values()->all());
        $this->assertSame($order['order_no'], $row['order_no']);
        $this->asStaff($manager)->getJson("/api/online-orders/{$order['id']}")->assertForbidden();
        $this->asStaff($manager)->getJson('/api/online-orders?search='.urlencode($this->customer->name ?? 'zzz-none'))->assertOk()->assertJsonCount(0, 'data');   // cannot find it by patient name

        // an action by a Manager does not leak the details either
        $this->asStaff($manager)->postJson("/api/online-orders/{$order['id']}/cancel", ['reason' => 'test'])->assertOk()->assertJsonPath('restricted', true)->assertJsonMissingPath('customer');

        // a pharmacist and an Admin still see everything
        foreach (['Pharmacist', 'Admin'] as $role) {
            $this->asStaff($this->staff($role))->getJson("/api/online-orders/{$order['id']}")->assertOk()->assertJsonPath('items.0.name', 'Amoxil 500 mg')->assertJsonStructure(['customer', 'prescriptions']);
        }
    }

    public function test_a_delivery_user_sees_only_what_delivery_needs_and_never_the_prescription_side(): void
    {
        \Storage::fake('local');
        [$rx, $order] = $this->rxOrder();
        $this->as($this->token)->post("/api/store/orders/{$order['order_no']}/prescriptions", ['file' => UploadedFile::fake()->image('a.jpg'), 'doctor_name' => 'Dr. Secret'], ['Accept' => 'application/json'])->assertCreated();
        $pid = Prescription::first()->id;
        Order::whereKey($order['id'])->update(['note' => 'allergic to penicillin']);
        $driver = $this->staff('Delivery');

        // the prescription endpoints stay closed
        $this->asStaff($driver)->getJson('/api/prescriptions')->assertForbidden();
        $this->asStaff($driver)->getJson("/api/prescriptions/$pid")->assertForbidden();
        $this->asStaff($driver)->getJson("/api/prescriptions/$pid/file")->assertForbidden();

        // the detail: address, phone, items, total and the cash to collect, nothing else
        $res = $this->asStaff($driver)->getJson("/api/online-orders/{$order['id']}")->assertOk();
        $d = $res->json();
        $res->assertJsonPath('items.0.name', 'Amoxil 500 mg')->assertJsonPath('total', $order['total'])->assertJsonPath('cod_amount', $order['total'])
            ->assertJsonPath('payment.method', 'cod')->assertJsonPath('prescriptions', [])->assertJsonPath('batches', [])->assertJsonPath('note', null)->assertJsonPath('refund', null);
        $this->assertNotEmpty($d['customer']['phone']);
        $raw = json_encode($d);
        foreach (['Dr. Secret', 'allergic', 'image_path', 'doctor_name', 'reject_reason', 'agent_reading', 'confirmed_by', 'original_name'] as $leak) {
            $this->assertStringNotContainsString($leak, $raw, "a Delivery user must not see $leak");
        }

        // the list: who, where, how much; no prescription facts
        $row = $this->asStaff($driver)->getJson('/api/online-orders')->assertOk()->json('data.0');
        $this->assertSame($order['order_no'], $row['order_no']);
        $this->assertFalse($row['requires_prescription']);
        $this->assertSame('delivery', $row['restricted']);
        $this->assertNull($row['customer']['id']);

        // a Delivery user cannot confirm, cancel or refund
        $this->asStaff($driver)->postJson("/api/online-orders/{$order['id']}/confirm")->assertForbidden();
        $this->asStaff($driver)->postJson("/api/online-orders/{$order['id']}/cancel", ['reason' => 'x'])->assertForbidden();

        // a pharmacist still sees the doctor and the note
        $this->asStaff($this->staff('Pharmacist'))->getJson("/api/online-orders/{$order['id']}")->assertOk()->assertJsonPath('prescriptions.0.doctor_name', 'Dr. Secret')->assertJsonPath('note', 'allergic to penicillin');
    }

    public function test_a_manager_still_sees_normal_online_orders_in_full(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $order = $this->place($this->checkout($m))['order'];
        $manager = $this->staff('Manager');

        $this->asStaff($manager)->getJson("/api/online-orders/{$order['id']}")->assertOk()->assertJsonStructure(['customer', 'items', 'address']);
        $this->asStaff($manager)->getJson('/api/online-orders')->assertOk()->assertJsonStructure(['data' => [['customer', 'payment_method']]]);
    }

    public function test_prescriptions_cannot_be_added_to_orders_that_do_not_need_one(): void
    {
        \Storage::fake('local');
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $no = $this->place($this->checkout($m))['order']['order_no'];

        $this->as($this->token)->post("/api/store/orders/$no/prescriptions", ['file' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    // ---- staff: confirm, pack, ship, deliver ----

    public function test_confirming_takes_stock_from_the_earliest_expiring_batches_and_records_movements(): void
    {
        $m = $this->medicine('Napa');
        $late = $this->batch($m, 100, 300, 'LATE');
        $soon = $this->batch($m, 15, 30, 'SOON');
        $order = $this->place($this->checkout($m, [], 2, 'strip'))['order'];       // 20 tablets: 15 from SOON + 5 from LATE

        $staff = $this->staff('Pharmacist');
        $res = $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk()->json();

        $this->assertSame('confirmed', $res['status']);
        $this->assertSame(0, $soon->fresh()->qty_available);
        $this->assertSame(95, $late->fresh()->qty_available);
        $this->assertSame(['SOON' => 15, 'LATE' => 5], collect($res['batches'])->pluck('base_qty', 'batch_no')->all());
        $this->assertSame(2, StockMovement::where('type', StockMovement::SALE)->count());
        $this->assertSame(-15, (int) StockMovement::where('batch_id', $soon->id)->where('type', 'sale')->value('quantity'));

        // confirming twice does not take stock twice
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertUnprocessable();
        $this->assertSame(95, $late->fresh()->qty_available);
    }

    public function test_confirm_fails_cleanly_when_the_stock_has_gone(): void
    {
        $m = $this->medicine('Napa');
        $batch = $this->batch($m, 20);
        $order = $this->place($this->checkout($m, [], 2, 'strip'))['order'];
        $batch->update(['qty_available' => 5]);              // sold in the shop meanwhile

        $this->asStaff($this->staff('Manager'))->postJson("/api/online-orders/{$order['id']}/confirm")
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertSame('pending', Order::first()->status);
        $this->assertSame(5, $batch->fresh()->qty_available);
        $this->assertSame(0, StockMovement::where('type', 'sale')->count());
    }

    public function test_an_expired_batch_is_never_picked_at_confirmation(): void
    {
        $m = $this->medicine('Napa');
        $good = $this->batch($m, 20, 100);
        $order = $this->place($this->checkout($m, [], 1, 'strip'))['order'];
        $old = $this->batch($m, 50, -2, 'OLD');              // arrives expired: must be skipped

        $res = $this->asStaff($this->staff('Manager'))->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk()->json();
        $this->assertSame(['B'], array_map(fn ($b) => 'B', $res['batches']));
        $this->assertSame(50, $old->fresh()->qty_available);
        $this->assertSame(10, $good->fresh()->qty_available);
    }

    public function test_the_full_delivery_flow_with_the_manual_courier_and_cash_on_delivery(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $order = $this->place($this->checkout($m))['order'];
        $id = $order['id'];
        $pharmacist = $this->staff('Pharmacist');
        $api = fn () => $this->asStaff($pharmacist);

        $api()->postJson("/api/online-orders/$id/pack")->assertUnprocessable();              // not confirmed yet
        $api()->postJson("/api/online-orders/$id/confirm")->assertOk();
        $api()->postJson("/api/online-orders/$id/ship")->assertUnprocessable();               // not packed yet
        $api()->postJson("/api/online-orders/$id/pack")->assertOk()->assertJsonPath('status', 'packed');
        $api()->postJson("/api/online-orders/$id/ship", ['courier' => 'manual', 'tracking_no' => 'RIDER-77'])
            ->assertOk()->assertJsonPath('status', 'shipped')->assertJsonPath('delivery.courier', 'manual')->assertJsonPath('delivery.tracking_no', 'RIDER-77');

        $rider = $this->staff('Delivery');
        $this->asStaff($rider)->postJson("/api/online-orders/$id/cancel", ['reason' => 'x'])->assertForbidden();
        $this->asStaff($rider)->postJson("/api/online-orders/$id/deliver")->assertOk()
            ->assertJsonPath('status', 'delivered')->assertJsonPath('payment.status', 'paid')->assertJsonPath('delivery.status', 'delivered');

        // the customer sees the tracking number and the timeline
        $mine = $this->as($this->token)->getJson("/api/store/orders/{$order['order_no']}")->json();
        $this->assertSame('RIDER-77', $mine['delivery']['tracking_no']);
        $this->assertNotNull($mine['timeline']['delivered']);

        $api()->postJson("/api/online-orders/$id/cancel", ['reason' => 'late'])->assertUnprocessable();   // delivered orders are final
    }

    public function test_pickup_orders_skip_shipping_and_are_delivered_from_packed(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $order = $this->place(['items' => [['medicine_id' => $m->id, 'sale_unit' => 'strip', 'quantity' => 1]], 'delivery_option' => 'pickup', 'payment_method' => 'cod'])['order'];
        $staff = $this->staff('Manager');
        $api = fn () => $this->asStaff($staff);

        $api()->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk();
        $api()->postJson("/api/online-orders/{$order['id']}/pack")->assertOk();
        $api()->postJson("/api/online-orders/{$order['id']}/ship")->assertUnprocessable();
        $api()->postJson("/api/online-orders/{$order['id']}/deliver")->assertOk()->assertJsonPath('status', 'delivered');
    }

    // ---- cancelling ----

    public function test_cancelling_a_confirmed_order_puts_stock_back_into_the_same_batches(): void
    {
        $m = $this->medicine('Napa');
        $a = $this->batch($m, 15, 30, 'A');
        $b = $this->batch($m, 100, 200, 'B');
        $order = $this->place($this->checkout($m, [], 2, 'strip'))['order'];
        $staff = $this->staff('Manager');
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk();
        $this->assertSame([0, 95], [$a->fresh()->qty_available, $b->fresh()->qty_available]);

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/cancel")->assertUnprocessable();    // a reason is required
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/cancel", ['reason' => 'Customer called'])
            ->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('cancel_reason', 'Customer called');

        $this->assertSame([15, 100], [$a->fresh()->qty_available, $b->fresh()->qty_available]);
        $this->assertSame(2, StockMovement::where('type', StockMovement::RETURN)->count());

        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/cancel", ['reason' => 'again'])->assertUnprocessable();
        $this->assertSame([15, 100], [$a->fresh()->qty_available, $b->fresh()->qty_available]);
    }

    public function test_customers_can_cancel_only_before_the_shop_confirms(): void
    {
        $m = $this->medicine('Napa');
        $batch = $this->batch($m, 100);
        $first = $this->place($this->checkout($m))['order'];
        $second = $this->place($this->checkout($m))['order'];

        $this->as($this->token)->postJson("/api/store/orders/{$first['order_no']}/cancel")->assertOk()->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('cancel_reason', 'Cancelled by the customer');
        $this->assertSame(100, $batch->fresh()->qty_available);

        $this->asStaff($this->staff('Manager'))->postJson("/api/online-orders/{$second['id']}/confirm")->assertOk();
        $this->as($this->token)->postJson("/api/store/orders/{$second['order_no']}/cancel")->assertUnprocessable();
        $this->assertSame(90, $batch->fresh()->qty_available);
    }

    // ---- staff access ----

    public function test_online_order_pages_are_for_the_right_roles(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 100);
        $order = $this->place($this->checkout($m))['order'];

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();                       // drop the customer's bearer token
        $this->getJson('/api/online-orders')->assertUnauthorized();
        $this->asStaff($this->staff('Cashier'))->getJson('/api/online-orders')->assertForbidden();
        $this->asStaff($this->staff('Cashier'))->getJson("/api/online-orders/{$order['id']}")->assertForbidden();
        $this->asStaff($this->staff('Delivery'))->getJson('/api/online-orders')->assertOk();
        $this->asStaff($this->staff('Delivery'))->postJson("/api/online-orders/{$order['id']}/confirm")->assertForbidden();
        $this->asStaff($this->staff('Pharmacist'))->getJson("/api/online-orders/{$order['id']}")->assertOk()
            ->assertJsonPath('customer.phone', '01712345678');
    }

    public function test_staff_can_filter_and_search_the_order_list_and_see_the_summary(): void
    {
        $m = $this->medicine('Napa');
        $this->batch($m, 1000);
        $a = $this->place($this->checkout($m))['order'];
        $b = $this->place($this->checkout($m), $this->registerCustomer('01955555555', 'Sumi')[0])['order'];
        $staff = $this->staff('Manager');
        $this->asStaff($staff)->postJson("/api/online-orders/{$a['id']}/confirm")->assertOk();

        $list = fn (string $q) => collect($this->asStaff($staff)->getJson("/api/online-orders?$q")->assertOk()->json('data'))->pluck('order_no')->all();
        $this->assertSame([$a['order_no']], $list('status=confirmed'));
        $this->assertSame([$b['order_no']], $list('search=01955555555'));
        $this->assertSame([$b['order_no']], $list('search=%2B8801955555555'));
        $this->assertSame([$b['order_no']], $list('search=Sumi'));
        $this->assertSame([$a['order_no']], $list('search='.$a['order_no']));
        $this->assertCount(2, $list(''));

        $this->asStaff($staff)->getJson('/api/online-orders/summary')->assertOk()->assertJsonPath('confirmed', 1)->assertJsonPath('pending', 1)->assertJsonPath('delivered', 0);
    }
}
