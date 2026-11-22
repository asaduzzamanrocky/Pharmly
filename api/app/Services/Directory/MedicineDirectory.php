<?php

namespace App\Services\Directory;

use App\Models\Brand;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\ControlledList;
use App\Services\Monographs;
use App\Services\PosSearchService;
use App\Services\Store\StoreCatalogue;
use App\Support\Lang;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The public Medicine directory: a read-only, information-only view of the master catalogue. It is SEPARATE from the shop, the POS and the
 * inventory: it never creates stock, a cart line or a request, never reads batches except to say "in stock or not", and returns only safe
 * public fields (no purchase price, no batch, no quantity).
 *
 * WHAT IS VISIBLE (one rule, `visible()`): an active medicine that is NOT controlled (its own flag, the Admin-managed controlled generics list)
 * and, while no official controlled list is loaded (the catalogue-review gate), not an unreviewed import, unless an Admin switched on "show the
 * unverified catalogue as information only", in which case the interim screen (international schedule names, NOT the Bangladesh list) is added.
 * Ordering and medicine requests keep using the existing gate (ControlledList::isBlockedOnline / whereVisibleOnline), unchanged.
 */
class MedicineDirectory
{
    public const PER_PAGE = 24;

    public const SITEMAP_CHUNK = 5000;

    private const TTL = 60;

    public function __construct(
        private ControlledList $controlled,
        private DirectorySettings $settings,
        private InterimScreen $screen,
        private PosSearchService $pos,
        private StoreCatalogue $shop,
    ) {}

    // ------------------------------------------------------------------ cache version

    public static function version(): string
    {
        return (string) Cache::get('directory:version', '1');
    }

    /** A catalogue, controlled-list or directory-setting change: every cached directory answer is dropped at once. */
    public static function bump(): void
    {
        Cache::forever('directory:version', (string) hrtime(true));
    }

    private function cached(string $key, callable $fn, int $ttl = self::TTL): mixed
    {
        return Cache::remember('directory:'.self::version().':'.$key, $ttl, $fn);
    }

    // ------------------------------------------------------------------ the visibility rule

    /** @return Builder<Medicine> */
    public function visible(): Builder
    {
        return $this->applyVisible(Medicine::query());
    }

    /**
     * The visibility rule applied to a query on `medicines` that someone else built (the shop list in catalogue mode uses it).
     *
     * @param  Builder<Medicine>  $q
     * @return Builder<Medicine>
     */
    public function applyVisible(Builder $q): Builder
    {
        $q->where('medicines.is_active', true);
        $this->controlled->whereNotControlled($q);

        if ($this->controlled->gateActive()) {
            if ($this->settings->interimInfoOnly()) {
                $this->screen->whereNotScreened($q);
            } else {
                $q->where('medicines.imported_unreviewed', false);
            }
        }

        return $q;
    }

    /** Is this medicine in the directory right now (switched on and allowed by the visibility rule)? Used by the shop page to link to it. */
    public function isVisible(int $medicineId): bool
    {
        return $this->settings->enabled() && $this->visible()->whereKey($medicineId)->exists();
    }

    /** @return array{visible:int,total:int,controlled:int,held_by_gate:int,held_by_screen:int} */
    public function counts(): array
    {
        $active = Medicine::query()->where('medicines.is_active', true);
        $total = (clone $active)->count();
        $controlled = $this->controlled->whereControlled(clone $active)->count();
        $visible = $this->visible()->count();
        $notControlled = $total - $controlled;
        $screen = 0;
        if ($this->controlled->gateActive() && $this->settings->interimInfoOnly()) {
            $screen = $this->screen->whereScreened($this->controlled->whereNotControlled(clone $active))->count();
        }

        return ['total' => $total, 'visible' => $visible, 'controlled' => $controlled, 'held_by_screen' => $screen, 'held_by_gate' => max(0, $notControlled - $visible - $screen)];
    }

    // ------------------------------------------------------------------ public pages' data

    /** The A-Z letters that have medicines, with counts, and the generics with the most brands. @return array<string,mixed> */
    public function home(): array
    {
        return $this->cached('home', function () {
            $letters = $this->visible()->toBase()
                ->selectRaw('UPPER(SUBSTR(medicines.name, 1, 1)) AS letter, COUNT(*) AS n')->groupBy('letter')->orderBy('letter')->pluck('n', 'letter')->all();
            $az = [];
            $other = 0;
            foreach ($letters as $l => $n) {
                if (preg_match('/^[A-Z]$/', (string) $l)) {
                    $az[] = ['letter' => $l, 'count' => (int) $n];
                } else {
                    $other += (int) $n;
                }
            }
            if ($other > 0) {
                $az[] = ['letter' => '#', 'count' => $other];
            }

            $popular = $this->visible()->toBase()->whereNotNull('medicines.generic_id')
                ->selectRaw('medicines.generic_id AS id, COUNT(*) AS n')->groupBy('medicines.generic_id')->orderByDesc('n')->limit(12)->get();
            $names = Generic::query()->whereIn('id', $popular->pluck('id'))->pluck('name', 'id');

            return [
                'letters' => $az,
                'popular_generics' => $popular->map(fn ($r) => ['id' => (int) $r->id, 'slug' => $this->slug((int) $r->id, (string) ($names[$r->id] ?? '')), 'name' => (string) ($names[$r->id] ?? ''), 'medicines' => (int) $r->n])->filter(fn ($g) => $g['name'] !== '')->values()->all(),
            ];
        }, 600);
    }

