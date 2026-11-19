<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\DeliveryPartner;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class PreflightCommandTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['privacy.hash_key' => 'test-only-privacy-key-0123456789-abcdefghijklmnop']);
    }

    private function levels(): array
    {
        return collect(app(PreflightCommand::class)->checks())->mapWithKeys(fn ($r) => [$r['check'] => $r['level']])->all();
    }

    public function test_with_zones_off_there_is_no_delivery_problem(): void
    {
        $this->assertSame('PASS', $this->levels()['delivery']);
        $this->artisan('pharmaflow:preflight')->expectsOutputToContain('delivery');
    }

    public function test_zones_on_without_zones_or_rates_is_a_blocking_problem(): void
    {
        $this->setting('delivery_zones_enabled', '1');
        $this->assertSame('FAIL', $this->levels()['delivery']);
        $this->artisan('pharmaflow:preflight')->assertFailed()->expectsOutputToContain('Delivery zones are enabled but there are no active zones');

        // an active zone with a partner but no rate that has started is still not deliverable
        $partner = DeliveryPartner::create(['name' => 'Own', 'type' => 'own_riders']);
        $zone = DeliveryZone::create(['name' => 'Z', 'kind' => 'inside', 'delivery_partner_id' => $partner->id]);
        $zone->locations()->sync([Location::where('type', 'district')->first()->id]);
        DeliveryRate::create(['delivery_zone_id' => $zone->id, 'base_charge' => '60', 'extra_per_item' => '0', 'effective_from' => now()->addDays(5)->toDateString()]);
        $this->assertSame('FAIL', $this->levels()['delivery']);
        $this->artisan('pharmaflow:preflight')->assertFailed()->expectsOutputToContain('no active zone has an active partner and a rate that has started');

        // zones on with no active partner is also blocking
        DeliveryRate::query()->update(['effective_from' => now()->toDateString()]);
        $partner->update(['is_active' => false]);
        $this->assertSame('FAIL', $this->levels()['delivery']);

        $partner->update(['is_active' => true]);
        $this->assertSame('PASS', $this->levels()['delivery']);
        $this->artisan('pharmaflow:preflight')->expectsOutputToContain('delivery');
    }

    public function test_the_unofficial_controlled_list_is_a_failure(): void
    {
        $this->assertSame('FAIL', $this->levels()['controlled list']);
        $this->artisan('pharmaflow:preflight')->assertFailed()->expectsOutputToContain('Controlled list not loaded from an official source');
    }

    public function test_it_changes_nothing(): void
    {
        $before = [\DB::table('settings')->count(), \DB::table('audit_logs')->count()];
        $this->artisan('pharmaflow:preflight')->expectsOutputToContain('delivery');
        $this->assertSame($before, [\DB::table('settings')->count(), \DB::table('audit_logs')->count()]);
    }
}
