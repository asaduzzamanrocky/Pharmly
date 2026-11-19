<?php

namespace App\Services;

use App\Models\DeliveryPartner;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\User;
use App\Services\Couriers\CourierManager;
use App\Support\BangladeshLocations;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admin-side rules for delivery partners, zones, rates and locations. Every change is audited with old and new values. */
class DeliveryAdmin
{
    public function __construct(private AuditLogger $audit, private DeliveryCharges $charges) {}

    private function mustAudit(string $action, ?User $by, string $text, array $meta): void
    {
        if (! $this->audit->record($action, $by, null, $text, $meta)) {
            throw new \RuntimeException('The audit entry could not be written, so nothing was changed.');
        }
    }

    public function today(): string
    {
        return now(config('app.shop_timezone'))->toDateString();
    }

    // ---- zones ------------------------------------------------------------------------------------------------------------------

    /**
     * Check the zone's partner and locations against its kind (inside = the shop's own district with own riders, outside = courier),
     * and that no location is already in another zone.
     *
     * @param  array<int,int>  $locationIds
     */
    public function validateZone(string $kind, ?int $partnerId, array $locationIds, ?int $ignoreZoneId = null): void
    {
        $errors = [];
        $partner = $partnerId ? DeliveryPartner::query()->find($partnerId) : null;
        $locations = Location::query()->whereIn('id', $locationIds)->get();

        if ($locations->count() !== count(array_unique($locationIds)) || $locations->contains(fn ($l) => $l->type === Location::DIVISION)) {
            $errors['location_ids'] = 'Choose districts or areas (a division is too wide).';
        }

        $shop = $this->charges->shopDistrictId();
        $inShop = fn (Location $l) => $l->id === $shop || ($l->type === Location::AREA && $l->parent_id === $shop);
        if ($kind === DeliveryZone::INSIDE) {
            if (! $shop) {
                $errors['kind'] = "Set the shop's own district first (Settings > Branches), then create the inside-city zones.";
            } elseif ($locations->contains(fn ($l) => ! $inShop($l))) {
                $errors['location_ids'] = "An inside-city zone can only cover the shop's own district and its areas.";
            }
            if ($partner && $partner->type !== DeliveryPartner::OWN) {
                $errors['delivery_partner_id'] = 'An inside-city zone is delivered by your own riders.';
            }
        } else {
            if ($shop && $locations->contains(fn ($l) => $inShop($l))) {
                $errors['location_ids'] = "The shop's own district is inside city: use an inside-city zone for it.";
            }
            if ($partner && $partner->type !== DeliveryPartner::COURIER) {
                $errors['delivery_partner_id'] = 'An outside-city zone is delivered by a courier partner.';
            }
        }

        $taken = DB::table('delivery_zone_locations')->whereIn('location_id', $locationIds)
            ->when($ignoreZoneId, fn ($q) => $q->where('delivery_zone_id', '!=', $ignoreZoneId))->pluck('location_id');
        if ($taken->isNotEmpty()) {
            $names = Location::query()->whereIn('id', $taken)->pluck('name')->implode(', ');
            $errors['location_ids'] = "Already in another zone: $names. A place can belong to only one zone.";
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function validatePartner(string $type, ?string $courierKey): void
    {
        if ($type === DeliveryPartner::COURIER && ! in_array($courierKey, app(CourierManager::class)->keys(), true)) {
            throw ValidationException::withMessages(['courier_key' => 'Choose one of the couriers the system supports: '.implode(', ', app(CourierManager::class)->keys()).'.']);
        }
    }

    public function auditChange(string $action, ?User $by, string $text, array $old, array $new, array $extra = []): void
    {
        $this->mustAudit($action, $by, $text, ['changes' => AuditLogger::changes($old, $new)] + $extra);
    }

    /** One zone with its places, partner and current rate (for the admin screens). */
    public function presentZone(DeliveryZone $z): array
    {
        $z->loadMissing(['partner:id,name,type,courier_key,is_active', 'locations:id,name,type,parent_id']);
        $rate = $this->charges->rateOn($z);
        $upcoming = $z->rates()->where('effective_from', '>', $this->today())->reorder()->orderBy('effective_from')->first();

        return [
            'id' => $z->id, 'name' => $z->name, 'kind' => $z->kind, 'is_serviceable' => $z->is_serviceable, 'cod_allowed' => $z->cod_allowed, 'is_active' => $z->is_active,
            'free_delivery_threshold' => $z->free_delivery_threshold, 'estimated_time' => $z->estimated_time,
            'partner' => $z->partner ? ['id' => $z->partner->id, 'name' => $z->partner->name, 'type' => $z->partner->type, 'is_active' => $z->partner->is_active] : null,
            'locations' => $z->locations->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'type' => $l->type])->values(),
            'current_rate' => $rate ? $this->presentRate($rate) : null,
            'upcoming_rate' => $upcoming ? $this->presentRate($upcoming) : null,
            'deliverable' => $z->is_active && $z->is_serviceable && $z->partner?->is_active && $rate !== null,
        ];
    }

