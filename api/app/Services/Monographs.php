<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Generic;
use App\Models\GenericMonograph;
use App\Models\Medicine;
use App\Models\User;
use App\Support\SafeHtml;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Drug-reference texts per generic. Written by a Pharmacist or an Admin (or drafted from public-domain US FDA labels, see OpenFdaImporter), marked
 * reviewed by a Pharmacist or an Admin. The storefront shows these texts only when reviewed; any later edit makes them a draft again.
 */
class Monographs
{
    /** Section key => English title. The order is the order on the page. */
    public const SECTIONS = [
        'overview' => 'Overview',
        'indications' => 'Indications',
        'dosage' => 'Dosage and administration',
        'contraindications' => 'Contraindications',
        'warnings' => 'Warnings and precautions',
        'side_effects' => 'Side effects',
        'interactions' => 'Drug interactions',
        'pregnancy' => 'Pregnancy and lactation',
        'overdose' => 'Overdose',
        'storage' => 'Storage',
    ];

    public const MAX_HTML = 30000;

    public function __construct(private AuditLogger $audit) {}

    /** @return array<string,array{en:string,bn:string}> */
    public function emptySections(): array
    {
        return array_map(fn () => ['en' => '', 'bn' => ''], self::SECTIONS);
    }

    public function forGeneric(Generic $g): ?GenericMonograph
    {
        return GenericMonograph::where('generic_id', $g->id)->first();
    }

    /**
     * Saves the texts of a generic (creating the monograph when there is none). Texts are cleaned (paragraph, heading, bold, italic, list, link).
     * A real change of any text makes the monograph a draft again and clears the review. The audit entry names the sections that changed, never the text.
     *
     * @param  array<string,mixed>  $sections  [key => ['en' => html, 'bn' => html]] (keys left out stay as they are)
     * @param  array<string,mixed>  $meta  source, source_url, retrieved_at, licence_note, notice
     */
    public function save(Generic $g, array $sections, array $meta, User $by, bool $imported = false): GenericMonograph
    {
        return DB::transaction(function () use ($g, $sections, $meta, $by, $imported) {
            $m = $this->forGeneric($g) ?? new GenericMonograph(['generic_id' => $g->id, 'sections' => $this->emptySections(), 'status' => 'draft']);
            $old = array_replace_recursive($this->emptySections(), (array) $m->sections);
            $new = $old;
            foreach (self::SECTIONS as $key => $_) {
                foreach (['en', 'bn'] as $lang) {
                    if (isset($sections[$key]) && array_key_exists($lang, (array) $sections[$key])) {
                        $new[$key][$lang] = SafeHtml::clean((string) $sections[$key][$lang], self::MAX_HTML);
                    }
                }
            }
            $changed = [];
            foreach (self::SECTIONS as $key => $_) {
                foreach (['en', 'bn'] as $lang) {
                    if ($new[$key][$lang] !== $old[$key][$lang]) {
                        $changed[] = "$key.$lang";
                    }
                }
            }

            $m->sections = $new;
            foreach (['source', 'source_url', 'retrieved_at', 'licence_note', 'notice'] as $f) {
                if (array_key_exists($f, $meta)) {
                    $m->{$f} = $meta[$f] === '' ? null : $meta[$f];
                }
            }
            $isNew = ! $m->exists;
            if ($changed || $isNew) {
                $m->status = 'draft';                      // any edit sends it back to review
                $m->reviewed_by = null;
                $m->reviewed_at = null;
                $m->edited_by = $by->id;
                $m->edited_at = now();
            }
            $m->save();

            if ($changed || $isNew) {
                $this->audit->record($imported ? 'monograph.drafted' : 'monograph.edited', $by, $m, "Monograph of {$g->name} ".($imported ? 'drafted from '.($m->source ?? 'a source') : 'edited'), ['generic_id' => $g->id, 'sections' => $changed, 'source' => $m->source]);
            }

            return $m->fresh();
        });
    }

