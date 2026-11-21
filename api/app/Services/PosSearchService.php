<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Medicine;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * POS medicine search and substitute lookup.
 * "In stock" is always calculated from sellable batches, never a stored flag.
 */
class PosSearchService
{
    /**
     * The POS text matching, for other searches (the online store) to reuse: every word typed must
     * appear in the name, generic name, strength or barcode of `medicines`.
     */
    public function matchText(Builder $query, string $term): Builder
    {
        return $this->applyTextSearch($query, trim($term));
    }

    /**
     * Medicine ids whose name is close to what was typed (forgives typing mistakes such as
     * "paracetmol"). Empty for very short terms. The caller still applies its own visibility rules.
     *
     * @return array<int,int>
     */
    public function typoIds(string $term): array
    {
        $term = trim($term);

        return mb_strlen($term) >= 3 ? $this->fuzzyIds($term) : [];
    }

    /** Search brand name, generic name, strength and barcode. In-stock items come first. */
    public function search(string $term, int $limit = 20): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $query = $this->baseQuery();

        // An exact barcode scan returns just that product.
        $byBarcode = (clone $query)->where('medicines.barcode', $term)->limit(1)->get();
        if ($byBarcode->isNotEmpty()) {
            return $this->present($byBarcode);
        }

        $medicines = $this->applyTextSearch(clone $query, $term)
            ->orderByRaw('(COALESCE(s.stock_qty, 0) > 0) DESC')
            ->orderByRaw('(medicines.name LIKE ?) DESC', [$this->like($term, false).'%'])
            ->orderBy('medicines.name')
            ->limit($limit)
            ->get();

        // Nothing matched: try to forgive typing mistakes ("paracetmol").
        if ($medicines->isEmpty() && mb_strlen($term) >= 3) {
            $ids = $this->fuzzyIds($term);
            if ($ids) {
                $medicines = (clone $query)->whereIn('medicines.id', $ids)
                    ->orderByRaw('(COALESCE(s.stock_qty, 0) > 0) DESC')
                    ->orderBy('medicines.name')
                    ->limit($limit)
                    ->get();
            }
        }

