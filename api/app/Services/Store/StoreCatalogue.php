<?php

namespace App\Services\Store;

use App\Models\Batch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\BusinessSettings;
use App\Services\ControlledList;
use App\Services\Directory\DirectorySettings;
use App\Services\Directory\MedicineDirectory;
use App\Services\MedicineImages;
use App\Services\Monographs;
use App\Services\PosSearchService;
use App\Support\Lang;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the online store shows. The LISTING is the whole master catalogue of active, non-controlled medicines, in stock or not
 * (stock comes from the batches, never from a flag). A medicine can be ORDERED only when it is marked is_online, has sellable
 * stock and (for prescription medicines) the owner switched online prescriptions on. Controlled medicines are never listed,
 * never orderable and never requestable: their page only says they are sold in the shop with a prescription.
 */
class StoreCatalogue
{
    /** Stock numbers are capped so the store never reveals exact shelf quantities. */
    public const STOCK_CAP = 100;

    public function __construct(private PosSearchService $pos, private BusinessSettings $settings, private ControlledList $controlled) {}

    public function rxEnabled(): bool
    {
        return $this->settings->all()['online_rx_enabled'] === '1';
    }

    /**
     * Medicines + their sellable stock (sum of unexpired batches).
     * Default: what can be bought now (online, in stock). `$onlineOnly = false, $inStockOnly = false` is the whole catalogue.
     */
    private function query(bool $inStockOnly = true, bool $onlineOnly = true, bool $withControlled = false, bool $catalogue = false): Builder
    {
        $stock = Batch::query()
            ->selectRaw('medicine_id, SUM(qty_available) AS stock_qty')
            ->sellable()
            ->groupBy('medicine_id');

        $q = Medicine::query()
            ->with(['brand:id,name', 'category:id,name', 'generic:id,name', 'image'])
            ->select('medicines.*', DB::raw('COALESCE(s.stock_qty, 0) AS stock_qty'))
            ->where('medicines.is_active', true);

        if ($onlineOnly) {
            $q->where('medicines.is_online', true);
        }
        if ($catalogue && app(DirectorySettings::class)->enabled()) {
            // Catalogue mode (the Medicines list while the public Medicine directory is on): the directory's rule. Controlled medicines are still
            // excluded, and so are the interim-screen names; unreviewed catalogue medicines are listed as INFORMATION ONLY (see paginate()).
            app(MedicineDirectory::class)->applyVisible($q);
        } elseif (! $withControlled) {
            // Not controlled: the flag is off AND the generic is not on the Admin-managed controlled list.
            $this->controlled->whereVisibleOnline($q);
        }

        return $inStockOnly
            ? $q->joinSub($stock, 's', 's.medicine_id', '=', 'medicines.id')
            : $q->leftJoinSub($stock, 's', 's.medicine_id', '=', 'medicines.id');
    }