    /**
     * A page of medicines. Filters: letter (A-Z or #), q (search), form, generic_id, brand_id.
     *
     * @param  array{letter?:?string,q?:?string,form?:?string,generic_id?:?int,brand_id?:?int,page?:?int,per_page?:?int}  $f
     * @return array<string,mixed>
     */
    public function list(array $f): array
    {
        $key = 'list:'.md5(json_encode($f));

        return $this->cached($key, function () use ($f) {
            $q = $this->visible();
            $this->filters($q, $f);
            $q->with(['brand:id,name', 'generic:id,name']);

            $term = trim((string) ($f['q'] ?? ''));
            if ($term !== '') {
                $matched = $this->searchQuery(clone $q, $term);
                if ($matched->toBase()->getCountForPagination() === 0 && ($ids = $this->pos->typoIds($term))) {
                    $q->whereIn('medicines.id', $ids);
                } else {
                    $q = $matched;
                }
            }

            $page = $q->orderBy('medicines.name')->orderBy('medicines.id')->paginate(min(48, max(1, (int) ($f['per_page'] ?? self::PER_PAGE))), ['medicines.*'], 'page', max(1, (int) ($f['page'] ?? 1)));

            return $this->pageResult($page);
        });
    }

    /** As-you-type suggestions: name / generic / brand prefix. @return list<array<string,mixed>> */
    public function suggest(string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        return $this->cached('suggest:'.mb_strtolower($term), function () use ($term) {
            $q = $this->searchQuery($this->visible()->with(['brand:id,name', 'generic:id,name']), $term);
            $rows = $q->orderBy('medicines.name')->limit(8)->get();
            if ($rows->isEmpty() && ($ids = $this->pos->typoIds($term))) {
                $rows = $this->visible()->with(['brand:id,name', 'generic:id,name'])->whereIn('medicines.id', array_slice($ids, 0, 8))->orderBy('medicines.name')->get();
            }

            return $rows->map(fn (Medicine $m) => $this->row($m))->all();
        });
    }

    /** One medicine's page, or null when it is not visible (controlled, held, inactive, unknown). Never cached: a controlled item must vanish at once. @return array<string,mixed>|null */
    public function medicine(int $id, string $lang): ?array
    {
        $m = $this->visible()->with(['brand:id,name', 'generic:id,name,drug_class_id', 'generic.drugClass:id,name'])->whereKey($id)->first();
        if (! $m) {
            return null;
        }
        $lang = Lang::normalize($lang);
        $stock = $this->shop->stockFor([$m->id])[$m->id] ?? 0;
        $row = $this->row($m, $stock > 0);

        $desc = $m->generic_id ? app(Monographs::class)->publicFor($m, $lang) : null;
        if ($desc) {
            $desc['short_description'] = $m->short_description;
            $desc['storage_note'] = $m->storage_note;
        }

        $sections = $this->settings->sections();
        $out = $row + [
            'facts' => ['manufacturer' => $m->brand?->name, 'pack_details' => $m->pack_details, 'units_per_strip' => (int) $m->units_per_strip, 'strips_per_box' => (int) $m->strips_per_box, 'requires_prescription' => (bool) $m->requires_prescription, 'dgda_reg_no' => $m->dgda_reg_no],
            'drug_class' => $m->generic?->drugClass?->name,
            'description' => $sections['description'] ? $desc : null,
            'other_brands' => $sections['other_brands'] && $m->generic_id ? $this->otherBrands($m) : [],
            'alternatives' => [],
            // The directory never takes a request itself: this only says whether the Request page may be offered (the existing gate, unchanged).
            'can_request' => $stock <= 0 && ! $this->controlled->isBlockedOnline($m),
        ];
        if ($stock <= 0 && $sections['alternatives'] && ! $m->requires_prescription) {
            $out['alternatives'] = array_map(fn (array $a) => ['id' => $a['id'], 'name' => $a['name'], 'strength' => $a['strength'], 'dosage_form' => $a['dosage_form'], 'brand' => $a['brand'], 'alt_level' => $a['alt_level']], $this->shop->alternatives($m));
        }
        $out['alternatives_note'] = $stock <= 0 && $m->requires_prescription ? 'Prescription medicine: a pharmacist will confirm any substitute.' : null;

        return $out;
    }

