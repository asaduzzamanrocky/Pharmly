<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeliveryPartner;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Services\DeliveryAdmin;
use App\Services\DeliveryCharges;
use App\Support\BangladeshLocations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Delivery settings: partners, zones, rates (with CSV import / export) and areas. Admin only; every change is audited. */
class DeliverySettingsController extends Controller
{
    public function __construct(private DeliveryAdmin $admin, private DeliveryCharges $charges)
    {
        $this->middleware('auth:sanctum');
    }

    private function adminOnly(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin manages delivery settings.');
    }

    /** GET /api/delivery/status - is it on, the shop district, and what is missing. */
    public function status(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $shop = $this->charges->shopDistrictId();
        $zones = DeliveryZone::query()->count();

        return response()->json([
            'enabled' => $this->charges->enabled(),
            'shop_district' => $shop ? ['id' => $shop, 'name' => Location::query()->whereKey($shop)->value('name')] : null,
            'partners' => DeliveryPartner::query()->count(),
            'zones' => $zones,
            'areas' => Location::query()->where('type', Location::AREA)->count(),
            'warnings' => array_values(array_filter([
                $shop ? null : "The shop's own district is not set (Settings > Branches), so inside-city zones cannot be made.",
                $zones === 0 ? 'No delivery zones yet: with zones switched on, no order could be delivered.' : null,
            ])),
        ]);
    }

    // ---- partners ---------------------------------------------------------------------------------------------------------------