    /**
     * The whole catalogue: @param  array{search?:?string,category_id?:?int,brand_id?:?int,generic_id?:?int,rx?:?string,stock?:?string}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $q = $this->query(inStockOnly: false, onlineOnly: false, catalogue: true);

        if ($brand = $filters['brand_id'] ?? null) {
            $q->where('medicines.brand_id', $brand);
        }
        if ($generic = $filters['generic_id'] ?? null) {
            $q->where('medicines.generic_id', $generic);
        }
        if (($filters['stock'] ?? null) === 'in') {
            $q->whereRaw('COALESCE(s.stock_qty, 0) > 0');
        } elseif (($filters['stock'] ?? null) === 'out') {
            $q->whereRaw('COALESCE(s.stock_qty, 0) = 0');
        }

        if ($category = $filters['category_id'] ?? null) {
            $ids = Category::where('id', $category)->orWhere('parent_id', $category)->pluck('id');
            $q->whereIn('medicines.category_id', $ids);
        }

        if ($form = trim((string) ($filters['form'] ?? ''))) {
            $q->where('medicines.dosage_form', $form);
        }
        // Prices are per smallest unit (one tablet), the same figure the product card shows.
        if (isset($filters['price_min']) && $filters['price_min'] !== '') {
            $q->where('medicines.selling_price', '>=', $filters['price_min']);
        }
        if (isset($filters['price_max']) && $filters['price_max'] !== '') {
            $q->where('medicines.selling_price', '<=', $filters['price_max']);
        }

        if (($filters['rx'] ?? null) === 'only') {
            $q->where('medicines.requires_prescription', true);
        } elseif (($filters['rx'] ?? null) === 'none') {
            $q->where('medicines.requires_prescription', false);
        }

        // Same matching as the POS search (name, generic, strength, typo tolerance). The visibility
        // rules above (online, active, not controlled, in stock) are already on $q and still apply.
        if ($term = trim($filters['search'] ?? '')) {
            $matched = $this->pos->matchText(clone $q, $term);

            if ($matched->toBase()->getCountForPagination() === 0 && ($ids = $this->pos->typoIds($term))) {
                $q->whereIn('medicines.id', $ids);
            } else {
                $q = $matched;
            }
        }

        // In stock first, then the chosen order (default: by name).
        $q->orderByRaw('CASE WHEN COALESCE(s.stock_qty, 0) > 0 THEN 0 ELSE 1 END');
        match ($filters['sort'] ?? 'relevance') {
            'price_asc' => $q->orderBy('medicines.selling_price')->orderBy('medicines.name'),
            'price_desc' => $q->orderByDesc('medicines.selling_price')->orderBy('medicines.name'),
            'newest' => $q->orderByDesc('medicines.id'),
            default => $q->orderBy('medicines.name'),
        };
        $page = $q
            ->paginate($perPage)->withQueryString();
        $page->getCollection()->transform(fn (Medicine $m) => $this->catalogueOnly($m) ?? $this->present($m));

        return $page;
    }

    /**
     * The medicines a storefront section (a medicine row) may show. The safety rule is applied HERE, every time a section is drawn: active, not
     * controlled (flag or controlled list), not held by the catalogue-review gate, and prescription-only only when online prescriptions are on.
     * A medicine that became controlled after it was picked simply disappears.
     *
     * @param  array{medicine_ids?:array<int>,category_id?:?int,brand_id?:?int}  $opt
     * @return list<array>
     */
    public function sectionMedicines(string $source, array $opt, int $limit): array
    {
        $q = $this->sectionQuery();
        $ids = array_map('intval', $opt['medicine_ids'] ?? []);

        switch ($source) {
            case 'manual':
                if (! $ids) {
                    return [];
                }
                $q->whereIn('medicines.id', $ids);
                break;
            case 'newest':
                $q->where('medicines.is_online', true)->whereRaw('COALESCE(s.stock_qty, 0) > 0')->orderByDesc('medicines.id');
                break;
            case 'most_requested':
                $req = DB::table('medicine_requests')->selectRaw('medicine_id, COUNT(*) AS n')->whereNotNull('medicine_id')->where('status', '!=', 'cancelled')->groupBy('medicine_id');
                $q->joinSub($req, 'r', 'r.medicine_id', '=', 'medicines.id')->orderByDesc('r.n')->orderBy('medicines.name');
                break;
            case 'category':
                $cat = (int) ($opt['category_id'] ?? 0);
                $q->whereIn('medicines.category_id', Category::where('id', $cat)->orWhere('parent_id', $cat)->pluck('id'));
                break;
            case 'brand':
                $q->where('medicines.brand_id', (int) ($opt['brand_id'] ?? 0));
                break;
            default:
                return [];
        }
        if ($source !== 'newest' && $source !== 'most_requested') {
            $q->orderByRaw('CASE WHEN COALESCE(s.stock_qty, 0) > 0 THEN 0 ELSE 1 END')->orderBy('medicines.name');
        }

        $rows = $q->limit(max(1, min(24, $limit)))->get();
        if ($source === 'manual') {
            $rows = $rows->sortBy(fn (Medicine $m) => array_search($m->id, $ids, true))->values();
        }

        return $rows->map(fn (Medicine $m) => $this->present($m))->all();
    }

    /** Of these medicine ids, the ones a storefront section may show (same rule as sectionMedicines). @param array<int> $ids @return list<int> */
    public function sectionAllowedIds(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return $this->sectionQuery()->whereIn('medicines.id', $ids)->pluck('medicines.id')->map(fn ($i) => (int) $i)->all();
    }

    private function sectionQuery(): Builder
    {
        $q = $this->query(inStockOnly: false, onlineOnly: false);
        if (! $this->rxEnabled()) {
            $q->where('medicines.requires_prescription', false);
        }

        return $q;
    }

    /** Newest stocked products for the home page. */
    public function featured(int $limit = 8): array
    {
        return $this->query()->orderByDesc('medicines.id')->limit($limit)->get()
            ->map(fn (Medicine $m) => $this->present($m))->all();
    }

