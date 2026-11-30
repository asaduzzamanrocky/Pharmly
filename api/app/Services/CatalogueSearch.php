<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Brand;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Search over the WHOLE medicine catalogue (stocked or not), used where stock is added: Goods Received, Receive Stock and positive adjustments.
 * Matches brand, generic, strength, manufacturer (the brand / company record), barcode and forgives typing mistakes. Every result carries what a stock
 * line needs: pack sizes, the pack question flag, the suggested price, the last purchase price and the stock now.
 */
class CatalogueSearch
{
    public function __construct(private PosSearchService $pos, private PriceSuggestion $prices, private ControlledList $controlled, private AuditLogger $audit) {}

    /** @return list<array<string,mixed>> */
    public function search(string $term, int $limit = 15, ?int $supplierId = null): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $q = $this->base();

        $byBarcode = (clone $q)->where('medicines.barcode', $term)->limit(1)->get();
        if ($byBarcode->isNotEmpty()) {
            return $this->present($byBarcode, $supplierId);
        }

        $found = $this->match(clone $q, $term)
            ->orderByRaw('(medicines.name LIKE ?) DESC', [$this->like($term).'%'])
            ->orderBy('medicines.name')
            ->limit($limit)
            ->get();

        if ($found->isEmpty() && mb_strlen($term) >= 3) {
            $ids = $this->pos->typoIds($term);
            if ($ids) {
                $found = (clone $q)->whereIn('medicines.id', array_slice($ids, 0, 200))->orderBy('medicines.name')->limit($limit)->get();
            }
        }

