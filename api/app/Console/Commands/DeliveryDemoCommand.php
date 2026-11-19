<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\DeliveryPartner;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Support\BangladeshLocations;
use App\Support\BranchContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Sample delivery zones, partners and rates so the checkout can be tried. Safe to run again. It does NOT switch zones on. */
class DeliveryDemoCommand extends Command
{
    protected $signature = 'delivery:demo';

    protected $description = 'Create SAMPLE delivery partners, zones and rates (not real prices) for testing';

    public function handle(): int
    {
        $districts = Location::query()->where('type', Location::DISTRICT)->get()->keyBy('name_key');
        $dhaka = $districts[BangladeshLocations::key('Dhaka')] ?? null;
        if (! $dhaka) {
            $this->components->error('The district list is empty. Run php artisan migrate first.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($districts, $dhaka) {
            $branch = Branch::query()->find(app(BranchContext::class)->onlineId());
            if ($branch && ! $branch->district_id) {
                $branch->update(['district_id' => $dhaka->id]);
                $this->components->info('The shop district was empty: set to Dhaka (change it in Settings > Branches).');
            }

            $areas = [];
            foreach (['Dhanmondi', 'Mohammadpur', 'Gulshan', 'Uttara', 'Mirpur'] as $name) {
                $areas[$name] = Location::query()->firstOrCreate(
                    ['type' => Location::AREA, 'parent_id' => $dhaka->id, 'name_key' => BangladeshLocations::key($name)], ['name' => $name],
                );
            }

            $own = DeliveryPartner::query()->firstOrCreate(['name' => 'Own riders'], ['type' => DeliveryPartner::OWN]);
            $pathao = DeliveryPartner::query()->firstOrCreate(['name' => 'Pathao (sandbox)'], ['type' => DeliveryPartner::COURIER, 'courier_key' => 'pathao']);
            $steadfast = DeliveryPartner::query()->firstOrCreate(['name' => 'Steadfast (sandbox)'], ['type' => DeliveryPartner::COURIER, 'courier_key' => 'steadfast']);

            $today = now(config('app.shop_timezone'))->toDateString();
            $zone = function (string $name, string $kind, ?DeliveryPartner $partner, array $locations, array $extra, string $base, string $perItem) use ($today) {
                $z = DeliveryZone::query()->firstOrCreate(['name' => $name], ['kind' => $kind, 'delivery_partner_id' => $partner?->id] + $extra);
                $z->locations()->syncWithoutDetaching(array_map(fn ($l) => $l->id, $locations));
                DeliveryRate::query()->firstOrCreate(['delivery_zone_id' => $z->id, 'effective_from' => $today], ['base_charge' => $base, 'extra_per_item' => $perItem]);
            };

            $zone('SAMPLE Dhaka: Dhanmondi and Mohammadpur', 'inside', $own, [$areas['Dhanmondi'], $areas['Mohammadpur']],
                ['estimated_time' => 'Same day', 'free_delivery_threshold' => '1500.00'], '60.00', '10.00');
            $zone('SAMPLE Dhaka: Gulshan, Uttara and Mirpur', 'inside', $own, [$areas['Gulshan'], $areas['Uttara'], $areas['Mirpur']],
                ['estimated_time' => 'Same day'], '80.00', '10.00');
            $zone('SAMPLE Outside Dhaka: big cities', 'outside', $pathao,
                array_filter([$districts['chattogram'] ?? null, $districts['sylhet'] ?? null, $districts['rajshahi'] ?? null, $districts['khulna'] ?? null]),
                ['estimated_time' => '2-3 days'], '130.00', '20.00');
            $zone('SAMPLE Outside Dhaka: remote districts (no cash on delivery)', 'outside', $steadfast,
                array_filter([$districts['bandarban'] ?? null, $districts['rangamati'] ?? null, $districts['khagrachhari'] ?? null]),
                ['estimated_time' => '4-5 days', 'cod_allowed' => false], '180.00', '25.00');
            $zone("SAMPLE Not served yet: Cox's Bazar", 'outside', $steadfast, array_filter([$districts['cox s bazar'] ?? null]),
                ['is_serviceable' => false], '150.00', '20.00');
        });

        $this->components->info('Sample delivery data is ready. These are NOT real prices.');
        $this->line('Zones stay switched off until an Admin turns on "Use delivery zones" (Settings > Business or Settings > Delivery).');

        return self::SUCCESS;
    }
}
