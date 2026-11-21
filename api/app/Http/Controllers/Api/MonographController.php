<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\Monographs;
use App\Services\OpenFdaImporter;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Generic monographs (drug-reference texts). Admin, Manager and Pharmacist can read the queue; only an Admin or a Pharmacist edits, reviews, imports.
 * The storefront never reads these routes: it gets reviewed text through the product page only.
 */
class MonographController extends Controller
{
    public function __construct(private Monographs $monographs)
    {
        $this->middleware('auth:sanctum');
    }

    private function allow(Request $request, bool $write): void
    {
        abort_unless($request->user()->hasAnyRole($write ? ['Admin', 'Pharmacist'] : ['Admin', 'Manager', 'Pharmacist']), 403, __('You do not have permission to do that.'));
    }

    /** GET /api/monographs?status=none|draft|reviewed&q=&priority=1&per_page= - the review queue, with the share of stocked medicines that have a reviewed text. */
    public function index(Request $request): JsonResponse
    {
        $this->allow($request, false);
        $f = $request->validate(['status' => ['nullable', 'in:none,draft,reviewed'], 'q' => ['nullable', 'string', 'max:100'], 'priority' => ['nullable', 'boolean'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = $this->monographs->queue($f);

        return response()->json(['coverage' => $this->monographs->coverage(), 'page' => $page, 'sections' => Monographs::SECTIONS]);
    }

    /** GET /api/monographs/generic/{generic} */
    public function show(Request $request, Generic $generic): JsonResponse
    {
        $this->allow($request, false);

        return response()->json($this->view($generic));
    }

    /** PUT /api/monographs/generic/{generic} {sections: {key: {en, bn}}, notice?} - any real change makes it a draft again. */
    public function update(Request $request, Generic $generic): JsonResponse
    {
        $this->allow($request, true);
        $data = $request->validate(['sections' => ['required', 'array'], 'sections.*' => ['array'], 'sections.*.en' => ['nullable', 'string', 'max:60000'], 'sections.*.bn' => ['nullable', 'string', 'max:60000'], 'notice' => ['nullable', 'string', 'max:1000']]);
        $unknown = array_diff(array_keys($data['sections']), array_keys(Monographs::SECTIONS));
        abort_if($unknown !== [], 422, __('Unknown section.'));
        $existing = $this->monographs->forGeneric($generic);
        $meta = ['source' => $existing?->source ?? 'manual'];
        if (array_key_exists('notice', $data)) {
            $meta['notice'] = $data['notice'];
        }
        $this->monographs->save($generic, $data['sections'], $meta, $request->user());

        return response()->json($this->view($generic));
    }

    /** POST /api/monographs/generic/{generic}/review */
    public function review(Request $request, Generic $generic): JsonResponse
    {
        $this->allow($request, true);
        $m = $this->monographs->forGeneric($generic);
        abort_unless($m, 404, __('There is no text for this generic yet.'));
        $this->monographs->review($m, $request->user());

        return response()->json($this->view($generic));
    }

    /** POST /api/monographs/bulk-review {generic_ids: []} */
    public function bulkReview(Request $request): JsonResponse
    {
        $this->allow($request, true);
        $d = $request->validate(['generic_ids' => ['required', 'array', 'min:1', 'max:200'], 'generic_ids.*' => ['integer']]);

        return response()->json($this->monographs->bulkReview($d['generic_ids'], $request->user()));
    }

    /**
     * POST /api/monographs/import-openfda {generic_ids?, limit?, apply?} - dry run unless apply is true. At most a few runs a minute.
     * Every saved result is a draft.
     */
    public function importOpenFda(Request $request, OpenFdaImporter $importer): JsonResponse
    {
        $this->allow($request, true);
        $d = $request->validate(['generic_ids' => ['nullable', 'array', 'max:50'], 'generic_ids.*' => ['integer'], 'limit' => ['nullable', 'integer', 'min:1', 'max:50'], 'apply' => ['nullable', 'boolean']]);
        $rows = $importer->run($d['generic_ids'] ?? null, (int) ($d['limit'] ?? 10), (bool) ($d['apply'] ?? false), $request->user());

        return response()->json(['applied' => (bool) ($d['apply'] ?? false), 'rows' => $rows]);
    }

    /**
     * GET /api/pos/medicines/{medicine}/monograph - what the pharmacist sees in the POS item panel: the reviewed text when there is one, otherwise only
     * the state ("draft" / "none"), never an unreviewed text.
     */
    public function forPos(Request $request, Medicine $medicine): JsonResponse
    {
        $this->authorize('viewAny', Medicine::class);
        $text = $this->monographs->publicFor($medicine, Lang::normalize(app()->getLocale()));
        $m = $medicine->generic ? $this->monographs->forGeneric($medicine->generic) : null;

        return response()->json(['status' => $text ? 'reviewed' : ($m ? 'draft' : 'none'), 'description' => $text]);
    }

    /** @return array<string,mixed> */
    private function view(Generic $g): array
    {
        $m = $this->monographs->forGeneric($g);
        $sections = array_replace_recursive($this->monographs->emptySections(), (array) ($m?->sections ?? []));

        return [
            'generic' => ['id' => $g->id, 'name' => $g->name],
            'components' => array_map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'status' => $this->monographs->forGeneric($c)?->status ?? 'none'], $this->monographs->components($g)),
            'status' => $m?->status ?? 'none',
            'sections' => $sections,
            'section_titles' => Monographs::SECTIONS,
            'source' => $m?->source, 'source_url' => $m?->source_url, 'retrieved_at' => $m?->retrieved_at?->toIso8601String(), 'licence_note' => $m?->licence_note, 'notice' => $m?->notice,
            'edited_by' => $m?->editor?->name, 'edited_at' => $m?->edited_at?->toIso8601String(), 'reviewed_by' => $m?->reviewer?->name, 'reviewed_at' => $m?->reviewed_at?->toIso8601String(),
            'brands' => Medicine::where('generic_id', $g->id)->where('is_active', true)->orderBy('name')->limit(30)->get(['id', 'name', 'strength', 'dosage_form'])->all(),
        ];
    }
}
