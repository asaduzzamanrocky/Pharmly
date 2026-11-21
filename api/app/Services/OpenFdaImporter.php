<?php

namespace App\Services;

use App\Models\Generic;
use App\Models\GenericMonograph;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Drafts generic monographs from the free, public-domain US FDA drug label data (openFDA, drug/label). Run by an Admin or Pharmacist (command or admin
 * button), never by the storefront or the POS. Dry run first: nothing is saved without apply. Every draft is stored with its source, the date, the
 * licence note and a notice that US labels can differ from Bangladesh practice; status is always "draft". Texts are copied as the label has them
 * (only escaped and split into paragraphs): nothing is translated or paraphrased. A monograph a person has edited or reviewed is never overwritten.
 */
class OpenFdaImporter
{
    public const NOTICE = 'Drafted automatically from US FDA drug labels (openFDA). US doses, dosage forms and brands can differ from Bangladesh practice. A pharmacist must read and correct this text before it is shown to customers. Data provided by the U.S. Food and Drug Administration (https://open.fda.gov). The drug labeling has been reformatted but its content has neither been altered nor verified by FDA. Do not rely on it to make decisions regarding medical care.';

    public const LICENCE = 'openFDA data is public domain (CC0 1.0 Universal dedication, https://open.fda.gov/terms/). Attribution is requested and given in the notice.';

    /** Label field (first one that has text, or all of them for warnings) => our section. */
    private const MAP = [
        'overview' => ['description', 'purpose'],
        'indications' => ['indications_and_usage'],
        'dosage' => ['dosage_and_administration'],
        'contraindications' => ['contraindications'],
        'warnings' => ['boxed_warning', 'warnings_and_cautions', 'warnings', 'precautions'],
        'side_effects' => ['adverse_reactions'],
        'interactions' => ['drug_interactions'],
        'pregnancy' => ['pregnancy', 'nursing_mothers', 'lactation'],
        'overdose' => ['overdosage'],
        'storage' => ['storage_and_handling'],
    ];

    private const MAX_CHARS = 8000;

    public function __construct(private Monographs $monographs) {}

    /**
     * Generics that may be drafted: single (not "A + B") generics with no monograph, or an unedited openFDA draft. Never a reviewed or hand-edited one.
     *
     * @param  list<int>|null  $ids
     * @return list<Generic>
     */
    public function candidates(?array $ids, int $limit): array
    {
        $q = Generic::query()->whereNotNull('name')->where('name', 'not like', '%+%')->orderBy('name');
        if ($ids) {
            $q->whereIn('id', $ids);
        } else {
            // without a list: the generics of active medicines, the ones most worth having first
            $q->whereExists(fn ($e) => $e->select(\DB::raw(1))->from('medicines')->whereColumn('medicines.generic_id', 'generics.id')->where('medicines.is_active', true));
        }
        $out = [];
        foreach ($q->get() as $g) {
            if ($this->canDraft($g)) {
                $out[] = $g;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private function canDraft(Generic $g): bool
    {
        $m = GenericMonograph::where('generic_id', $g->id)->first();

        return ! $m || ($m->status === 'draft' && $m->source === 'openFDA' && $m->edited_by === null);
    }

    /**
     * @param  list<int>|null  $genericIds
     * @return list<array{generic_id:int,generic:string,found:bool,sections:list<string>,source_url:?string,saved:bool,note:?string}>
     */
    public function run(?array $genericIds, int $limit, bool $apply, ?User $by): array
    {
        $limit = max(1, min($limit, (int) config('monographs.max_per_run')));
        $rows = [];
        $first = true;
        foreach ($this->candidates($genericIds, $limit) as $g) {
            if (! $first) {
                usleep(max(0, (int) config('monographs.delay_ms')) * 1000);       // rate limit: one request at a time, with a pause
            }
            $first = false;
            $row = ['generic_id' => $g->id, 'generic' => $g->name, 'found' => false, 'sections' => [], 'source_url' => null, 'saved' => false, 'note' => null];
            try {
                $label = $this->fetch($g->name);
            } catch (\Throwable $e) {
                $row['note'] = 'The label service did not answer: '.mb_substr($e->getMessage(), 0, 120);
                $rows[] = $row;

                continue;
            }
            if (! $label) {
                $row['note'] = 'No FDA label found for this generic name.';
                $rows[] = $row;

                continue;
            }
            $sections = $this->map($label);
            $row['found'] = true;
            $row['sections'] = array_keys(array_filter($sections, fn ($s) => trim(strip_tags($s['en'])) !== ''));
            $row['source_url'] = $this->sourceUrl($g->name, $label);
            if ($apply && $by && $row['sections']) {
                $this->monographs->save($g, $sections, [
                    'source' => 'openFDA', 'source_url' => $row['source_url'], 'retrieved_at' => now(), 'licence_note' => self::LICENCE, 'notice' => self::NOTICE,
                ], $by, imported: true);
                $row['saved'] = true;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** The first label whose generic name matches. @return array<string,mixed>|null */
    public function fetch(string $name): ?array
    {
        $clean = trim((string) preg_replace('/\b\d+(\.\d+)?\s*(mg|mcg|g|ml|iu)\b/i', '', $name));
        $params = ['search' => 'openfda.generic_name:"'.str_replace('"', '', $clean).'"', 'limit' => 1];
        if (config('monographs.openfda_key') !== '') {
            $params['api_key'] = config('monographs.openfda_key');
        }
        $res = Http::timeout((int) config('monographs.timeout'))->acceptJson()->get(config('monographs.openfda_url'), $params);
        if ($res->status() === 404) {
            return null;                           // openFDA answers 404 when nothing matches
        }
        $res->throw();

        return $res->json('results.0');
    }

    /**
     * Label fields to our sections. English only; text is escaped and split into paragraphs, not rewritten.
     *
     * @param  array<string,mixed>  $label
     * @return array<string,array{en:string,bn:string}>
     */
    public function map(array $label): array
    {
        $out = [];
        foreach (self::MAP as $section => $fields) {
            $html = '';
            foreach ($fields as $f) {
                $text = $this->text($label[$f] ?? null);
                if ($text === '') {
                    continue;
                }
                $html .= $text;
                if (in_array($section, ['overview', 'storage'], true)) {
                    break;                         // one field is enough there
                }
            }
            $out[$section] = ['en' => $html, 'bn' => ''];
        }

        return $out;
    }

    /** A label field (a list of strings) to paragraphs of escaped text, shortened at a paragraph end when very long. */
    private function text(mixed $value): string
    {
        $parts = is_array($value) ? $value : (is_string($value) ? [$value] : []);
        $paras = [];
        $len = 0;
        foreach ($parts as $part) {
            foreach (preg_split('/\R{2,}|\s{4,}/', (string) $part) ?: [] as $para) {
                $para = trim(preg_replace('/\s+/', ' ', $para) ?? '');
                if ($para === '') {
                    continue;
                }
                if ($len + mb_strlen($para) > self::MAX_CHARS) {
                    $paras[] = '(Shortened: see the source for the full text.)';

                    break 2;
                }
                $paras[] = $para;
                $len += mb_strlen($para);
            }
        }

        return implode('', array_map(fn ($p) => '<p>'.e($p).'</p>', $paras));
    }

    private function sourceUrl(string $name, array $label): string
    {
        $set = $label['set_id'] ?? ($label['openfda']['spl_set_id'][0] ?? null);

        return $set ? 'https://dailymed.nlm.nih.gov/dailymed/lookup.cfm?setid='.urlencode((string) $set) : config('monographs.openfda_url').'?search='.urlencode('openfda.generic_name:"'.$name.'"');
    }
}