    /** A generic's page: every visible brand, strength and form. @return array<string,mixed>|null */
    public function generic(int $id, string $lang): ?array
    {
        $generic = Generic::query()->with('drugClass:id,name')->find($id);
        if (! $generic) {
            return null;
        }
        $base = $this->visible()->where('medicines.generic_id', $id);
        $first = (clone $base)->orderBy('medicines.name')->first();
        if (! $first) {
            return null;
        }
        $rows = (clone $base)->with(['brand:id,name', 'generic:id,name'])->orderBy('medicines.name')->limit(200)->get();
        $stock = $this->shop->stockFor($rows->pluck('id'));
        $desc = app(Monographs::class)->publicFor($first, Lang::normalize($lang));

        return [
            'id' => $generic->id, 'slug' => $this->slug($generic->id, $generic->name), 'name' => $generic->name, 'drug_class' => $generic->drugClass?->name,
            'strengths' => $rows->pluck('strength')->filter()->unique()->values()->all(),
            'forms' => $rows->pluck('dosage_form')->filter()->unique()->values()->all(),
            'brand_count' => $rows->pluck('brand_id')->filter()->unique()->count(),
            'medicine_count' => (clone $base)->count(),
            'description' => $this->settings->sections()['description'] ? $desc : null,
            'medicines' => $rows->map(fn (Medicine $m) => $this->row($m, ($stock[$m->id] ?? 0) > 0))->all(),
        ];
    }

    /** Forms for the filter. @return list<string> */
    public function forms(): array
    {
        return $this->cached('forms', fn () => $this->visible()->toBase()->whereNotNull('medicines.dosage_form')->where('medicines.dosage_form', '!=', '')
            ->selectRaw('medicines.dosage_form AS f, COUNT(*) AS n')->groupBy('medicines.dosage_form')->orderByDesc('n')->limit(30)->pluck('f')->all(), 600);
    }

