<?php

namespace App\Services\Store;

use App\Models\Batch;
use App\Models\Category;
use App\Models\Medicine;
use App\Services\BusinessSettings;
use App\Services\PosSearchService;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the online store may show. A medicine is listed only when it is active, marked
 * is_online, not controlled, and has sellable stock (calculated from batches, never a flag).
 */
class StoreCatalogue
{
    /** Stock numbers are capped so the store never reveals exact shelf quantities. */
    public const STOCK_CAP = 100;

    public function __construct(private PosSearchService $pos, private BusinessSettings $settings) {}

    public function rxEnabled(): bool
    {
        return $this->settings->all()['online_rx_enabled'] === '1';
    }

    /** Medicines + their sellable stock (sum of unexpired batches). */
    private function query(bool $inStockOnly = true): Builder
    {
        $stock = Batch::query()
            ->selectRaw('medicine_id, SUM(qty_available) AS stock_qty')
            ->sellable()
            ->groupBy('medicine_id');

        $q = Medicine::query()
            ->with(['brand:id,name', 'category:id,name', 'generic:id,name'])
            ->select('medicines.*', DB::raw('COALESCE(s.stock_qty, 0) AS stock_qty'))
            ->where('medicines.is_active', true)
            ->where('medicines.is_online', true)
            ->where('medicines.is_controlled', false);

        return $inStockOnly
            ? $q->joinSub($stock, 's', 's.medicine_id', '=', 'medicines.id')
            : $q->leftJoinSub($stock, 's', 's.medicine_id', '=', 'medicines.id');
    }

    /**
     * @param  array{search?:?string,category_id?:?int,rx?:?string}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $q = $this->query();

        if ($category = $filters['category_id'] ?? null) {
            $ids = Category::where('id', $category)->orWhere('parent_id', $category)->pluck('id');
            $q->whereIn('medicines.category_id', $ids);
        }

        if (($filters['rx'] ?? null) === 'only') {
            $q->where('medicines.requires_prescription', true);
        } elseif (($filters['rx'] ?? null) === 'none') {
            $q->where('medicines.requires_prescription', false);
        }

        if ($term = trim($filters['search'] ?? '')) {
            foreach (preg_split('/\s+/', $term) as $word) {
                $like = '%'.str_replace(['%', '_', '\\'], '', $word).'%';
                $q->where(fn (Builder $w) => $w->where('medicines.name', 'like', $like)
                    ->orWhere('medicines.generic_name', 'like', $like)
                    ->orWhere('medicines.strength', 'like', $like)
                    ->orWhereIn('medicines.generic_id', fn ($g) => $g->select('id')->from('generics')->where('name', 'like', $like))
                    ->orWhereIn('medicines.brand_id', fn ($b) => $b->select('id')->from('brands')->where('name', 'like', $like)));
            }
        }

        $page = $q->orderBy('medicines.name')->paginate($perPage)->withQueryString();
        $page->getCollection()->transform(fn (Medicine $m) => $this->present($m));

        return $page;
    }

    /** Newest stocked products for the home page. */
    public function featured(int $limit = 8): array
    {
        return $this->query()->orderByDesc('medicines.id')->limit($limit)->get()
            ->map(fn (Medicine $m) => $this->present($m))->all();
    }

    /** Top-level categories that have at least one product on sale (with the count). */
    public function categories(): array
    {
        $counts = $this->query()->reorder()->get(['medicines.category_id'])->countBy('category_id');
        $categories = Category::orderBy('name')->get(['id', 'name', 'parent_id']);

        // A parent shows the count of itself plus its children.
        return $categories->filter(fn ($c) => $c->parent_id === null)
            ->map(function (Category $c) use ($categories, $counts) {
                $ids = $categories->where('parent_id', $c->id)->pluck('id')->push($c->id);

                return ['id' => $c->id, 'name' => $c->name, 'product_count' => (int) $ids->sum(fn ($id) => $counts[$id] ?? 0)];
            })
            ->filter(fn ($c) => $c['product_count'] > 0)->values()->all();
    }

    /** One product, whether or not it is in stock (so a shared link still explains itself). */
    public function find(int $id): ?Medicine
    {
        return $this->query(inStockOnly: false)->where('medicines.id', $id)->first();
    }

    /**
     * Level-1 alternatives (same generic, strength and form) for an out-of-stock product.
     * For prescription medicines the pharmacist must confirm any substitute.
     */
    public function alternatives(Medicine $medicine): array
    {
        $levels = $this->pos->alternatives($medicine, 20)['levels'];
        $ids = collect($levels[0]['items'] ?? [])->pluck('id');

        if ($ids->isEmpty()) {
            return [];
        }

        return $this->query()->whereIn('medicines.id', $ids)->orderBy('medicines.name')->limit(6)->get()
            ->map(fn (Medicine $m) => $this->present($m))->all();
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
            'units_per_strip' => (int) $m->units_per_strip,
            'strips_per_box' => (int) $m->strips_per_box,
            'requires_prescription' => $rx,
            'in_stock' => $stock > 0,
            'low_stock' => $stock > 0 && $stock <= max(1, (int) $m->reorder_level),
            // Prescription medicines can be ordered only when the owner has switched that on.
            'can_order_online' => $stock > 0 && (! $rx || $this->rxEnabled()),
            'price_per_unit' => Money::fromPaisa($price),
            'tax_rate' => $m->tax_rate,
            'packs' => $packs,
        ];

        if ($detail && $stock <= 0) {
            $data['alternatives'] = $this->alternatives($m);
            $data['alternatives_note'] = $rx ? 'Prescription medicine: a pharmacist will confirm any substitute.' : null;
        }

        return $data;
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