        return $this->present($medicines);
    }

    /**
     * What the POS shows before anything is typed: stocked medicines sold most often in the last 30 days, then the most recently sold, then recently
     * received ones. Only medicines with sellable stock; never the whole catalogue.
     */
    public function suggested(int $limit = 12): array
    {
        $since = now()->subDays(30);
        $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')->where('sales.created_at', '>=', $since)
            ->groupBy('sale_items.medicine_id')
            ->orderByRaw('COUNT(DISTINCT sale_items.sale_id) DESC')->orderByRaw('MAX(sales.id) DESC')
            ->limit($limit * 3)->pluck('sale_items.medicine_id')->all();

        $query = $this->baseQuery(inStockOnly: true);
        $ordered = $sold ? (clone $query)->whereIn('medicines.id', $sold)->get()->sortBy(fn (Medicine $m) => array_search($m->id, $sold, true))->values() : collect();
        if ($ordered->count() < $limit) {
            $rest = (clone $query)->whereNotIn('medicines.id', $ordered->pluck('id')->all() ?: [0])->orderByDesc('medicines.id')->limit($limit - $ordered->count())->get();
            $ordered = $ordered->concat($rest);
        }

        return $this->present($ordered->take($limit)->values());
    }

    /** One ControlledList per search service, so its list is read once per request, not once per result row. */
    private ?ControlledList $controlledList = null;

    private function controlled(): ControlledList
    {
        return $this->controlledList ??= app(ControlledList::class);
    }

    /**
     * In-stock substitutes in three levels. Never decides for the pharmacist:
     * the list is information, the pharmacist chooses what to sell.
     */
    public function alternatives(Medicine $medicine, int $limit = 10): array
    {
        $medicine->loadMissing('generic.drugClass');

        $result = [
            'medicine' => ['id' => $medicine->id, 'name' => $medicine->name],
            'blocked' => false,
            'blocked_reason' => null,
            'levels' => [],
        ];

        // Controlled medicines are never substituted by the system.
        if ($this->controlled()->isControlledMedicine($medicine)) {
            $result['blocked'] = true;
            $result['blocked_reason'] = 'Controlled medicine - substitutes are the pharmacist\'s decision.';

            return $result;
        }

        $generic = $medicine->generic;
        $base = fn () => $this->baseQuery(inStockOnly: true)
            ->where('medicines.id', '!=', $medicine->id)
            ->tap(fn ($q) => $this->controlled()->whereNotControlled($q))
            ->orderBy('s.stock_qty', 'desc')
            ->orderBy('medicines.name')
            ->limit($limit);

        $sameStrength = collect();
        $otherStrength = collect();
        $sameClass = collect();

        if ($generic) {
            $sameGeneric = $base()->where('medicines.generic_id', $generic->id)->get();

            [$sameStrength, $otherStrength] = $sameGeneric->partition(
                fn (Medicine $m) => $this->norm($m->strength) === $this->norm($medicine->strength)
                    && $this->norm($m->dosage_form) === $this->norm($medicine->dosage_form)
            );

            if ($generic->drug_class_id) {
                $sameClass = $base()
                    ->where('medicines.generic_id', '!=', $generic->id)
                    ->whereIn('medicines.generic_id', fn ($q) => $q->select('id')->from('generics')
                        ->where('drug_class_id', $generic->drug_class_id))
                    ->get();
            }
        }

        $prescriptionNote = $medicine->requires_prescription
            ? 'Prescription medicine - the pharmacist must confirm any substitute.'
            : null;

        $result['levels'] = [
            [
                'level' => 1,
                'label' => 'Same generic, same strength and form',
                'warning' => $prescriptionNote,
                'items' => $this->present($sameStrength->values()),
            ],
            [
                'level' => 2,
                'label' => 'Same generic, different strength or form',
                'warning' => 'Check the strength and form before selling.',
                'items' => $this->present($otherStrength->values()),
            ],
            [
                'level' => 3,
                'label' => 'Same drug class (information only)',
                'warning' => 'Different active ingredient - not a direct substitute.',
                'items' => $this->present($sameClass->values()),
            ],
        ];

        return $result;
    }

    /** Medicines joined with their current sellable stock. */
    private function baseQuery(bool $inStockOnly = false): Builder
    {
        $stock = Batch::query()
            ->selectRaw('medicine_id, SUM(qty_available) AS stock_qty, MIN(expiry_date) AS next_expiry')
            ->sellable()
            ->groupBy('medicine_id');

        $query = Medicine::query()
            ->with(['brand', 'unit', 'generic'])
            ->select('medicines.*', DB::raw('COALESCE(s.stock_qty, 0) AS stock_qty'), 's.next_expiry')
            ->where('medicines.is_active', true);

        return $inStockOnly
            ? $query->joinSub($stock, 's', 's.medicine_id', '=', 'medicines.id')
            : $query->leftJoinSub($stock, 's', 's.medicine_id', '=', 'medicines.id');
    }

    /** Every word typed must appear in the name, generic name, strength or barcode. */
    private function applyTextSearch(Builder $query, string $term): Builder
    {
        foreach (preg_split('/\s+/', $term) as $word) {
            $like = '%'.$this->like($word, false).'%';

            $query->where(function (Builder $q) use ($like) {
                $q->where('medicines.name', 'like', $like)
                    ->orWhere('medicines.generic_name', 'like', $like)
                    ->orWhere('medicines.strength', 'like', $like)
                    ->orWhere('medicines.barcode', 'like', $like)
                    ->orWhereIn('medicines.generic_id', fn ($g) => $g->select('id')->from('generics')
                        ->where('name', 'like', $like));
            });
        }

        return $query;
    }

    /** Candidate ids whose name is close to what was typed (edit distance). */
    private function fuzzyIds(string $term): array
    {
        $needle = mb_strtolower($term);
        $prefix = $this->like(mb_substr($needle, 0, 2), false).'%';
        $allowed = max(1, (int) floor(mb_strlen($needle) / 4));

        $candidates = DB::table('medicines')
            ->leftJoin('generics', 'generics.id', '=', 'medicines.generic_id')
            ->where('medicines.is_active', true)
            ->where(fn ($q) => $q->where('medicines.name', 'like', $prefix)->orWhere('generics.name', 'like', $prefix))
            ->limit(500)
            ->get(['medicines.id', 'medicines.name', 'generics.name as generic']);

        return $candidates->filter(function ($row) use ($needle, $allowed) {
            foreach ([$row->name, $row->generic] as $label) {
                if ($label !== null && levenshtein($needle, mb_strtolower(explode(' ', $label)[0])) <= $allowed) {
                    return true;
                }
            }

            return false;
        })->pluck('id')->all();
    }

    /** Shape medicines (already carrying stock_qty / next_expiry) for the API. */
    private function present(Collection $medicines): array
    {
        $medicines = $medicines->values();
        if ($medicines->isEmpty()) {
            return [];
        }

        $batchesByMedicine = Batch::query()
            ->whereIn('medicine_id', $medicines->pluck('id'))
            ->sellable()
            ->fefo()
            ->get()
            ->groupBy('medicine_id');

        return $medicines->map(function (Medicine $m) use ($batchesByMedicine) {
            $stock = (int) $m->stock_qty;
            $price = Money::toPaisa($m->selling_price);

            $saleUnits = [];
            foreach ($m->saleUnitSizes() as $key => $size) {
                $saleUnits[] = [
                    'key' => $key,
                    'label' => $this->unitLabel($key, $m),
                    'size' => $size,
                    'price' => Money::fromPaisa($price * $size),
                    'max_qty' => intdiv($stock, $size),
                ];
            }

            return [
                'id' => $m->id,
                'name' => $m->name,
                'generic_name' => $m->generic?->name ?? $m->generic_name,
                'brand' => $m->brand?->name,
                'dosage_form' => $m->dosage_form,
                'strength' => $m->strength,
                'barcode' => $m->barcode,
                'requires_prescription' => (bool) $m->requires_prescription,
                'is_controlled' => $this->controlled()->isControlledMedicine($m),
                'tax_rate' => $m->tax_rate,
                'mrp' => $m->mrp,
                'in_stock' => $stock > 0,
                'stock_qty' => $stock,
                'next_expiry' => $m->next_expiry ? substr((string) $m->next_expiry, 0, 10) : null,
                'sale_units' => $saleUnits,
                'batches' => ($batchesByMedicine[$m->id] ?? collect())->map(fn (Batch $b) => [
                    'id' => $b->id,
                    'batch_no' => $b->batch_no,
                    'expiry_date' => $b->expiry_date->toDateString(),
                    'qty_available' => $b->qty_available,
                ])->values()->all(),
            ];
        })->all();
    }

    private function unitLabel(string $key, Medicine $m): string
    {
        return match ($key) {
            'strip' => 'Strip',
            'box' => 'Box',
            default => $m->unit?->name ?? 'Unit',
        };
    }

    private function norm(?string $value): string
    {
        return preg_replace('/\s+/', '', mb_strtolower((string) $value));
    }

    private function like(string $value, bool $wrap = true): string
    {
        // Drop LIKE wildcards typed by the user (portable across MySQL and SQLite).
        $clean = str_replace(['%', '_', '\\'], '', $value);

        return $wrap ? '%'.$clean.'%' : $clean;
    }
}