    /** Filter lookups: brands (manufacturers) and generics that have a visible medicine. @return list<array{id:int,name:string}> */
    public function lookup(string $type, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        return $this->cached("lookup:$type:".mb_strtolower($term), function () use ($type, $term) {
            $like = Str::of($term)->replace(['%', '_'], ['\\%', '\\_'])->toString().'%';
            $col = $type === 'brands' ? 'brand_id' : 'generic_id';
            $model = $type === 'brands' ? Brand::query() : Generic::query();

            return $model->where('name', 'like', $like)->orderBy('name')->limit(25)->get(['id', 'name'])
                ->filter(fn ($r) => $this->visible()->where("medicines.$col", $r->id)->exists())
                ->take(10)
                ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name])->values()->all();
        });
    }

    // ------------------------------------------------------------------ sitemap

    /** @return array{enabled:bool,indexable:bool,chunks:int} */
    public function sitemapInfo(): array
    {
        $indexable = $this->settings->enabled() && $this->settings->verified();
        if (! $indexable) {
            return ['enabled' => $this->settings->enabled(), 'indexable' => false, 'chunks' => 0];
        }
        $n = $this->cached('sitemap:count', fn () => $this->visible()->count(), 600);

        return ['enabled' => true, 'indexable' => true, 'chunks' => 1 + (int) ceil($n / self::SITEMAP_CHUNK)];
    }

    /** Chunk 0: the directory home, letters and generics. Chunk n >= 1: the n-th block of medicines. @return list<array{path:string}> */
    public function sitemapChunk(int $n): array
    {
        $info = $this->sitemapInfo();
        if (! $info['indexable'] || $n < 0 || $n >= $info['chunks']) {
            return [];
        }

        return $this->cached("sitemap:$n", function () use ($n) {
            if ($n === 0) {
                $paths = [['path' => '/directory']];
                foreach ($this->home()['letters'] as $l) {
                    $paths[] = ['path' => '/directory/letter/'.($l['letter'] === '#' ? 'other' : strtolower($l['letter']))];
                }
                $this->visible()->toBase()->whereNotNull('medicines.generic_id')->distinct()->orderBy('medicines.generic_id')->pluck('medicines.generic_id')->each(function ($gid) use (&$paths) {
                    $paths[] = ['path' => '/directory/generic/'.$gid];
                });

                return $paths;
            }

            return $this->visible()->orderBy('medicines.id')->forPage($n, self::SITEMAP_CHUNK)->get(['medicines.id', 'medicines.name', 'medicines.strength'])
                ->map(fn (Medicine $m) => ['path' => '/directory/medicine/'.$this->slug($m->id, $m->name.' '.$m->strength)])->all();
        }, 600);
    }

    // ------------------------------------------------------------------ helpers

    public function slug(int $id, string $text): string
    {
        $s = Str::slug($text);

        return $s === '' ? (string) $id : $id.'-'.Str::limit($s, 60, '');
    }

    /** @param Builder<Medicine> $q */
    private function filters(Builder $q, array $f): void
    {
        $letter = strtoupper(trim((string) ($f['letter'] ?? '')));
        if ($letter === '#' || $letter === 'OTHER') {
            $q->where('medicines.name', '<', 'A');
        } elseif (preg_match('/^[A-Z]$/', $letter)) {
            $q->where('medicines.name', 'like', $letter.'%');
        }
        if ($form = trim((string) ($f['form'] ?? ''))) {
            $q->where('medicines.dosage_form', $form);
        }
        if (! empty($f['generic_id'])) {
            $q->where('medicines.generic_id', (int) $f['generic_id']);
        }
        if (! empty($f['brand_id'])) {
            $q->where('medicines.brand_id', (int) $f['brand_id']);
        }
    }

    /**
     * Search by prefix (indexed): the FIRST word must start the brand name, the generic name or the brand-company name; the other words must
     * appear in the name, generic name or strength. No whole-table "contains" scan.
     *
     * @param  Builder<Medicine>  $q
     * @return Builder<Medicine>
     */
    private function searchQuery(Builder $q, string $term): Builder
    {
        $words = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $esc = fn (string $w) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w);
        $first = $esc((string) array_shift($words)).'%';

        $q->where(function ($w) use ($first) {
            $w->where('medicines.name', 'like', $first)
                ->orWhere('medicines.generic_name', 'like', $first)
                ->orWhereIn('medicines.brand_id', Brand::query()->select('id')->where('name', 'like', $first));
        });
        foreach (array_slice($words, 0, 3) as $word) {
            $like = '%'.$esc($word).'%';
            $q->where(fn ($w) => $w->where('medicines.name', 'like', $like)->orWhere('medicines.generic_name', 'like', $like)->orWhere('medicines.strength', 'like', $like));
        }

        return $q;
    }

    /** @param  LengthAwarePaginator<int,Medicine>  $page @return array<string,mixed> */
    private function pageResult(LengthAwarePaginator $page): array
    {
        $stock = $this->shop->stockFor(collect($page->items())->pluck('id'));

        return [
            'data' => collect($page->items())->map(fn (Medicine $m) => $this->row($m, ($stock[$m->id] ?? 0) > 0))->all(),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage(),
        ];
    }

    /**
     * The safe public fields of one medicine. `in_stock` is a plain yes / no (never a quantity); `in_shop` says the shop page exists (same rule
     * as the shop's own list). The catalogue price (MRP per tablet, strip, box) appears only when an Admin switched prices on.
     *
     * @return array<string,mixed>
     */
    private function row(Medicine $m, ?bool $inStock = null): array
    {
        $inStock ??= (($this->shop->stockFor([$m->id])[$m->id] ?? 0) > 0);
        $row = [
            'id' => $m->id,
            'slug' => $this->slug($m->id, $m->name.' '.$m->strength),
            'name' => $m->name,
            'generic' => $m->generic ? ['id' => $m->generic->id, 'slug' => $this->slug($m->generic->id, $m->generic->name), 'name' => $m->generic->name] : ($m->generic_name ? ['id' => null, 'slug' => null, 'name' => $m->generic_name] : null),
            'strength' => $m->strength,
            'dosage_form' => $m->dosage_form,
            'manufacturer' => $m->brand?->name,
            'pack' => $m->pack_details,
            'in_stock' => $inStock,
            // The shop lists it (and the shop page handles ordering and the gate); the directory itself never orders.
            'in_shop' => $inStock && ! $this->controlled->isBlockedOnline($m),
        ];
        if ($this->settings->showPrices() && (float) $m->mrp > 0) {
            $unit = (float) $m->mrp;
            $row['price'] = ['per_unit' => number_format($unit, 2, '.', ''), 'per_strip' => (int) $m->units_per_strip > 1 ? number_format($unit * (int) $m->units_per_strip, 2, '.', '') : null, 'note' => 'Catalogue price (MRP). The pharmacy confirms the price.'];
        }

        return $row;
    }

    /** @return list<array<string,mixed>> */
    private function otherBrands(Medicine $m): array
    {
        return $this->visible()->with(['brand:id,name', 'generic:id,name'])->where('medicines.generic_id', $m->generic_id)->where('medicines.id', '!=', $m->id)
            ->orderBy('medicines.name')->limit(12)->get()
            ->map(fn (Medicine $o) => ['id' => $o->id, 'slug' => $this->slug($o->id, $o->name.' '.$o->strength), 'name' => $o->name, 'strength' => $o->strength, 'dosage_form' => $o->dosage_form, 'manufacturer' => $o->brand?->name])->all();
    }
}