    public function presentRate(DeliveryRate $r): array
    {
        return ['id' => $r->id, 'base_charge' => $r->base_charge, 'extra_per_item' => $r->extra_per_item, 'effective_from' => $r->effective_from->toDateString()];
    }

    // ---- rates ------------------------------------------------------------------------------------------------------------------

    /**
     * Set a rate that starts on `$effectiveFrom` (today or later: the past is never rewritten). A rate with the same start day is replaced,
     * a new day adds a row and keeps the old ones. The audit entry has the old rate (the one in force before) and the new one.
     *
     * @return array{rate:DeliveryRate,changed:bool}
     */
    public function setRate(DeliveryZone $zone, string $base, string $extra, string $effectiveFrom, ?User $by): array
    {
        if ($effectiveFrom < $this->today()) {
            throw ValidationException::withMessages(['effective_from' => __('A rate cannot start in the past: old orders keep the charge they were given. Choose today or a later day.')]);
        }

        $same = DeliveryRate::query()->where('delivery_zone_id', $zone->id)->where('effective_from', $effectiveFrom)->first();
        $before = $same ?? $this->charges->rateOn($zone, $effectiveFrom);
        $old = $before ? ['base_charge' => $before->base_charge, 'extra_per_item' => $before->extra_per_item] : ['base_charge' => null, 'extra_per_item' => null];
        $new = ['base_charge' => $base, 'extra_per_item' => $extra];

        if ($same && Money::toPaisa($same->base_charge) === Money::toPaisa($base) && Money::toPaisa($same->extra_per_item) === Money::toPaisa($extra)) {
            return ['rate' => $same, 'changed' => false];
        }
        if (! $same && $before && Money::toPaisa($before->base_charge) === Money::toPaisa($base) && Money::toPaisa($before->extra_per_item) === Money::toPaisa($extra)) {
            return ['rate' => $before, 'changed' => false];   // nothing would change
        }

        $rate = $same ?? new DeliveryRate(['delivery_zone_id' => $zone->id, 'effective_from' => $effectiveFrom]);
        $rate->fill($new + ['created_by' => $by?->id])->save();
        $this->auditChange('delivery.rate_changed', $by, "Delivery rate of {$zone->name} changed (from $effectiveFrom)", $old, $new, ['zone' => $zone->name, 'zone_id' => $zone->id, 'effective_from' => $effectiveFrom]);

        return ['rate' => $rate, 'changed' => true];
    }