    /** Top-level categories that have at least one listed medicine (with the count). */
    public function categories(): array
    {
        $counts = $this->controlled->whereVisibleOnline(Medicine::query()->where('is_active', true))->whereNotNull('category_id')
            ->selectRaw('category_id, COUNT(*) AS n')->groupBy('category_id')->pluck('n', 'category_id');
        $categories = Category::orderBy('name')->get(['id', 'name', 'parent_id']);

        // A parent shows the count of itself plus its children.
        return $categories->filter(fn ($c) => $c->parent_id === null)
            ->map(function (Category $c) use ($categories, $counts) {
                $ids = $categories->where('parent_id', $c->id)->pluck('id')->push($c->id);

                return ['id' => $c->id, 'name' => $c->name, 'product_count' => (int) $ids->sum(fn ($id) => $counts[$id] ?? 0)];
            })
            ->filter(fn ($c) => $c['product_count'] > 0)->values()->all();
    }

    /** One product, whether or not it is in stock or sold online (so a shared link still explains itself). A controlled one is found too, to say it is shop-only. */
    public function find(int $id): ?Medicine
    {
        $m = $this->query(inStockOnly: false, onlineOnly: false, withControlled: true)->where('medicines.id', $id)->first();

        // A medicine held by the catalogue-review gate does not exist for the online store (a controlled one still gets its shop-only page).
        if ($m && ! $this->controlled->isControlledMedicine($m) && $this->controlled->isBlockedOnline($m)) {
            return null;
        }

        return $m;
    }

    /** What the page of a controlled medicine may say: its name, never a price, stock, pack or way to order or request it. */
    public function presentControlled(Medicine $m): array
    {
        return [
            'id' => $m->id,
            'name' => $m->name,
            'generic_name' => $m->generic?->name ?? $m->generic_name,
            'brand' => $m->brand?->name,
            'category' => $m->category ? ['id' => $m->category->id, 'name' => $m->category->name] : null,
            'dosage_form' => $m->dosage_form,
            'strength' => $m->strength,
            'units_per_strip' => 1,
            'strips_per_box' => 1,
            'requires_prescription' => true,
            'controlled' => true,
            'store_only' => true,
            'stock_status' => 'store_only',
            'in_stock' => false,
            'low_stock' => false,
            'sold_online' => false,
            'can_order_online' => false,
            'can_request' => false,
            'price_per_unit' => null,
            'tax_rate' => '0.00',
            'packs' => [],
        ];
    }

    /** Brands / generics for the filter boxes (typed prefix, 20 at most). */
    public function lookup(string $type, string $term): array
    {
        $model = $type === 'brand' ? Brand::class : Generic::class;
        $like = str_replace(['%', '_', '\\'], '', trim($term)).'%';

        return $model::query()->where('name', 'like', $like)->orderBy('name')->limit(20)->get(['id', 'name'])
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->all();
    }

    /**
     * Alternatives for an out-of-stock product, only ones that can be bought now:
     * level 1 = same generic, strength and form; level 2 = same generic, different strength or form (flagged, `alt_level` 2).
     * Level 3 (same class) is for the pharmacist only and never shown. For prescription medicines the pharmacist confirms any substitute.
     */
    public function alternatives(Medicine $medicine): array
    {
        $levels = collect($this->pos->alternatives($medicine, 20)['levels']);
        $out = [];

        foreach ([1, 2] as $n) {
            $ids = collect($levels->firstWhere('level', $n)['items'] ?? [])->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            $this->query()->whereIn('medicines.id', $ids)->orderBy('medicines.name')->limit(6)->get()
                ->each(function (Medicine $m) use (&$out, $n) {
                    $out[] = $this->present($m) + ['alt_level' => $n];
                });
        }

        return $out;
    }

    /**
     * A catalogue medicine the shop does not sell (an unreviewed import held back by the review gate) is listed as INFORMATION ONLY: no price, no
     * pack, no stock claim, cannot be ordered or requested, and it links to its Medicine directory page. Null for everything the shop really lists.
     *
     * @return array<string,mixed>|null
     */
    private function catalogueOnly(Medicine $m): ?array
    {
        if (! $this->controlled->isBlockedOnline($m)) {
            return null;
        }
        $row = $this->present($m);
        $directory = app(MedicineDirectory::class);

        return array_merge($row, [
            'catalogue_only' => true,
            'in_stock' => false, 'low_stock' => false, 'stock_status' => 'catalogue',
            'can_order_online' => false, 'can_request' => false, 'sold_online' => false,
            'price_per_unit' => null, 'packs' => [],
            'directory' => ['id' => $m->id, 'slug' => $directory->slug($m->id, $m->name.' '.$m->strength)],
        ]);
    }

