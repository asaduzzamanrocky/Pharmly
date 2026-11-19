<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\DeliveryPartner;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\Medicine;
use App\Models\Order;
use App\Services\BusinessSettings;
use App\Services\DeliveryCharges;
use App\Support\BangladeshLocations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class DeliveryZonesTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    private Location $dhaka;

    private Location $dhanmondi;

    private Location $gulshan;

    private Location $chattogram;

    private DeliveryPartner $own;

    private DeliveryPartner $courier;

    private Medicine $med;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->token] = $this->registerCustomer();
        $this->dhaka = $this->district('Dhaka');
        $this->chattogram = $this->district('Chattogram');
        $this->dhanmondi = Location::create(['type' => 'area', 'name' => 'Dhanmondi', 'name_key' => 'dhanmondi', 'parent_id' => $this->dhaka->id]);
        $this->gulshan = Location::create(['type' => 'area', 'name' => 'Gulshan', 'name_key' => 'gulshan', 'parent_id' => $this->dhaka->id]);
        Branch::query()->where('is_main', true)->update(['district_id' => $this->dhaka->id]);
        $this->own = DeliveryPartner::create(['name' => 'Own riders', 'type' => 'own_riders']);
        $this->courier = DeliveryPartner::create(['name' => 'Pathao', 'type' => 'courier', 'courier_key' => 'pathao']);
        $this->med = $this->medicine('Napa', ['selling_price' => '2.00', 'units_per_strip' => 10]);   // a strip = 20.00
        $this->batch($this->med, 1000);
    }

    private function district(string $name): Location
    {
        return Location::where('type', 'district')->where('name_key', BangladeshLocations::key($name))->firstOrFail();
    }

    private function admin()
    {
        return $this->asStaff($this->staff('Admin'));
    }

    private function zone(string $name, string $kind, ?DeliveryPartner $partner, array $locations, string $base = '60.00', string $extra = '10.00', array $attrs = [], ?string $from = null): DeliveryZone
    {
        $z = DeliveryZone::create(['name' => $name, 'kind' => $kind, 'delivery_partner_id' => $partner?->id] + $attrs);
        $z->locations()->sync(collect($locations)->pluck('id')->all());
        DeliveryRate::create(['delivery_zone_id' => $z->id, 'base_charge' => $base, 'extra_per_item' => $extra, 'effective_from' => $from ?? now(config('app.shop_timezone'))->toDateString()]);

        return $z;
    }

    private function zonesOn(): void
    {
        $this->setting('delivery_zones_enabled', '1');
    }

    private function quote(array $where, int $qty = 1)
    {
        return $this->as($this->token)->postJson('/api/store/checkout/quote', ['items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'strip', 'quantity' => $qty]], 'delivery_option' => 'delivery'] + $where);
    }

    private function place(array $where, array $extra = [], int $qty = 1)
    {
        $payload = $this->checkout($this->med, $extra, $qty);
        $payload['address'] = $this->address($where);

        return $this->as($this->token)->postJson('/api/store/orders', $payload);
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('f.csv', $content);
    }

    private function days(int $n): string
    {
        return now(config('app.shop_timezone'))->addDays($n)->toDateString();
    }

    // ---- locations ----

    public function test_the_bangladesh_list_has_8_divisions_and_64_districts_and_the_store_can_browse_it(): void
    {
        $this->assertSame(8, Location::where('type', 'division')->count());
        $this->assertSame(64, Location::where('type', 'district')->count());
        $this->assertSame(0, Location::where('type', 'area')->whereNotIn('id', [$this->dhanmondi->id, $this->gulshan->id])->count());   // areas are imported, never pre-filled

        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->assertCount(8, $this->getJson('/api/store/locations')->assertOk()->json());
        $division = Location::where('type', 'division')->where('name', 'Dhaka')->first();
        $this->assertCount(13, $this->getJson('/api/store/locations?parent_id='.$division->id)->json());
        $this->assertEqualsCanonicalizing(['Dhanmondi', 'Gulshan'], array_column($this->getJson('/api/store/locations?parent_id='.$this->dhaka->id)->json(), 'name'));
        $this->dhanmondi->update(['is_active' => false]);
        $this->assertSame(['Gulshan'], array_column($this->getJson('/api/store/locations?parent_id='.$this->dhaka->id)->json(), 'name'));
    }

    // ---- admin only ----

    public function test_every_delivery_setting_is_admin_only(): void
    {
        $zone = $this->zone('Z', 'inside', $this->own, [$this->dhanmondi]);
        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->asStaff($this->staff($role));
            $u->getJson('/api/delivery/status')->assertForbidden();
            $u->getJson('/api/delivery/partners')->assertForbidden();
            $u->postJson('/api/delivery/partners', ['name' => 'X', 'type' => 'own_riders'])->assertForbidden();
            $u->getJson('/api/delivery/zones')->assertForbidden();
            $u->putJson("/api/delivery/zones/{$zone->id}", [])->assertForbidden();
            $u->postJson("/api/delivery/zones/{$zone->id}/rates", ['base_charge' => 50])->assertForbidden();
            $u->get('/api/delivery/rates/export')->assertForbidden();
            $u->post('/api/delivery/rates/import', ['file' => $this->csv("zone,base_charge\nZ,50\n")], ['Accept' => 'application/json'])->assertForbidden();
            $u->post('/api/delivery/locations/import-areas', ['file' => $this->csv("district,area\nDhaka,X\n")], ['Accept' => 'application/json'])->assertForbidden();
            $u->putJson("/api/delivery/locations/{$this->dhanmondi->id}", ['is_active' => false])->assertForbidden();
            $u->putJson('/api/settings/business', ['shop_name' => 'S', 'vat_rate' => 0, 'delivery_zones_enabled' => true])->assertForbidden();
        }
        $this->assertSame('60.00', DeliveryRate::first()->base_charge);
        $this->assertSame(0, AuditLog::where('action', 'like', 'delivery.%')->count());
    }

    // ---- partners and zones ----

    public function test_partners_and_zones_are_validated_by_kind_and_audited(): void
    {
        $a = $this->admin();
        $a->postJson('/api/delivery/partners', ['name' => 'Bad', 'type' => 'courier', 'courier_key' => 'dhl'])->assertUnprocessable()->assertJsonValidationErrors('courier_key');
        $a->postJson('/api/delivery/partners', ['name' => 'RedX', 'type' => 'courier', 'courier_key' => 'redx'])->assertCreated();

        $body = fn (array $o) => $o + ['name' => 'Z', 'kind' => 'inside', 'is_serviceable' => true, 'delivery_partner_id' => $this->own->id, 'cod_allowed' => true, 'is_active' => true, 'location_ids' => [$this->dhanmondi->id]];

        // inside = the shop's district and its areas, own riders
        $a->postJson('/api/delivery/zones', $body(['location_ids' => [$this->chattogram->id]]))->assertUnprocessable()->assertJsonValidationErrors('location_ids');
        $a->postJson('/api/delivery/zones', $body(['delivery_partner_id' => $this->courier->id]))->assertUnprocessable()->assertJsonValidationErrors('delivery_partner_id');
        $a->postJson('/api/delivery/zones', $body(['location_ids' => [Location::where('type', 'division')->first()->id]]))->assertUnprocessable();
        // outside = anywhere else, courier
        $a->postJson('/api/delivery/zones', $body(['kind' => 'outside', 'delivery_partner_id' => $this->courier->id, 'location_ids' => [$this->dhaka->id]]))->assertUnprocessable()->assertJsonValidationErrors('location_ids');
        $a->postJson('/api/delivery/zones', $body(['kind' => 'outside', 'delivery_partner_id' => $this->own->id, 'location_ids' => [$this->chattogram->id]]))->assertUnprocessable()->assertJsonValidationErrors('delivery_partner_id');

        $res = $a->postJson('/api/delivery/zones', $body(['name' => 'Dhanmondi', 'free_delivery_threshold' => 1500, 'estimated_time' => 'Same day']))->assertCreated();
        $res->assertJsonPath('deliverable', false);   // no rate yet
        $id = $res->json('id');
        $a->postJson('/api/delivery/zones', $body(['name' => 'Again']))->assertUnprocessable();   // Dhanmondi already belongs to a zone

        $a->putJson("/api/delivery/zones/$id", $body(['name' => 'Dhanmondi', 'cod_allowed' => false, 'location_ids' => [$this->dhanmondi->id, $this->gulshan->id]]))->assertOk()->assertJsonPath('cod_allowed', false);
        $log = AuditLog::where('action', 'delivery.zone_updated')->firstOrFail();
        $this->assertSame(['old' => '1', 'new' => '0'], collect($log->meta['changes']['cod_allowed'])->map(fn ($v) => (string) (int) $v)->all());
        $this->assertSame('Dhanmondi', $log->meta['changes']['locations']['old']);
        $this->assertSame('Dhanmondi, Gulshan', $log->meta['changes']['locations']['new']);
        $this->assertSame(1, AuditLog::where('action', 'delivery.zone_created')->count());

        // the shop district decides what "inside" means
        Branch::query()->where('is_main', true)->update(['district_id' => null]);
        $a->postJson('/api/delivery/zones', $body(['name' => 'Another', 'location_ids' => [$this->gulshan->id]]))->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_the_shop_district_is_set_on_the_branch_and_audited(): void
    {
        $main = Branch::where('is_main', true)->first();
        $this->admin()->putJson("/api/branches/{$main->id}", ['name' => $main->name, 'code' => $main->code, 'is_active' => true, 'district_id' => $this->chattogram->id])
            ->assertOk()->assertJsonPath('district', 'Chattogram');
        $this->assertSame($this->chattogram->id, $main->fresh()->district_id);
        $this->admin()->putJson("/api/branches/{$main->id}", ['name' => $main->name, 'code' => $main->code, 'is_active' => true, 'district_id' => Location::where('type', 'division')->first()->id])->assertUnprocessable();
        $this->assertNotNull(AuditLog::where('action', 'branch.updated')->first()->meta['changes']['district_id']);
    }

    // ---- checkout: charge, time, free delivery, COD, no zone ----

    public function test_with_zones_off_the_flat_fee_is_unchanged_and_no_zone_is_needed(): void
    {
        $this->zone('Z', 'inside', $this->own, [$this->dhanmondi], '99.00');
        $this->quote([])->assertOk()->assertJsonPath('delivery_fee', '60.00')->assertJsonPath('delivery', null);
        $this->place([])->assertCreated()->assertJsonPath('order.delivery_fee', '60.00');
    }

    public function test_the_charge_is_base_plus_extra_per_extra_item_and_the_time_is_shown(): void
    {
        $this->zonesOn();
        $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00', ['estimated_time' => 'Same day']);

        $this->quote(['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id], 1)->assertOk()
            ->assertJsonPath('delivery_fee', '60.00')->assertJsonPath('total', '80.00')->assertJsonPath('delivery.estimated_time', 'Same day')
            ->assertJsonPath('delivery.zone_name', 'Dhanmondi')->assertJsonPath('delivery.cod_allowed', true)->assertJsonPath('delivery.kind', 'inside');
        $this->quote(['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id], 3)->assertOk()->assertJsonPath('delivery_fee', '80.00')->assertJsonPath('total', '140.00');   // 60 + 2 x 10
    }

    public function test_delivery_is_free_from_the_threshold(): void
    {
        $this->zonesOn();
        $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00', ['free_delivery_threshold' => '100.00']);
        $where = ['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id];

        $this->quote($where, 4)->assertOk()->assertJsonPath('delivery_fee', '90.00')->assertJsonPath('delivery.free', false);   // goods 80.00 < 100.00: 60 + 3 x 10
        $this->quote($where, 5)->assertOk()->assertJsonPath('delivery_fee', '0.00')->assertJsonPath('delivery.free', true)->assertJsonPath('total', '100.00');
    }

    public function test_an_area_zone_beats_the_district_zone_and_outside_uses_the_courier_rate(): void
    {
        $this->zonesOn();
        $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00');
        $this->zone('Chattogram', 'outside', $this->courier, [$this->chattogram], '130.00', '20.00', ['estimated_time' => '2-3 days']);

        $this->quote(['district_id' => $this->chattogram->id], 1)->assertOk()->assertJsonPath('delivery_fee', '130.00')->assertJsonPath('delivery.partner_type', 'courier')->assertJsonPath('delivery.kind', 'outside');
        $this->quote(['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id])->assertOk()->assertJsonPath('delivery_fee', '60.00');
        // an area that does not belong to the district is ignored: the district decides (and Dhaka has no district zone)
        $this->quote(['district_id' => $this->chattogram->id, 'area_id' => $this->dhanmondi->id])->assertOk()->assertJsonPath('delivery_fee', '130.00');
    }

    public function test_an_area_without_a_usable_zone_is_refused_and_pickup_still_works(): void
    {
        $this->zonesOn();
        $inactive = $this->zone('Off', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00', ['is_active' => false]);
        $this->zone('Not served', 'outside', $this->courier, [$this->chattogram], '130.00', '20.00', ['is_serviceable' => false]);
        $noPartner = $this->zone('No partner', 'inside', null, [$this->gulshan]);
        $sylhet = $this->district('Sylhet');
        $this->zone('No rate', 'outside', $this->courier, [$sylhet], '10.00', '0.00', [], $this->days(5));   // starts in the future
        $deadPartner = DeliveryPartner::create(['name' => 'Gone', 'type' => 'courier', 'courier_key' => 'steadfast', 'is_active' => false]);
        $khulna = $this->district('Khulna');
        $this->zone('Dead partner', 'outside', $deadPartner, [$khulna]);

        $cases = [
            'no district' => [],
            'a district with no zone' => ['district_id' => $this->district('Rangpur')->id],
            'inactive zone' => ['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id],
            'not serviceable' => ['district_id' => $this->chattogram->id],
            'no partner' => ['district_id' => $this->dhaka->id, 'area_id' => $this->gulshan->id],
            'rate not started' => ['district_id' => $sylhet->id],
            'partner switched off' => ['district_id' => $khulna->id],
        ];
        foreach ($cases as $label => $where) {
            $this->quote($where)->assertUnprocessable($label)->assertJsonValidationErrors('delivery_area');
            $this->place($where + ['area' => 'x'])->assertUnprocessable()->assertJsonPath('errors.delivery_area.0', fn ($m) => str_contains($m, "can't deliver to this area yet") && str_contains($m, 'pickup'));
        }
        $this->assertSame(0, Order::count());                                                // an order never proceeds without a valid zone

        $pickup = $this->checkout($this->med, ['delivery_option' => 'pickup']);
        $this->as($this->token)->postJson('/api/store/orders', $pickup)->assertCreated()->assertJsonPath('order.delivery_fee', '0.00')->assertJsonPath('order.delivery_option', 'pickup');
        unset($inactive, $noPartner);
    }

    public function test_cash_on_delivery_can_be_switched_off_per_zone(): void
    {
        $this->zonesOn();
        $this->zone('Remote', 'outside', $this->courier, [$this->chattogram], '180.00', '0.00', ['cod_allowed' => false]);
        $where = ['district_id' => $this->chattogram->id];

        $this->quote($where)->assertOk()->assertJsonPath('delivery.cod_allowed', false);
        $this->place($where)->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->assertSame(0, Order::count());
        $this->place($where, ['payment_method' => 'bkash'])->assertCreated();
    }

    public function test_the_order_keeps_the_charge_zone_and_places_and_later_rate_changes_do_not_touch_it(): void
    {
        $this->zonesOn();
        $zone = $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00', ['estimated_time' => 'Same day']);

        $order = $this->place(['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id, 'area' => 'typed', 'city' => 'typed'])->assertCreated()->json('order');
        $this->assertSame('60.00', $order['delivery_fee']);
        $this->assertSame('80.00', $order['total']);                                          // goods 20.00 + its own delivery line 60.00
        $this->assertSame('Dhanmondi', $order['delivery_zone']['name']);
        $this->assertSame('Same day', $order['delivery_zone']['estimated_time']);
        $this->assertSame('Dhanmondi', $order['address']['area']);                            // names come from the places, not the typed text
        $this->assertSame('Dhaka', $order['address']['district']);
        $this->assertSame('Dhaka', $order['address']['division']);
        $row = Order::first();
        $this->assertSame($zone->id, $row->delivery_zone_id);
        $this->assertSame($this->own->id, $row->delivery_partner_id);

        // the Admin raises the rate (from today) and the zone is renamed, then removed from use: the order keeps its copy
        $this->admin()->postJson("/api/delivery/zones/{$zone->id}/rates", ['base_charge' => 95])->assertCreated();
        $zone->update(['name' => 'Renamed']);
        $this->assertSame('60.00', Order::first()->delivery_fee);
        $this->assertSame('80.00', Order::first()->total);
        $this->assertSame('Dhanmondi', Order::first()->delivery_zone_name);
        $this->admin()->deleteJson("/api/delivery/zones/{$zone->id}")->assertStatus(409);   // orders exist: switch it off instead
        $this->quote(['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id])->assertJsonPath('delivery_fee', '95.00');   // new orders get the new rate
    }

    public function test_a_saved_address_with_places_can_be_used_at_checkout(): void
    {
        $this->zonesOn();
        $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi]);
        $saved = $this->as($this->token)->postJson('/api/store/addresses', $this->address() + ['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id])->assertCreated()->json('id');

        $this->as($this->token)->postJson('/api/store/orders', ['items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'strip', 'quantity' => 1]], 'delivery_option' => 'delivery', 'payment_method' => 'cod', 'address_id' => $saved])
            ->assertCreated()->assertJsonPath('order.delivery_fee', '60.00');
    }

    // ---- rates with effective dates ----

    public function test_a_rate_cannot_start_in_the_past_a_new_day_keeps_history_and_the_audit_has_old_and_new(): void
    {
        $zone = $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00');
        $a = $this->admin();
        $a->postJson("/api/delivery/zones/{$zone->id}/rates", ['base_charge' => 70, 'effective_from' => now()->subDays(2)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('effective_from');

        $a->postJson("/api/delivery/zones/{$zone->id}/rates", ['base_charge' => 75, 'extra_per_item' => 12, 'effective_from' => $this->days(7)])->assertCreated();
        $this->assertSame(2, DeliveryRate::where('delivery_zone_id', $zone->id)->count());   // the old row stays
        $log = AuditLog::where('action', 'delivery.rate_changed')->firstOrFail();
        $this->assertSame(['old' => '60.00', 'new' => '75.00'], $log->meta['changes']['base_charge']);
        $this->assertSame(['old' => '10.00', 'new' => '12.00'], $log->meta['changes']['extra_per_item']);

        $charges = app(DeliveryCharges::class);
        $this->assertSame('60.00', $charges->rateOn($zone)->base_charge);                  // today: the old rate
        $this->assertSame('75.00', $charges->rateOn($zone, $this->days(7))->base_charge);  // from the start day: the new one
        $this->assertSame('75.00', $charges->rateOn($zone, $this->days(30))->base_charge);

        $a->postJson("/api/delivery/zones/{$zone->id}/rates", ['base_charge' => 75, 'extra_per_item' => 12, 'effective_from' => $this->days(7)])->assertOk()->assertJsonPath('changed', false);   // nothing changed
        $a->postJson("/api/delivery/zones/{$zone->id}/rates", ['base_charge' => 80, 'extra_per_item' => 12, 'effective_from' => $this->days(7)])->assertCreated();       // same day: replaced
        $this->assertSame(2, DeliveryRate::where('delivery_zone_id', $zone->id)->count());
        $this->assertSame(['75.00', '60.00'], array_column($a->getJson("/api/delivery/zones/{$zone->id}/rates")->json(), 'base_charge') === ['80.00', '60.00'] ? ['75.00', '60.00'] : []);
    }

    public function test_the_rate_csv_is_previewed_applied_in_one_transaction_and_a_bad_file_changes_nothing(): void
    {
        $z1 = $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00');
        $z2 = $this->zone('Gulshan', 'inside', $this->own, [$this->gulshan], '80.00', '10.00');
        $a = $this->admin();
        $future = $this->days(10);

        // a file with bad rows: preview lists them, apply refuses and nothing changes
        $bad = "zone,base_charge,extra_per_item,effective_from\nDhanmondi,70,12,$future\nNowhere,50,0,$future\nGulshan,abc,0,$future\nGulshan,90,0,2020-01-01\nDhanmondi,71,0,$future\n";
        $p = $a->post('/api/delivery/rates/import', ['file' => $this->csv($bad), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $p->assertJsonPath('error_count', 4)->assertJsonPath('will_add', 1)->assertJsonPath('applied', false);
        $this->assertSame([3, 4, 5, 6], array_column($p->json('errors'), 'line'));
        $a->post('/api/delivery/rates/import', ['file' => $this->csv($bad)], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(2, DeliveryRate::count());
        $this->assertSame(0, AuditLog::where('action', 'like', 'delivery.rate%')->count());

        // a good file
        $good = "zone,base_charge,extra_per_item,effective_from\nDhanmondi,70,12,$future\nGulshan,80,10,\n";
        $p = $a->post('/api/delivery/rates/import', ['file' => $this->csv($good), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $p->assertJsonPath('error_count', 0)->assertJsonPath('will_add', 1)->assertJsonPath('unchanged', 1);   // Gulshan: same as today's rate
        $this->assertSame(2, DeliveryRate::count());                                                         // a preview writes nothing

        $a->post('/api/delivery/rates/import', ['file' => $this->csv($good)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('applied', true);
        $this->assertSame(3, DeliveryRate::count());
        $this->assertSame('70.00', DeliveryRate::where('delivery_zone_id', $z1->id)->where('effective_from', $future)->value('base_charge'));
        $this->assertSame('60.00', DeliveryRate::where('delivery_zone_id', $z1->id)->where('effective_from', '!=', $future)->value('base_charge'));   // the old rate is kept
        $this->assertSame(1, AuditLog::where('action', 'delivery.rate_changed')->count());
        $this->assertSame(1, AuditLog::where('action', 'delivery.rates_imported')->count());
        $this->assertSame('80.00', DeliveryRate::where('delivery_zone_id', $z2->id)->value('base_charge'));

        $a->post('/api/delivery/rates/import', ['file' => $this->csv('nothing
'), 'preview' => 1], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('error_count', 1);   // no header
    }

    public function test_the_rate_table_exports_as_a_csv_that_can_be_uploaded_again(): void
    {
        $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi], '60.00', '10.00');
        $this->zone('Chattogram', 'outside', $this->courier, [$this->chattogram], '130.00', '20.00');
        $res = $this->admin()->get('/api/delivery/rates/export')->assertOk();
        $csv = $res->streamedContent();

        $this->assertStringContainsString('zone,kind,base_charge,extra_per_item,effective_from', $csv);
        $this->assertStringContainsString('Dhanmondi,inside,60.00,10.00,'.$this->days(0), $csv);
        $this->assertStringContainsString('Chattogram,outside,130.00,20.00,', $csv);
        $this->admin()->post('/api/delivery/rates/import', ['file' => $this->csv($csv), 'preview' => 1], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('error_count', 0)->assertJsonPath('unchanged', 2);
    }

    // ---- areas ----

    public function test_areas_are_imported_with_a_preview_under_existing_districts_only(): void
    {
        $csv = "division,district,area,area_bn\nDhaka,Dhaka,Uttara,উত্তরা\nDhaka,Dhaka,Mirpur,\nDhaka,Dhaka,mirpur ,\nDhaka,Dhaka,Dhanmondi,\n,Atlantis,Nowhere,\n,Chattogram,Pahartali,\n";
        $a = $this->admin();
        $p = $a->post('/api/delivery/locations/import-areas', ['file' => $this->csv($csv), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $p->assertJsonPath('new', 3)->assertJsonPath('duplicates_in_file', 1)->assertJsonPath('already_present', 1)->assertJsonPath('error_count', 1);
        $this->assertSame(2, Location::where('type', 'area')->count());                       // a preview writes nothing

        $a->post('/api/delivery/locations/import-areas', ['file' => $this->csv($csv)], ['Accept' => 'application/json'])->assertUnprocessable();   // a bad row: nothing imported
        $this->assertSame(2, Location::where('type', 'area')->count());

        $ok = "district,area\nDhaka,Uttara\nChattogram,Pahartali\n";
        $a->post('/api/delivery/locations/import-areas', ['file' => $this->csv($ok)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('applied', true)->assertJsonPath('new', 2);
        $this->assertSame(4, Location::where('type', 'area')->count());
        $this->assertSame(1, AuditLog::where('action', 'delivery.areas_imported')->count());

        $a->putJson('/api/delivery/locations/'.Location::where('name', 'Uttara')->value('id'), ['name' => 'Uttara Sector', 'is_active' => false])->assertOk();
        $this->assertNotNull(AuditLog::where('action', 'delivery.location_updated')->first());
    }

    // ---- shipping and the demo command ----

    public function test_shipping_without_a_chosen_courier_uses_the_zone_partner_and_own_riders_are_manual(): void
    {
        $this->zonesOn();
        $this->zone('Dhanmondi', 'inside', $this->own, [$this->dhanmondi]);
        $order = $this->place(['district_id' => $this->dhaka->id, 'area_id' => $this->dhanmondi->id])->assertCreated()->json('order');
        $staff = $this->staff('Pharmacist');
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/confirm")->assertOk();
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/pack")->assertOk();
        $this->asStaff($staff)->postJson("/api/online-orders/{$order['id']}/ship")->assertOk();

        $this->assertSame('manual', Delivery::where('order_id', $order['id'])->value('courier'));
        $this->assertEquals(60, Delivery::where('order_id', $order['id'])->value('fee'));
    }

    public function test_the_demo_command_makes_sample_zones_once_and_does_not_switch_zones_on(): void
    {
        Branch::query()->where('is_main', true)->update(['district_id' => null]);
        $this->artisan('delivery:demo')->assertSuccessful();
        $zones = DeliveryZone::count();
        $this->assertSame(5, $zones);
        $this->assertSame($this->dhaka->id, Branch::where('is_main', true)->value('district_id'));
        $this->assertSame(4, DeliveryPartner::count());                                        // the 2 made in setUp ("Own riders" is reused) + the Pathao and Steadfast sandbox partners
        $this->assertSame('0', app(BusinessSettings::class)->all()['delivery_zones_enabled']);

        $this->artisan('delivery:demo')->assertSuccessful();
        $this->assertSame($zones, DeliveryZone::count());                                      // safe to run again
        $this->assertSame(5, DeliveryRate::count());
    }

    public function test_switching_zones_on_is_an_audited_admin_only_setting(): void
    {
        $this->admin()->putJson('/api/settings/business', ['shop_name' => 'S', 'vat_rate' => 0, 'delivery_zones_enabled' => true])->assertOk()->assertJsonPath('delivery_zones_enabled', '1');
        $log = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame(['old' => '0', 'new' => '1'], $log->meta['changes']['delivery_zones_enabled']);
        $this->admin()->getJson('/api/delivery/status')->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('shop_district.name', 'Dhaka');
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/store/settings')->assertJsonPath('delivery_zones_enabled', true);
    }
}