    /**
     * Read a rate CSV: zone, base_charge, extra_per_item (optional), effective_from (optional, default today).
     *
     * @return array{rows:list<array<string,mixed>>,errors:list<array{line:int,reason:string}>}
     */
    public function parseRates(string $path): array
    {
        $fh = fopen($path, 'r');
        $head = null;
        $rows = [];
        $errors = [];
        $seen = [];
        $zones = DeliveryZone::query()->get(['id', 'name'])->keyBy(fn ($z) => BangladeshLocations::key($z->name));
        $line = 0;

        while (($cols = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line === 1) {
                $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''));
            }
            if (count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if ($head === null) {
                $head = array_map(fn ($c) => BangladeshLocations::key($c), $cols);
                foreach (['zone', 'base charge'] as $need) {
                    if (! in_array($need, $head, true)) {
                        $errors[] = ['line' => $line, 'reason' => "The first row must be a header with the columns zone, base_charge (and optionally extra_per_item, effective_from). Missing: $need."];
                        fclose($fh);

                        return ['rows' => [], 'errors' => $errors];
                    }
                }

                continue;
            }
            if ($line > 2001) {
                $errors[] = ['line' => $line, 'reason' => 'More than 2,000 rows: the rest was not read.'];
                break;
            }
            $get = fn (string $col) => trim((string) ($cols[array_search($col, $head, true)] ?? ''));
            $zoneName = $get('zone');
            $zone = $zones[BangladeshLocations::key($zoneName)] ?? null;
            $base = $get('base charge');
            $extra = in_array('extra per item', $head, true) ? $get('extra per item') : '';
            $from = in_array('effective from', $head, true) ? $get('effective from') : '';
            $from = $from === '' ? $this->today() : $from;

            $bad = null;
            if (! $zone) {
                $bad = "Unknown zone \"$zoneName\". Create the zone first.";
            } elseif (! preg_match('/^\d{1,8}(\.\d{1,2})?$/', $base) || (float) $base > 100000) {
                $bad = "base_charge \"$base\" is not a valid amount (0 to 100000, at most 2 decimals).";
            } elseif ($extra !== '' && (! preg_match('/^\d{1,8}(\.\d{1,2})?$/', $extra) || (float) $extra > 100000)) {
                $bad = "extra_per_item \"$extra\" is not a valid amount.";
            } elseif (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || ! checkdate((int) substr($from, 5, 2), (int) substr($from, 8, 2), (int) substr($from, 0, 4))) {
                $bad = "effective_from \"$from\" must be a date like 2026-12-01.";
            } elseif ($from < $this->today()) {
                $bad = "effective_from $from is in the past: old orders keep their charge, so a rate cannot start earlier than today.";
            } elseif (isset($seen[$zone->id.'|'.$from])) {
                $bad = "The zone \"{$zone->name}\" appears twice for $from (first on line {$seen[$zone->id.'|'.$from]}).";
            }
            if ($bad) {
                $errors[] = ['line' => $line, 'reason' => $bad];

                continue;
            }
            $seen[$zone->id.'|'.$from] = $line;
            $rows[] = ['line' => $line, 'zone_id' => $zone->id, 'zone' => $zone->name, 'base_charge' => number_format((float) $base, 2, '.', ''), 'extra_per_item' => number_format((float) ($extra === '' ? 0 : $extra), 2, '.', ''), 'effective_from' => $from];
        }
        fclose($fh);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Preview (nothing written) or apply a rate CSV in ONE transaction. A file with any bad row is not applied at all.
     *
     * @return array<string,mixed>
     */
    public function importRates(string $path, bool $preview, ?User $by): array
    {
        $parsed = $this->parseRates($path);
        $plan = [];
        foreach ($parsed['rows'] as $r) {
            $zone = DeliveryZone::query()->find($r['zone_id']);
            $same = DeliveryRate::query()->where('delivery_zone_id', $zone->id)->where('effective_from', $r['effective_from'])->first();
            $before = $same ?? $this->charges->rateOn($zone, $r['effective_from']);
            $unchanged = $before && Money::toPaisa($before->base_charge) === Money::toPaisa($r['base_charge']) && Money::toPaisa($before->extra_per_item) === Money::toPaisa($r['extra_per_item']);
            $plan[] = $r + [
                'action' => $unchanged ? 'unchanged' : ($same ? 'replace' : 'add'),
                'old_base_charge' => $before?->base_charge, 'old_extra_per_item' => $before?->extra_per_item,
            ];
        }

        $summary = [
            'rows_read' => count($parsed['rows']) + count($parsed['errors']),
            'will_add' => count(array_filter($plan, fn ($p) => $p['action'] === 'add')),
            'will_replace' => count(array_filter($plan, fn ($p) => $p['action'] === 'replace')),
            'unchanged' => count(array_filter($plan, fn ($p) => $p['action'] === 'unchanged')),
            'error_count' => count($parsed['errors']),
            'errors' => array_slice($parsed['errors'], 0, 50),
            'rows' => array_slice($plan, 0, 50),
            'applied' => false,
        ];
        if ($preview) {
            return $summary;
        }
        if ($parsed['errors']) {
            throw ValidationException::withMessages(['file' => 'The file has '.count($parsed['errors']).' bad rows. Nothing was changed. Fix the rows listed in the preview and upload it again.']);
        }

        DB::transaction(function () use ($plan, $by, $summary) {
            foreach ($plan as $p) {
                if ($p['action'] === 'unchanged') {
                    continue;
                }
                $this->setRate(DeliveryZone::query()->findOrFail($p['zone_id']), $p['base_charge'], $p['extra_per_item'], $p['effective_from'], $by);
            }
            $this->mustAudit('delivery.rates_imported', $by, "Delivery rates imported: {$summary['will_add']} added, {$summary['will_replace']} replaced", [
                'added' => $summary['will_add'], 'replaced' => $summary['will_replace'], 'unchanged' => $summary['unchanged'], 'rows' => $summary['rows_read'],
            ]);
        });

        return ['applied' => true] + $summary;
    }

