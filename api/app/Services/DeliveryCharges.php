<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Support\BranchContext;
use App\Support\Money;

/**
 * Delivery zones and charges for online orders (only when the Admin setting `delivery_zones_enabled` is on; otherwise the old
 * flat `delivery_fee` applies unchanged).
 *
 * The zone of an address is the one linked to its AREA if there is one, otherwise the one linked to its DISTRICT. A location
 * belongs to at most one zone. Delivery is possible only when the zone is active and serviceable, has an active partner and has a
 * rate that has already started. Otherwise the customer is told "We can't deliver to this area yet" and can choose store pickup.
 */
class DeliveryCharges
{
    public const NO_AREA_MESSAGE = "We can't deliver to this area yet. You can choose store pickup instead.";

    public function __construct(private BusinessSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->all()['delivery_zones_enabled'] === '1';
    }

    /** The shop's own district (from the branch that serves the online store): "inside city". */
    public function shopDistrictId(): ?int
    {
        $branch = Branch::query()->find(app(BranchContext::class)->onlineId());

        return $branch?->district_id;
    }

    public function zoneFor(?Location $district, ?Location $area): ?DeliveryZone
    {
        foreach (array_filter([$area, $district]) as $location) {
            $zone = DeliveryZone::query()->with('partner')
                ->whereIn('id', fn ($q) => $q->select('delivery_zone_id')->from('delivery_zone_locations')->where('location_id', $location->id))->first();
            if ($zone) {
                return $zone;   // the most specific zone decides, even if it is switched off
            }
        }

        return null;
    }

    /** The rate that applies on a shop calendar day: the latest one that has started. */
    public function rateOn(DeliveryZone $zone, ?string $day = null): ?DeliveryRate
    {
        $day ??= now(config('app.shop_timezone'))->toDateString();

        return $zone->rates()->where('effective_from', '<=', $day)->reorder()->orderByDesc('effective_from')->first();
    }

    /** Check that an area belongs to a district and both exist and are active. */
    public function locations(?int $districtId, ?int $areaId): array
    {
        $district = $districtId ? Location::query()->where('type', Location::DISTRICT)->where('is_active', true)->find($districtId) : null;
        $area = null;
        if ($areaId) {
            $area = Location::query()->where('type', Location::AREA)->where('is_active', true)->find($areaId);
            if ($area && $district && $area->parent_id !== $district->id) {
                $area = null;   // not an area of that district
            }
        }

        return [$district, $area];
    }

    /**
     * @param  int  $items  how many items (packs) are in the cart
     * @param  int  $goodsPaisa  goods total including VAT, for the free-delivery threshold
     * @return array{deliverable:bool,reason:?string,message:?string,charge:int,free:bool,zone_id:?int,zone_name:?string,kind:?string,partner_id:?int,partner_name:?string,partner_type:?string,courier_key:?string,estimated_time:?string,cod_allowed:bool,free_delivery_threshold:?string,base_charge:?string,extra_per_item:?string}
     */
    public function quote(?int $districtId, ?int $areaId, int $items, int $goodsPaisa, ?string $day = null): array
    {
        $none = fn (string $reason) => [
            'deliverable' => false, 'reason' => $reason, 'message' => self::NO_AREA_MESSAGE, 'charge' => 0, 'free' => false, 'zone_id' => null, 'zone_name' => null,
            'kind' => null, 'partner_id' => null, 'partner_name' => null, 'partner_type' => null, 'courier_key' => null, 'estimated_time' => null, 'cod_allowed' => false,
            'free_delivery_threshold' => null, 'base_charge' => null, 'extra_per_item' => null,
        ];

        [$district, $area] = $this->locations($districtId, $areaId);
        if (! $district) {
            return $none('no_location');
        }
        $zone = $this->zoneFor($district, $area);
        if (! $zone) {
            return $none('no_zone');
        }
        if (! $zone->is_active) {
            return $none('zone_inactive');
        }
        if (! $zone->is_serviceable) {
            return $none('not_serviceable');
        }
        $partner = $zone->partner;
        if (! $partner || ! $partner->is_active) {
            return $none('no_partner');
        }
        $rate = $this->rateOn($zone, $day);
        if (! $rate) {
            return $none('no_rate');
        }

        $base = Money::toPaisa($rate->base_charge);
        $extra = Money::toPaisa($rate->extra_per_item);
        $charge = $base + $extra * max(0, $items - 1);
        $threshold = $zone->free_delivery_threshold !== null ? Money::toPaisa($zone->free_delivery_threshold) : null;
        $free = $threshold !== null && $goodsPaisa >= $threshold;

        return [
            'deliverable' => true, 'reason' => null, 'message' => null,
            'charge' => $free ? 0 : $charge, 'free' => $free,
            'zone_id' => $zone->id, 'zone_name' => $zone->name, 'kind' => $zone->kind,
            'partner_id' => $partner->id, 'partner_name' => $partner->name, 'partner_type' => $partner->type, 'courier_key' => $partner->courierKey(),
            'estimated_time' => $zone->estimated_time, 'cod_allowed' => $zone->cod_allowed,
            'free_delivery_threshold' => $threshold !== null ? Money::fromPaisa($threshold) : null,
            'base_charge' => Money::fromPaisa($base), 'extra_per_item' => Money::fromPaisa($extra),
        ];
    }
}