    /** A Pharmacist or an Admin says the text has been read and is right for this shop. A monograph with no English text cannot be reviewed. */
    public function review(GenericMonograph $m, User $by): GenericMonograph
    {
        $sections = (array) $m->sections;
        $hasText = collect(self::SECTIONS)->keys()->contains(fn ($k) => trim(strip_tags((string) ($sections[$k]['en'] ?? ''))) !== '');
        if (! $hasText) {
            throw ValidationException::withMessages(['status' => __('Write at least one English section before marking this as reviewed.')]);
        }
        $m->update(['status' => 'reviewed', 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
        $this->audit->record('monograph.reviewed', $by, $m, "Monograph of {$m->generic->name} marked as reviewed", ['generic_id' => $m->generic_id]);

        return $m->fresh();
    }

    /** @param  list<int>  $genericIds @return array{reviewed:int,skipped:int} */
    public function bulkReview(array $genericIds, User $by): array
    {
        $done = 0;
        $skipped = 0;
        foreach (GenericMonograph::with('generic')->whereIn('generic_id', $genericIds)->get() as $m) {
            if ($m->isReviewed()) {
                $skipped++;

                continue;
            }
            try {
                $this->review($m, $by);
                $done++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return ['reviewed' => $done, 'skipped' => $skipped + (count($genericIds) - $done - $skipped > 0 ? count($genericIds) - $done - $skipped : 0)];
    }

    // ---------------------------------------------------------------- combination generics

    /** Links "A + B + C" to the generics named A, B and C (only those that exist). @return list<Generic> */
    public function syncComponents(Generic $g): array
    {
        if (! str_contains($g->name, '+')) {
            return [];
        }
        $parts = array_values(array_filter(array_map(fn ($p) => $this->clean($p), explode('+', $g->name))));
        $found = [];
        foreach ($parts as $part) {
            $c = Generic::query()->where('id', '!=', $g->id)->get()->first(fn (Generic $x) => $this->clean($x->name) === $part);
            if ($c) {
                $found[$c->id] = $c;
            }
        }
        DB::table('generic_components')->where('generic_id', $g->id)->delete();
        foreach ($found as $c) {
            DB::table('generic_components')->insert(['generic_id' => $g->id, 'component_id' => $c->id]);
        }

        return array_values($found);
    }

    /** @return list<Generic> */
    public function components(Generic $g): array
    {
        if (! str_contains($g->name, '+')) {
            return [];
        }
        $ids = DB::table('generic_components')->where('generic_id', $g->id)->pluck('component_id')->all();

        return $ids ? Generic::whereIn('id', $ids)->orderBy('name')->get()->all() : $this->syncComponents($g);
    }

    private function clean(string $name): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim(preg_replace('/\b\d+(\.\d+)?\s*(mg|mcg|g|ml|iu)\b/i', '', $name) ?? $name))) ?? '';
    }

    // ---------------------------------------------------------------- what visitors may read

    /**
     * The REVIEWED description of a medicine's generic, in the visitor's language (English where Bangla is empty), or null. A combination generic uses
     * its own reviewed text when there is one, otherwise the reviewed texts of its components. A draft is never returned.
     *
     * @return array{generic:string,notice:?string,source:?string,sections:list<array{key:string,title:string,html:string}>,components:list<array<string,mixed>>}|null
     */
    public function publicFor(Medicine $m, string $lang): ?array
    {
        $g = $m->relationLoaded('generic') ? $m->generic : $m->generic()->first();
        if (! $g) {
            return null;
        }
        $own = $this->forGeneric($g);
        if ($own && $own->isReviewed()) {
            return $this->present($g, $own, $lang) + ['components' => []];
        }
        $parts = [];
        foreach ($this->components($g) as $c) {
            $cm = $this->forGeneric($c);
            if ($cm && $cm->isReviewed()) {
                $parts[] = $this->present($c, $cm, $lang);
            }
        }

        return $parts ? ['generic' => $g->name, 'notice' => $parts[0]['notice'], 'source' => null, 'sections' => [], 'components' => $parts] : null;
    }

    /** @return array{generic:string,notice:?string,source:?string,sections:list<array{key:string,title:string,html:string}>} */
    private function present(Generic $g, GenericMonograph $m, string $lang): array
    {
        $sections = [];
        foreach (self::SECTIONS as $key => $title) {
            $en = (string) (($m->sections[$key]['en'] ?? ''));
            $bn = (string) (($m->sections[$key]['bn'] ?? ''));
            $html = $lang === 'bn' && trim(strip_tags($bn)) !== '' ? $bn : $en;
            if (trim(strip_tags($html)) !== '') {
                $sections[] = ['key' => $key, 'title' => $title, 'html' => SafeHtml::clean($html, self::MAX_HTML)];     // cleaned again on output
            }
        }

        return ['generic' => $g->name, 'notice' => $m->notice, 'source' => $m->source, 'sections' => $sections];
    }

    // ---------------------------------------------------------------- the review queue

    /**
     * Generics with their monograph state. Filters: status (none | draft | reviewed), q (name), priority (only generics that still have no REVIEWED
     * monograph, best-selling and stocked first).
     *
     * @param  array{status?:?string,q?:?string,priority?:?bool,per_page?:int}  $f
     */
    public function queue(array $f): LengthAwarePaginator
    {
        $since = now()->subDays(90);
        $sales = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->where('sales.status', 'completed')->where('sales.created_at', '>=', $since)->whereNotNull('medicines.generic_id')
            ->groupBy('medicines.generic_id')->selectRaw('medicines.generic_id AS gid, COUNT(DISTINCT sales.id) AS sold');
        $stocked = Batch::query()->join('medicines', 'medicines.id', '=', 'batches.medicine_id')->sellable()->whereNotNull('medicines.generic_id')
            ->groupBy('medicines.generic_id')->selectRaw('medicines.generic_id AS gid, SUM(batches.qty_available) AS qty');

        $q = Generic::query()
            ->leftJoin('generic_monographs as gm', 'gm.generic_id', '=', 'generics.id')
            ->leftJoin('users as eu', 'eu.id', '=', 'gm.edited_by')
            ->leftJoin('users as ru', 'ru.id', '=', 'gm.reviewed_by')
            ->leftJoinSub($sales, 'sl', 'sl.gid', '=', 'generics.id')
            ->leftJoinSub($stocked, 'st', 'st.gid', '=', 'generics.id')
            ->whereExists(fn ($e) => $e->select(DB::raw(1))->from('medicines')->whereColumn('medicines.generic_id', 'generics.id')->where('medicines.is_active', true))
            ->select('generics.id', 'generics.name', 'gm.status', 'gm.source', 'gm.retrieved_at', 'gm.edited_at', 'gm.reviewed_at', 'eu.name as edited_by', 'ru.name as reviewed_by',
                DB::raw('COALESCE(sl.sold, 0) AS sold'), DB::raw('COALESCE(st.qty, 0) AS stock_qty'),
                DB::raw('(SELECT COUNT(*) FROM medicines WHERE medicines.generic_id = generics.id AND medicines.is_active = 1) AS brands'));

        match ($f['status'] ?? null) {
            'none' => $q->whereNull('gm.id'),
            'draft' => $q->where('gm.status', 'draft'),
            'reviewed' => $q->where('gm.status', 'reviewed'),
            default => null,
        };
        if (! empty($f['priority'])) {
            $q->where(fn ($w) => $w->whereNull('gm.id')->orWhere('gm.status', '!=', 'reviewed'))->orderByDesc('sold')->orderByDesc('stock_qty');
        }
        if ($term = trim((string) ($f['q'] ?? ''))) {
            $q->where('generics.name', 'like', '%'.str_replace(['%', '_', '\\'], '', $term).'%');
        }

        return $q->orderBy('generics.name')->paginate((int) ($f['per_page'] ?? 20))->withQueryString();
    }

    /** Share of stocked (sellable) medicines whose generic has a reviewed monograph, for the go-live check. @return array{stocked:int,reviewed:int,percent:int} */
    public function coverage(): array
    {
        $ids = Batch::query()->sellable()->distinct()->pluck('medicine_id');
        if ($ids->isEmpty()) {
            return ['stocked' => 0, 'reviewed' => 0, 'percent' => 100];
        }
        $total = $ids->count();
        $reviewed = Medicine::query()->whereIn('id', $ids)->whereIn('generic_id', GenericMonograph::where('status', 'reviewed')->pluck('generic_id'))->count();

        return ['stocked' => $total, 'reviewed' => $reviewed, 'percent' => (int) round($reviewed * 100 / $total)];
    }
}