    /** The CSV the Admin can edit and upload again: the rate in force today for every zone. */
    public function exportRates(): \Generator
    {
        yield ['zone', 'kind', 'base_charge', 'extra_per_item', 'effective_from'];
        foreach (DeliveryZone::query()->orderBy('name')->get() as $z) {
            $r = $this->charges->rateOn($z);
            yield [$z->name, $z->kind, $r?->base_charge ?? '', $r?->extra_per_item ?? '', $r?->effective_from->toDateString() ?? $this->today()];
        }
    }

    // ---- locations (areas) -------------------------------------------------------------------------------------------------------

    /**
     * Read an area CSV: district (required), area (required), optional division, area_bn. Areas are created under an EXISTING district only.
     *
     * @return array<string,mixed>
     */
    public function importAreas(string $path, bool $preview, ?User $by): array
    {
        $fh = fopen($path, 'r');
        $head = null;
        $line = 0;
        $errors = [];
        $new = [];
        $present = 0;
        $dupes = 0;
        $seen = [];
        $districts = Location::query()->where('type', Location::DISTRICT)->get(['id', 'name_key', 'parent_id']);
        $divisions = Location::query()->where('type', Location::DIVISION)->get(['id', 'name_key'])->keyBy('name_key');

        while (($cols = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line === 1) {
                $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''));
            }
            if (count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if ($head === null) {
                $head = array_map(fn ($c) => BangladeshLocations::key($c), $cols);
                if (! in_array('district', $head, true) || ! in_array('area', $head, true)) {
                    fclose($fh);
                    throw ValidationException::withMessages(['file' => __('The first row must be a header with the columns district and area (optionally division, area_bn).')]);
                }

                continue;
            }
            if ($line > 20001) {
                $errors[] = ['line' => $line, 'reason' => 'More than 20,000 rows: the rest was not read.'];
                break;
            }
            $get = fn (string $col) => in_array($col, $head, true) ? trim((string) ($cols[array_search($col, $head, true)] ?? '')) : '';
            $dName = $get('district');
            $aName = $get('area');
            $key = BangladeshLocations::key($aName);
            if ($aName === '' || $key === '' || mb_strlen($aName) > 255) {
                $errors[] = ['line' => $line, 'reason' => 'Empty or too long area name.'];

                continue;
            }
            $dKey = BangladeshLocations::key($dName);
            $div = $get('division') !== '' ? ($divisions[BangladeshLocations::key($get('division'))] ?? null) : null;
            $matches = $districts->where('name_key', $dKey)->when($get('division') !== '' && $div, fn ($c) => $c->where('parent_id', $div->id));
            if ($matches->count() !== 1) {
                $errors[] = ['line' => $line, 'reason' => $matches->isEmpty() ? "Unknown district \"$dName\"." : "District \"$dName\" is in more than one division: add the division column."];

                continue;
            }
            $districtId = $matches->first()->id;
            if (isset($seen[$districtId.'|'.$key])) {
                $dupes++;

                continue;
            }
            $seen[$districtId.'|'.$key] = true;
            if (Location::query()->where('type', Location::AREA)->where('parent_id', $districtId)->where('name_key', $key)->exists()) {
                $present++;

                continue;
            }
            $new[] = ['type' => Location::AREA, 'name' => $aName, 'name_key' => mb_substr($key, 0, 190), 'name_bn' => $get('area bn') ?: null, 'parent_id' => $districtId, 'line' => $line];
        }
        fclose($fh);

        $summary = [
            'rows_read' => $line - 1, 'new' => count($new), 'already_present' => $present, 'duplicates_in_file' => $dupes,
            'error_count' => count($errors), 'errors' => array_slice($errors, 0, 50), 'examples' => array_map(fn ($n) => $n['name'], array_slice($new, 0, 10)), 'applied' => false,
        ];
        if ($preview) {
            return $summary;
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => 'The file has '.count($errors).' bad rows. Nothing was changed. Fix them and upload again.']);
        }

        DB::transaction(function () use ($new, $by, $summary) {
            foreach (array_chunk($new, 500) as $chunk) {
                Location::query()->insert(array_map(fn ($n) => array_diff_key($n, ['line' => 1]) + ['created_at' => now(), 'updated_at' => now()], $chunk));
            }
            $this->mustAudit('delivery.areas_imported', $by, "Delivery areas imported: {$summary['new']} added", ['added' => $summary['new'], 'already_present' => $summary['already_present'], 'rows' => $summary['rows_read']]);
        });

        return ['applied' => true] + $summary;
    }
}