    /** @return array<string,mixed> */
    public function present(Medicine $m, bool $detail = false): array
    {
        $stock = (int) $m->stock_qty;
        $price = Money::toPaisa($m->selling_price);
        $rx = (bool) $m->requires_prescription;

        $packs = [];
        foreach ($m->saleUnitSizes() as $key => $size) {
            $packs[] = [
                'unit' => $key,
                'size' => $size,
                'price' => Money::fromPaisa($price * $size),
                'max_qty' => min(intdiv($stock, $size), self::STOCK_CAP),
            ];
        }

        $data = [
            'id' => $m->id,
            'name' => $m->name,
            'generic_name' => $m->generic?->name ?? $m->generic_name,
            'brand' => $m->brand?->name,
            'category' => $m->category ? ['id' => $m->category->id, 'name' => $m->category->name] : null,
            'dosage_form' => $m->dosage_form,
            'strength' => $m->strength,
            // the photo (null = the storefront draws the placeholder for the dosage form); never on the page of a controlled medicine
            // only an approved picture; a product page may also show a clearly labelled generic illustration when the medicine has no photo of its own
            'image' => app(MedicineImages::class)->publicData($m, Lang::normalize(app()->getLocale()), illustrations: $detail),
            'units_per_strip' => (int) $m->units_per_strip,
            'strips_per_box' => (int) $m->strips_per_box,
            'requires_prescription' => $rx,
            'controlled' => false,
            'store_only' => false,
            'in_stock' => $stock > 0,
            'low_stock' => $stock > 0 && $stock <= max(1, (int) $m->reorder_level),
            'stock_status' => $stock <= 0 ? 'out_of_stock' : ($stock <= max(1, (int) $m->reorder_level) ? 'low_stock' : 'in_stock'),
            'sold_online' => (bool) $m->is_online,
            // Ordered online only when marked for the store, in stock, and (prescription medicines) the owner switched that on.
            'can_order_online' => $stock > 0 && (bool) $m->is_online && (! $rx || $this->rxEnabled()),
            // The "Request this medicine" button (Step 2): an out-of-stock, non-controlled medicine.
            'can_request' => $stock <= 0,
            'price_per_unit' => Money::fromPaisa($price),
            'tax_rate' => $m->tax_rate,
            'packs' => $packs,
        ];

        if ($detail) {
            // Facts from the catalogue are always shown. The DESCRIPTION (generic monograph, and the brand texts that go with it) only when a Pharmacist or an
            // Admin has marked the monograph reviewed: a draft is never shown to customers.
            $data['facts'] = ['manufacturer' => $m->brand?->name, 'pack_details' => $m->pack_details];
            $desc = $m->generic_id ? app(Monographs::class)->publicFor($m, Lang::normalize(app()->getLocale())) : null;
            if ($desc) {
                $desc['short_description'] = $m->short_description;
                $desc['storage_note'] = $m->storage_note;
            }
            $data['description'] = $desc;
            $data['other_brands'] = $m->generic_id ? $this->otherBrands($m) : [];
            // The same medicine in the public Medicine directory (a link only; the directory never orders). Null when the directory is off or does not list it.
            $data['directory'] = app(MedicineDirectory::class)->isVisible($m->id)
                ? ['id' => $m->id, 'slug' => app(MedicineDirectory::class)->slug($m->id, $m->name.' '.$m->strength)]
                : null;
        }

        if ($detail && $stock <= 0) {
            $data['alternatives'] = $this->alternatives($m);
            $data['alternatives_note'] = $rx ? 'Prescription medicine: a pharmacist will confirm any substitute.' : null;
        }

        return $data;
    }

    /** Other brands of the same generic, from the catalogue (the usual visibility rules: not controlled, not held by the review gate). @return list<array<string,mixed>> */
    private function otherBrands(Medicine $m): array
    {
        return $this->query(inStockOnly: false, onlineOnly: false)
            ->where('medicines.generic_id', $m->generic_id)->where('medicines.id', '!=', $m->id)
            ->orderByRaw('CASE WHEN COALESCE(s.stock_qty, 0) > 0 THEN 0 ELSE 1 END')->orderBy('medicines.name')->limit(12)->get()
            ->map(function (Medicine $o) {
                $p = $this->present($o);

                return ['id' => $p['id'], 'name' => $p['name'], 'strength' => $p['strength'], 'dosage_form' => $p['dosage_form'], 'brand' => $p['brand'], 'packs' => $p['packs'], 'in_stock' => $p['in_stock'], 'price_per_unit' => $p['price_per_unit']];
            })->all();
    }

    /** Sellable stock (smallest units) per medicine id. */
    public function stockFor(Collection|array $medicineIds): Collection
    {
        return Batch::query()
            ->selectRaw('medicine_id, SUM(qty_available) AS qty')
            ->whereIn('medicine_id', $medicineIds)
            ->sellable()
            ->groupBy('medicine_id')
            ->pluck('qty', 'medicine_id')
            ->map(fn ($q) => (int) $q);
    }
}