    private function presentPartner(DeliveryPartner $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'type' => $p->type, 'courier_key' => $p->courier_key, 'is_active' => $p->is_active, 'notes' => $p->notes, 'zones' => $p->zones()->count()];
    }

    public function partners(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json(DeliveryPartner::query()->orderBy('name')->get()->map(fn ($p) => $this->presentPartner($p))->values());
    }

    private function partnerRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in([DeliveryPartner::OWN, DeliveryPartner::COURIER])],
            'courier_key' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function storePartner(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate($this->partnerRules());
        $this->admin->validatePartner($data['type'], $data['courier_key'] ?? null);
        $data['courier_key'] = $data['type'] === DeliveryPartner::OWN ? null : $data['courier_key'];

        $p = DB::transaction(function () use ($data, $request) {
            $p = DeliveryPartner::create($data + ['is_active' => true]);
            $this->admin->auditChange('delivery.partner_created', $request->user(), "Delivery partner {$p->name} created", [], $p->only(['name', 'type', 'courier_key', 'is_active']));

            return $p;
        });

        return response()->json($this->presentPartner($p), 201);
    }

    public function updatePartner(Request $request, DeliveryPartner $partner): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate($this->partnerRules());
        $this->admin->validatePartner($data['type'], $data['courier_key'] ?? null);
        $data['courier_key'] = $data['type'] === DeliveryPartner::OWN ? null : $data['courier_key'];
        if ($partner->type !== $data['type'] && $partner->zones()->exists()) {
            return response()->json(['message' => __('This partner is used by zones: its type cannot change. Create another partner instead.'), 'errors' => ['type' => ['Used by zones.']]], 422);
        }

        DB::transaction(function () use ($partner, $data, $request) {
            $old = $partner->only(['name', 'type', 'courier_key', 'is_active', 'notes']);
            $partner->update($data);
            $this->admin->auditChange('delivery.partner_updated', $request->user(), "Delivery partner {$partner->name} updated", $old, $partner->fresh()->only(array_keys($old)));
        });

        return response()->json($this->presentPartner($partner->fresh()));
    }

    // ---- zones ------------------------------------------------------------------------------------------------------------------

    public function zones(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json(DeliveryZone::query()->orderBy('kind')->orderBy('name')->get()->map(fn ($z) => $this->admin->presentZone($z))->values());
    }

    private function zoneRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in([DeliveryZone::INSIDE, DeliveryZone::OUTSIDE])],
            'is_serviceable' => ['required', 'boolean'],
            'delivery_partner_id' => ['nullable', 'integer', 'exists:delivery_partners,id'],
            'cod_allowed' => ['required', 'boolean'],
            'free_delivery_threshold' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'estimated_time' => ['nullable', 'string', 'max:60'],
            'is_active' => ['required', 'boolean'],
            'location_ids' => ['required', 'array', 'min:1', 'max:500'],
            'location_ids.*' => ['integer', 'exists:locations,id'],
        ];
    }

    private function saveZone(Request $request, ?DeliveryZone $zone): DeliveryZone
    {
        $data = $request->validate($this->zoneRules());
        $this->admin->validateZone($data['kind'], $data['delivery_partner_id'] ?? null, $data['location_ids'], $zone?->id);
        $ids = array_values(array_unique($data['location_ids']));
        unset($data['location_ids']);
        $data['free_delivery_threshold'] = isset($data['free_delivery_threshold']) && $data['free_delivery_threshold'] !== '' ? number_format((float) $data['free_delivery_threshold'], 2, '.', '') : null;

        return DB::transaction(function () use ($zone, $data, $ids, $request) {
            $keys = ['name', 'kind', 'is_serviceable', 'delivery_partner_id', 'cod_allowed', 'free_delivery_threshold', 'estimated_time', 'is_active'];
            $old = $zone ? $zone->only($keys) + ['locations' => $zone->locations()->orderBy('name')->pluck('name')->implode(', ')] : [];
            $zone ??= new DeliveryZone;
            $zone->fill($data)->save();
            $zone->locations()->sync($ids);
            $new = $zone->fresh()->only($keys) + ['locations' => $zone->locations()->orderBy('name')->pluck('name')->implode(', ')];
            $this->admin->auditChange($old ? 'delivery.zone_updated' : 'delivery.zone_created', $request->user(), "Delivery zone {$zone->name} ".($old ? 'updated' : 'created'), $old, $new);

            return $zone;
        });
    }

    public function storeZone(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json($this->admin->presentZone($this->saveZone($request, null)), 201);
    }

    public function updateZone(Request $request, DeliveryZone $zone): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json($this->admin->presentZone($this->saveZone($request, $zone)));
    }

    /** DELETE: only a zone no order was placed in; otherwise switch it off (the orders keep their copy of the zone name and charge). */
    public function destroyZone(Request $request, DeliveryZone $zone): JsonResponse
    {
        $this->adminOnly($request);
        if (DB::table('orders')->where('delivery_zone_id', $zone->id)->exists()) {
            return response()->json(['message' => __('Orders were delivered in this zone. Switch it off instead of deleting it.')], 409);
        }
        DB::transaction(function () use ($zone, $request) {
            $name = $zone->name;
            $zone->delete();
            $this->admin->auditChange('delivery.zone_deleted', $request->user(), "Delivery zone $name deleted", ['name' => $name], ['name' => null]);
        });

        return response()->json(['deleted' => true]);
    }

    // ---- rates ------------------------------------------------------------------------------------------------------------------

    /** GET /api/delivery/zones/{zone}/rates - the history, newest start day first. */
    public function rates(Request $request, DeliveryZone $zone): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json($zone->rates()->get()->map(fn ($r) => $this->admin->presentRate($r))->values());
    }

    /** POST /api/delivery/zones/{zone}/rates {base_charge, extra_per_item?, effective_from?} */
    public function setRate(Request $request, DeliveryZone $zone): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate([
            'base_charge' => ['required', 'numeric', 'min:0', 'max:100000'],
            'extra_per_item' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $res = DB::transaction(fn () => $this->admin->setRate(
            $zone, number_format((float) $data['base_charge'], 2, '.', ''), number_format((float) ($data['extra_per_item'] ?? 0), 2, '.', ''),
            $data['effective_from'] ?? $this->admin->today(), $request->user(),
        ));

        return response()->json($this->admin->presentRate($res['rate']) + ['changed' => $res['changed']], $res['changed'] ? 201 : 200);
    }

    /** GET /api/delivery/rates/export - CSV of the rate in force today for every zone. */
    public function exportRates(Request $request): StreamedResponse
    {
        $this->adminOnly($request);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            foreach ($this->admin->exportRates() as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'delivery-rates-'.$this->admin->today().'.csv', ['Content-Type' => 'text/csv']);
    }

    /** POST /api/delivery/rates/import (multipart) file, preview (0/1). All-or-nothing: one bad row and nothing is changed. */
    public function importRates(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'], 'preview' => ['nullable', 'boolean']]);

        return response()->json($this->admin->importRates($request->file('file')->getRealPath(), $request->boolean('preview'), $request->user()));
    }

    // ---- locations --------------------------------------------------------------------------------------------------------------

    /** GET /api/delivery/locations?type=&parent_id=&search= (Admin screens: zones pick districts and areas from here) */
    public function locations(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate(['type' => ['nullable', Rule::in(['division', 'district', 'area'])], 'parent_id' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:80'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:200']]);

        $q = Location::query()->with('parent:id,name,type,parent_id')
            ->when($data['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($data['parent_id'] ?? null, fn ($q, $id) => $q->where('parent_id', $id))
            ->when(trim($data['search'] ?? ''), fn ($q, $s) => $q->where('name_key', 'like', '%'.BangladeshLocations::key($s).'%'));
        $page = $q->orderBy('name')->paginate((int) ($data['per_page'] ?? 50))->withQueryString();
        $page->getCollection()->transform(fn (Location $l) => [
            'id' => $l->id, 'type' => $l->type, 'name' => $l->name, 'name_bn' => $l->name_bn, 'is_active' => $l->is_active, 'parent' => $l->parent?->name,
            'parent_id' => $l->parent_id,
        ]);

        return response()->json($page);
    }

    /** GET /api/delivery/locations/export - every division, district and area as a CSV, so the spellings can be reviewed. */
    public function exportLocations(Request $request): StreamedResponse
    {
        $this->adminOnly($request);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['type', 'division', 'district', 'area', 'name_bn', 'active'], ',', '"', '');
            $all = Location::query()->orderBy('type')->orderBy('name')->get()->keyBy('id');
            $divisions = $all->where('type', Location::DIVISION)->sortBy('name');
            foreach ($divisions as $division) {
                fputcsv($out, ['division', $division->name, '', '', $division->name_bn, $division->is_active ? 'yes' : 'no'], ',', '"', '');
                foreach ($all->where('parent_id', $division->id)->sortBy('name') as $district) {
                    fputcsv($out, ['district', $division->name, $district->name, '', $district->name_bn, $district->is_active ? 'yes' : 'no'], ',', '"', '');
                    foreach ($all->where('parent_id', $district->id)->sortBy('name') as $area) {
                        fputcsv($out, ['area', $division->name, $district->name, $area->name, $area->name_bn, $area->is_active ? 'yes' : 'no'], ',', '"', '');
                    }
                }
            }
            fclose($out);
        }, 'locations-'.now(config('app.shop_timezone'))->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    /** POST /api/delivery/locations/import-areas (multipart): district, area columns; preview (0/1). */
    public function importAreas(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt'], 'preview' => ['nullable', 'boolean']]);

        return response()->json($this->admin->importAreas($request->file('file')->getRealPath(), $request->boolean('preview'), $request->user()));
    }

    /** PUT /api/delivery/locations/{location} {name?, name_bn?, is_active?} - fix a spelling or switch a place off. */
    public function updateLocation(Request $request, Location $location): JsonResponse
    {
        $this->adminOnly($request);
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:255'], 'name_bn' => ['sometimes', 'nullable', 'string', 'max:255'], 'is_active' => ['sometimes', 'boolean']]);
        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
            $data['name_key'] = mb_substr(BangladeshLocations::key($data['name']), 0, 190);
            if ($data['name_key'] === '') {
                throw ValidationException::withMessages(['name' => __('Type a name.')]);
            }
            // Two places of the same kind under the same parent cannot share a name (ignoring case and punctuation).
            if (Location::query()->where('type', $location->type)->where('parent_id', $location->parent_id)->where('name_key', $data['name_key'])->where('id', '!=', $location->id)->exists()) {
                throw ValidationException::withMessages(['name' => 'Another '.$location->type.' with this name already exists here.']);
            }
        }

        DB::transaction(function () use ($location, $data, $request) {
            $old = $location->only(['name', 'name_bn', 'is_active']);
            $location->update($data);
            $this->admin->auditChange('delivery.location_updated', $request->user(), "Location {$location->name} updated", $old, $location->fresh()->only(array_keys($old)));
        });

        return response()->json($location->fresh()->only(['id', 'type', 'name', 'name_bn', 'is_active']));
    }
}
