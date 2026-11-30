<?php

namespace App\Services\Images;

use App\Models\Batch;
use App\Models\Generic;
use App\Models\ImageImportBatch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ControlledList;
use App\Services\Directory\InterimScreen;
use App\Services\MedicineImages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The open-licence bulk fetch (images:fetch-open and the Admin button). It asks the official Wikimedia Commons API (and DailyMed only when
 * the owner has recorded a legal clearance) about the generics of active, non-controlled medicines, keeps only allowlisted licences and
 * strict matches, and stores what it keeps as PENDING: nothing is ever approved automatically. Without apply it only reports. A picture
 * already fetched (by its source address, whatever its state) or a copy of one we have (by perceptual hash) is skipped, so a stopped run can
 * simply be run again.
 */
class OpenImageFetcher
{
    public const MAX_ERRORS_IN_A_ROW = 3;

    public const CSV = ['source', 'generic', 'matched_medicine', 'title', 'licence', 'confidence', 'result', 'reason', 'source_url'];

    public function __construct(
        private WikimediaCommonsSource $commons,
        private DailyMedSource $dailymed,
        private OpenImageMatcher $matcher,
        private LicencePolicy $licences,
        private ImageSettings $settings,
        private MedicineImages $images,
        private ControlledList $controlled,
        private InterimScreen $screen,
        private OpenImageHttp $http,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{apply?:bool,generic_ids?:list<int>|null,limit?:int,sources?:list<string>}  $options
     */
    public function run(array $options, ?User $by): ImageImportBatch
    {
        $apply = (bool) ($options['apply'] ?? false);
        $limit = max(1, min((int) config('images.fetch.max_generics_cli'), (int) ($options['limit'] ?? 10)));
        $sources = array_values(array_intersect($options['sources'] ?? ['wikimedia_commons', 'dailymed'], ['wikimedia_commons', 'dailymed']));
        if (! $sources) {
            throw ValidationException::withMessages(['sources' => 'Choose wikimedia_commons and / or dailymed.']);
        }
        try {
            $this->http->userAgent();           // refuses before anything is sent when no contact is set
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['contact' => $e->getMessage()]);
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $rows = [];
        $notes = [];
        if (in_array('dailymed', $sources, true) && ! $this->settings->dailymedCleared()) {
            $sources = array_values(array_diff($sources, ['dailymed']));
            $notes[] = 'DailyMed was not asked: its pictures carry no licence statement (the labels come from drug companies), so their licence counts as unknown and is refused. An Admin can record a legal clearance in Picture review settings.';
        }

        $seen = [];
        $hashes = MedicineImage::query()->whereNotNull('perceptual_hash')->pluck('perceptual_hash')->all();
        $errors = 0;
        $stopped = false;
        $generics = $this->generics($options['generic_ids'] ?? null, $limit);
        // the batch exists first so every stored picture carries it (and the whole run can be undone)
        $batch = ImageImportBatch::create(['kind' => 'fetch', 'status' => $apply ? 'applied' : 'preview', 'source_name' => 'open licence fetch', 'created_by' => $by?->id]);

        foreach ($generics as $generic) {
            if ($stopped) {
                break;
            }
            $medicines = $this->medicinesOf($generic);
            foreach ($this->queries($generic, $medicines, $sources) as [$source, $terms]) {
                try {
                    $found = $source === 'dailymed' ? $this->dailymed->search($terms) : $this->commons->search($terms);
                    $errors = 0;
                } catch (Throwable $e) {
                    report($e);
                    $rows[] = $this->row($source, $generic, null, $terms, '', null, 'error', mb_substr($e->getMessage(), 0, 200), '');
                    if (++$errors >= self::MAX_ERRORS_IN_A_ROW) {
                        $notes[] = 'Stopped after '.self::MAX_ERRORS_IN_A_ROW.' errors in a row. Run again later: what was already stored is skipped.';
                        $stopped = true;
                        break;
                    }

                    continue;
                }
                foreach ($found as $candidate) {
                    $key = $candidate['page_url'];
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $rows[] = $this->consider($candidate, $generic, $medicines, $apply, $hashes, $batch, $by);
                }
            }
        }

        return $this->finish($batch, $rows, $notes, $apply, $by, $generics->count(), $sources);
    }

    /** @return Collection<int,Generic> single-ingredient generics of active, non-controlled medicines; the stocked ones first */
    private function generics(?array $ids, int $limit): Collection
    {
        $medicines = $this->controlled->whereNotControlled(Medicine::query()->where('medicines.is_active', true)->whereNotNull('medicines.generic_id'));
        $stocked = (clone $medicines)->whereExists(fn ($q) => $q->selectRaw('1')->from('batches')->whereColumn('batches.medicine_id', 'medicines.id')->where('batches.qty_available', '>', 0)->whereDate('batches.expiry_date', '>=', Batch::today()))
            ->distinct()->pluck('medicines.generic_id')->all();
        $all = $medicines->distinct()->pluck('medicines.generic_id')->all();

        return Generic::query()->whereIn('id', $ids ? array_intersect($ids, $all) : $all)->where('name', 'not like', '%+%')->orderBy('name')->get()
            ->reject(fn (Generic $g) => $this->controlled->hasGeneric($g->name) || $this->screen->matches($g->name) || in_array($g->id, $this->controlled->genericIds(), true))
            ->sortBy(fn (Generic $g) => in_array($g->id, $stocked, false) ? 0 : 1, SORT_NUMERIC)->take($limit)->values();
    }

    private function medicinesOf(Generic $g): Collection
    {
        return $this->controlled->whereNotControlled(Medicine::query()->where('medicines.is_active', true)->where('medicines.generic_id', $g->id))
            ->limit(500)->get(['medicines.id', 'medicines.name', 'medicines.strength', 'medicines.dosage_form', 'medicines.generic_id']);
    }

    /** @return list<array{0:string,1:string}> */
    private function queries(Generic $g, Collection $medicines, array $sources): array
    {
        $out = [];
        if (in_array('wikimedia_commons', $sources, true)) {
            $form = $medicines->countBy(fn ($m) => DosageForm::kind($m->dosage_form))->sortDesc()->keys()->first(fn ($k) => $k !== 'other');
            $out[] = ['wikimedia_commons', trim($g->name.' '.($form ?? ''))];
            $stocked = Batch::query()->sellable()->whereIn('medicine_id', $medicines->pluck('id'))->pluck('medicine_id')->unique();
            foreach ($medicines->whereIn('id', $stocked)->unique(fn ($m) => mb_strtolower($m->name.' '.$m->strength))->take(2) as $m) {
                $out[] = ['wikimedia_commons', trim($m->name.' '.$m->strength)];
            }
        }
        if (in_array('dailymed', $sources, true)) {
            $out[] = ['dailymed', $g->name];
        }

        return $out;
    }

    /** @param  array<int,string>  $hashes */
    private function consider(array $c, Generic $g, Collection $medicines, bool $apply, array &$hashes, ImageImportBatch $batch, ?User $by): array
    {
        $reject = fn (string $reason, ?string $licence = null) => $this->row($c['source'], $g, null, $c['title'], $licence ?? $c['licence_name'], null, 'rejected', $reason, $c['page_url']);

        if (MedicineImage::query()->where('source_url', mb_substr($c['page_url'], 0, 500))->exists()) {
            return $this->row($c['source'], $g, null, $c['title'], $c['licence_name'], null, 'skipped', 'already fetched before', $c['page_url']);
        }
        if (! in_array($c['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $reject('not a JPEG, PNG or WebP picture');
        }
        if ($c['source'] === 'dailymed') {
            // Only reached when the owner recorded a clearance.
            $licence = ['code' => null, 'name' => 'DailyMed (owner clearance)', 'attribution' => false];
        } else {
            $licence = $this->licences->fromCode($c['licence_code'], $c['licence_name']);
            if (! $licence['ok']) {
                return $reject($licence['reason']);
            }
        }
        if ($licence['attribution'] && $c['author'] === '') {
            return $reject('the licence needs attribution but no author is given', $licence['name']);
        }

        $match = $this->matcher->evaluate($c['text'], $g, $medicines);
        if (! $match['ok']) {
            return $reject($match['reason'], $licence['name']);
        }
        if ($c['source'] === 'dailymed') {
            $match['medicine_id'] = null;           // a US product is never linked to a brand
        }
        $medicine = $match['medicine_id'] ? $medicines->firstWhere('id', $match['medicine_id']) : null;
        $note = $match['note'];
        if ($c['source'] === 'dailymed') {
            $note = 'Illustrative, US product. '.$note;
        }
        if (str_contains(mb_strtolower($c['restrictions']), 'trademark')) {
            $note .= '. The source says the picture shows a trademark';
        }
        $result = $this->row($c['source'], $g, $medicine, $c['title'], $licence['name'], $match['confidence'], 'would keep', $note, $c['page_url']);
        if (! $apply) {
            return $result;
        }

        try {
            $bytes = $this->http->download($c['download_url'], $c['download_hosts']);
            $processed = $this->images->process($bytes, null, (int) config('images.zip.min_side'), modern: true);
        } catch (ValidationException $e) {
            return $reject((string) collect($e->errors())->flatten()->first(), $licence['name']);
        } catch (Throwable $e) {
            report($e);

            return ['result' => 'error', 'reason' => mb_substr($e->getMessage(), 0, 200)] + $result;
        }
        $hash = PerceptualHash::of($processed['variants'][max(array_keys($processed['variants']))]);
        if ($hash !== null && PerceptualHash::findSame($hash, $hashes)) {
            return ['result' => 'skipped', 'reason' => 'a copy of a picture we already have'] + $result;
        }
        $this->images->addCandidate([
            'medicine_id' => $medicine?->id,
            'generic_id' => $medicine ? null : $g->id,
            'source' => $c['source'],
            'source_url' => mb_substr($c['page_url'], 0, 500),
            'author' => $c['author'] !== '' ? $c['author'] : null,
            'licence_code' => $licence['code'],
            'licence_name' => mb_substr($licence['name'], 0, 100),
            'licence_url' => $c['licence_url'] ? mb_substr($c['licence_url'], 0, 300) : null,
            'attribution_text' => $c['source'] === 'dailymed' ? 'Source: DailyMed, U.S. National Library of Medicine (US product)'
                : mb_substr(($c['author'] !== '' ? $c['author'].', ' : '').$licence['name'].', via Wikimedia Commons (resized)', 0, 500),
            'confidence' => $match['confidence'],
            'match_note' => mb_substr($note.' | '.$c['title'], 0, 500),
            'match_form' => $medicine ? null : $match['form'],
            'match_strength' => $medicine ? null : $match['strength'],
            'alt_en' => mb_substr(trim(($medicine ? $medicine->name.' '.$medicine->strength : $g->name.' '.($match['form'] ?? ''))), 0, 200),
            'uploaded_by' => $by?->id,
            'batch_id' => $batch->id,
        ], $processed, $bytes);
        $hashes[] = $hash;

        return ['result' => 'kept'] + $result;
    }

    /** @return array<string,string> */
    private function row(string $source, Generic $g, ?Medicine $m, string $title, string $licence, ?string $confidence, string $result, string $reason, string $url): array
    {
        return [
            'source' => $source, 'generic' => $g->name, 'matched_medicine' => $m ? trim("{$m->name} {$m->strength}") : '', 'title' => mb_substr($title, 0, 200),
            'licence' => $licence, 'confidence' => (string) $confidence, 'result' => $result, 'reason' => $reason, 'source_url' => $url,
        ];
    }

    private function finish(ImageImportBatch $batch, array $rows, array $notes, bool $apply, ?User $by, int $generics, array $sources): ImageImportBatch
    {
        $all = collect($rows);
        $kept = $all->whereIn('result', ['kept', 'would keep']);
        $counts = [
            'generics' => $generics,
            'fetched' => $all->where('result', '!=', 'error')->count(),
            'kept' => $all->where('result', 'kept')->count(),
            'would_keep' => $all->where('result', 'would keep')->count(),
            'rejected' => $all->where('result', 'rejected')->count(),
            'skipped' => $all->where('result', 'skipped')->count(),
            'errors' => $all->where('result', 'error')->count(),
            'by_licence' => $kept->countBy('licence')->all(),
            'by_confidence' => $kept->countBy('confidence')->all(),
            'rejected_reasons' => $all->where('result', 'rejected')->countBy('reason')->sortDesc()->take(20)->all(),
            'notes' => $notes,
        ];

        $batch->fill([
            'source_name' => implode(', ', $sources) ?: 'none',
            'licence_note' => 'Allowlist: public domain, CC0'.($this->settings->allowCcBy() ? ', CC BY' : '').($this->settings->allowCcBySa() ? ', CC BY-SA' : ''),
            'report' => array_slice($rows, 0, 1000), 'counts' => $counts, 'applied_at' => $apply ? now() : null,
        ])->save();
        $path = MedicineImages::DIR.'/reports/open-fetch-'.now()->format('Ymd-His').'-'.$batch->id.'.csv';
        Storage::disk('local')->put($path, self::csv($rows));
        $batch->forceFill(['report_path' => $path])->save();

        $this->audit->record('medicine_image.fetch', $by, null, 'Open-licence picture fetch'.($apply ? '' : ' (dry run)').": {$counts['kept']} stored, {$counts['rejected']} refused, {$counts['skipped']} skipped",
            ['apply' => $apply, 'batch_id' => $batch->id, 'sources' => $sources] + array_intersect_key($counts, array_flip(['generics', 'fetched', 'kept', 'would_keep', 'rejected', 'skipped', 'errors'])));

        return $batch;
    }

    /** CSV for a spreadsheet; a value that a spreadsheet would run as a formula is quoted with an apostrophe. */
    public static function csv(array $rows): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, self::CSV, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($h, array_map(function ($k) use ($row) {
                $v = (string) ($row[$k] ?? '');

                return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            }, self::CSV), ',', '"', '');
        }
        rewind($h);

        return (string) stream_get_contents($h);
    }
}