        return $this->present($found, $supplierId);
    }

    /**
     * Catalogue medicines that look like this one (same name and strength, or a close spelling of the name with the same strength), for the
     * "is it already there?" check before a new medicine is added.
     *
     * @return list<array<string,mixed>>
     */
    public function similar(string $name, ?string $strength = null, int $limit = 8): array
    {
        $name = trim($name);
        if (mb_strlen($name) < 2) {
            return [];
        }
        $needle = $this->norm($name);
        $candidates = $this->base()
            ->where(fn (Builder $w) => $w->where('medicines.name', 'like', $this->like(mb_substr($name, 0, 3)).'%')->orWhere('medicines.name', 'like', '%'.$this->like($name).'%'))
            ->limit(300)->get();

        $hits = $candidates->filter(function (Medicine $m) use ($needle, $strength) {
            $sameStrength = $strength === null || $strength === '' || $this->norm($m->strength) === $this->norm($strength);
            $d = levenshtein($needle, $this->norm($m->name));

            return $sameStrength && ($d <= max(1, (int) floor(mb_strlen($needle) / 5)) || str_contains($this->norm($m->name), $needle));
        })->take($limit)->values();

        return $this->present($hits, null);
    }

    /**
     * Adds a medicine that is not in the catalogue. Kept simple and safe: online selling is off, it is never controlled (a pharmacist flags that in the
     * normal medicine screen), it starts at the given MRP. Close matches stop the save until the user says it is really new. Audit-logged.
     *
     * @param  array<string,mixed>  $d
     * @return array{medicine:array<string,mixed>}|array{matches:list<array<string,mixed>>}
     */
    public function addNew(array $d, User $by): array
    {
        $name = trim($d['name']);
        $strength = trim($d['strength']);
        $matches = $this->similar($name, $strength);
        if ($matches && empty($d['confirm_not_duplicate'])) {
            return ['matches' => $matches];
        }

        $medicine = DB::transaction(function () use ($d, $name, $strength, $by) {
            $genericId = $d['generic_id'] ?? null;
            if (! $genericId && trim((string) ($d['generic_name'] ?? '')) !== '') {
                $gname = trim($d['generic_name']);
                $genericId = (Generic::whereRaw('LOWER(name) = ?', [mb_strtolower($gname)])->first() ?? Generic::create(['name' => $gname]))->id;
            }
            $generic = $genericId ? Generic::find($genericId) : null;
            $brandId = null;
            if (trim((string) ($d['manufacturer'] ?? '')) !== '') {
                $mname = trim($d['manufacturer']);
                $brandId = (Brand::whereRaw('LOWER(name) = ?', [mb_strtolower($mname)])->first() ?? Brand::create(['name' => $mname]))->id;
            }
            $form = trim($d['dosage_form']);
            $unit = Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab']);
            $mrp = number_format((float) $d['mrp'], 2, '.', '');

            $m = Medicine::create([
                'name' => $name, 'strength' => $strength, 'dosage_form' => $form, 'unit_id' => $unit->id,
                'generic_id' => $generic?->id, 'generic_name' => $generic?->name, 'brand_id' => $brandId,
                'units_per_strip' => (int) ($d['units_per_strip'] ?? 1) ?: 1, 'strips_per_box' => (int) ($d['strips_per_box'] ?? 1) ?: 1,
                'mrp' => $mrp, 'selling_price' => $mrp, 'tax_rate' => 0, 'reorder_level' => 0, 'is_online' => false, 'is_active' => true,
                'requires_prescription' => ! empty($d['requires_prescription']), 'is_controlled' => false,
            ]);
            $this->audit->record('medicine.created', $by, $m, "New medicine added from stock entry: {$m->name} {$m->strength}", ['medicine_id' => $m->id, 'via' => 'stock entry', 'mrp' => $mrp]);

            return $m;
        });

        return ['medicine' => $this->present(collect([$medicine->fresh(['brand', 'generic', 'unit'])]), null)[0]];
    }

    // ---------------------------------------------------------------- internals

    private function base(): Builder
    {
        return Medicine::query()->with(['brand:id,name', 'generic:id,name', 'unit:id,name'])->where('medicines.is_active', true);
    }

    private function match(Builder $q, string $term): Builder
    {
        foreach (preg_split('/\s+/', $term) as $word) {
            $like = '%'.$this->like($word).'%';
            $q->where(function (Builder $w) use ($like) {
                $w->where('medicines.name', 'like', $like)
                    ->orWhere('medicines.generic_name', 'like', $like)
                    ->orWhere('medicines.strength', 'like', $like)
                    ->orWhere('medicines.barcode', 'like', $like)
                    ->orWhereIn('medicines.generic_id', fn ($g) => $g->select('id')->from('generics')->where('name', 'like', $like))
                    ->orWhereIn('medicines.brand_id', fn ($b) => $b->select('id')->from('brands')->where('name', 'like', $like));
            });
        }

        return $q;
    }

    /**
     * @param  Collection<int,Medicine>  $medicines
     * @return list<array<string,mixed>>
     */
    private function present($medicines, ?int $supplierId): array
    {
        $ids = $medicines->pluck('id')->all();
        if (! $ids) {
            return [];
        }
        $stock = Batch::query()->selectRaw('medicine_id, SUM(qty_available) AS q')->whereIn('medicine_id', $ids)->sellable()->groupBy('medicine_id')->pluck('q', 'medicine_id');
        $last = $this->lastPurchase($ids, $supplierId);

        return $medicines->map(function (Medicine $m) use ($stock, $last) {
            $sizes = $m->saleUnitSizes();

            return [
                'id' => $m->id,
                'name' => $m->name,
                'generic_name' => $m->generic?->name ?? $m->generic_name,
                'generic_id' => $m->generic_id,
                'manufacturer' => $m->brand?->name,
                'dosage_form' => $m->dosage_form,
                'strength' => $m->strength,
                'barcode' => $m->barcode,
                'units_per_strip' => (int) $m->units_per_strip,
                'strips_per_box' => (int) $m->strips_per_box,
                'pack_sizes' => $sizes,
                'needs_pack_confirmation' => $m->pack_review !== null,
                'requires_prescription' => (bool) $m->requires_prescription,
                'is_controlled' => $this->controlled->isControlledMedicine($m),
                'mrp' => $m->mrp,
                'selling_price' => $m->selling_price,
                'suggested' => $this->prices->for($m),
                'last_purchase_price' => $last[$m->id] ?? null,
                'stock_qty' => (int) ($stock[$m->id] ?? 0),
            ];
        })->values()->all();
    }

    /**
     * The last purchase price per smallest unit: from the last delivery of the chosen supplier when there is one, otherwise from the last batch.
     *
     * @param  list<int>  $ids
     * @return array<int,string>
     */
    private function lastPurchase(array $ids, ?int $supplierId): array
    {
        $out = [];
        if ($supplierId) {
            $rows = DB::table('goods_receipt_items as i')->join('goods_receipts as r', 'r.id', '=', 'i.goods_receipt_id')
                ->where('r.supplier_id', $supplierId)->whereIn('i.medicine_id', $ids)->orderByDesc('i.id')->get(['i.medicine_id', 'i.unit_cost']);
            foreach ($rows as $r) {
                $out[$r->medicine_id] ??= number_format((float) $r->unit_cost, 2, '.', '');
            }
        }
        $rows = Batch::query()->whereIn('medicine_id', $ids)->where('purchase_price', '>', 0)->orderByDesc('id')->get(['medicine_id', 'purchase_price']);
        foreach ($rows as $r) {
            $out[$r->medicine_id] ??= number_format((float) $r->purchase_price, 2, '.', '');
        }

        return $out;
    }

    private function like(string $v): string
    {
        return str_replace(['%', '_', '\\'], '', $v);
    }

    private function norm(?string $v): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $v)) ?? '';
    }
}
