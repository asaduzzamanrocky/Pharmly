<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Generic;
use App\Models\ImageImportBatch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Models\StorefrontImage;
use App\Services\AuditLogger;
use App\Services\Images\DosageForm;
use App\Services\Images\ImageCoverage;
use App\Services\Images\ImageSettings;
use App\Services\Images\LicencePolicy;
use App\Services\Images\OpenImageFetcher;
use App\Services\Images\ZipImageImport;
use App\Services\MedicineImages;
use App\Services\Storefront\BrandImages;
use App\Support\Demo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Picture review (Admin and Pharmacist approve; a Manager may look), the open-licence fetch button, import batches and their undo, the picture
 * settings (Admin) and the placeholder pictures (Admin). Every change is audited.
 */
class ImageReviewController extends Controller
{
    public function __construct(private MedicineImages $images, private ImageSettings $settings, private AuditLogger $audit)
    {
        $this->middleware('auth:sanctum');
    }

    private function allow(Request $request, string ...$roles): void
    {
        abort_unless($request->user()->hasAnyRole($roles ?: ['Admin', 'Manager', 'Pharmacist']), 403, __('You do not have permission to do that.'));
    }

    /** GET /api/medicine-images/review?status=&source=&confidence=&batch_id=&q= */
    public function index(Request $request): JsonResponse
    {
        $this->allow($request);
        $f = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected'], 'source' => ['nullable', 'in:'.implode(',', MedicineImage::SOURCES)],
            'confidence' => ['nullable', 'in:high,medium,manual'], 'batch_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $q = MedicineImage::query()->with(['medicine.brand:id,name', 'generic:id,name', 'approver:id,name'])->where('status', $f['status'] ?? MedicineImage::PENDING);
        foreach (['source', 'confidence', 'batch_id'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if ($term = trim((string) ($f['q'] ?? ''))) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->whereHas('medicine', fn ($m) => $m->where('name', 'like', $like))->orWhereHas('generic', fn ($g) => $g->where('name', 'like', $like)));
        }
        $page = $q->orderByRaw("CASE confidence WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")->orderByDesc('id')->paginate((int) ($f['per_page'] ?? 20))->withQueryString();
        $page->through(fn (MedicineImage $i) => $this->present($i));

        return response()->json($page->toArray() + ['status_counts' => MedicineImage::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')]);
    }

    /** @return array<string,mixed> */
    private function present(MedicineImage $i): array
    {
        $m = $i->medicine;

        return [
            'id' => $i->id, 'status' => $i->status, 'source' => $i->source, 'level' => $i->level(), 'confidence' => $i->confidence, 'match_note' => $i->match_note,
            'match_form' => $i->match_form, 'match_strength' => $i->match_strength, 'review_note' => $i->review_note,
            'licence_name' => $i->licence_name, 'licence_code' => $i->licence_code, 'licence_url' => $i->licence_url, 'licence_allowed' => app(LicencePolicy::class)->stillAllowed($i->licence_code),
            'source_url' => $i->source_url, 'author' => $i->author, 'attribution_text' => $i->attribution_text, 'retrieved_at' => $i->retrieved_at?->toIso8601String(),
            'width' => $i->width, 'height' => $i->height, 'batch_id' => $i->batch_id, 'file' => "/api/medicine-images/{$i->id}/file",
            'approved_by' => $i->approver?->name, 'approved_at' => $i->approved_at?->toIso8601String(),
            'medicine' => $m ? [
                'id' => $m->id, 'name' => $m->name, 'strength' => $m->strength, 'dosage_form' => $m->dosage_form, 'brand' => $m->brand?->name, 'barcode' => $m->barcode,
                'generic' => $m->generic_name, 'generic_id' => $m->generic_id, 'has_approved_photo' => $this->images->approvedFor($m)?->id !== null && $this->images->approvedFor($m)->id !== $i->id,
            ] : null,
            'generic' => $i->generic ? ['id' => $i->generic->id, 'name' => $i->generic->name] : null,
        ];
    }

    /** GET /api/medicine-images/{image}/file - any status, staff only (pending pictures are never public). */
    public function file(Request $request, MedicineImage $image): Response
    {
        $this->allow($request);
        $path = $this->images->fileFor($image->token, (int) max((array) $image->widths));
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** POST /api/medicine-images/{image}/approve {form?, strength?} */
    public function approve(Request $request, MedicineImage $image): JsonResponse
    {
        $this->allow($request, 'Admin', 'Pharmacist');
        $d = $request->validate(['form' => ['nullable', 'in:'.implode(',', DosageForm::KINDS)], 'strength' => ['nullable', 'string', 'max:60']]);
        $row = $this->images->approve($image, $request->user(), $d['form'] ?? null, $d['strength'] ?? null);

        return response()->json(['image' => $this->present($row->load(['medicine.brand:id,name', 'generic:id,name', 'approver:id,name']))]);
    }

    /** POST /api/medicine-images/bulk-approve {ids[]} - high-confidence matches only. */
    public function bulkApprove(Request $request): JsonResponse
    {
        $this->allow($request, 'Admin', 'Pharmacist');
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'distinct']]);
        $rows = MedicineImage::whereIn('id', $d['ids'])->orderBy('id')->get();
        $bad = $rows->filter(fn ($r) => $r->status !== MedicineImage::PENDING || $r->confidence !== 'high')->pluck('id')->all();
        if ($bad || $rows->count() !== count($d['ids'])) {
            throw ValidationException::withMessages(['ids' => 'Bulk approval is only for waiting pictures with a high-confidence match. Look at the others one by one.'.($bad ? ' Not allowed: #'.implode(', #', $bad) : '')]);
        }
        $done = [];
        $failed = [];
        $targets = [];
        foreach ($rows as $row) {
            $target = $row->medicine_id ? "m{$row->medicine_id}" : "g{$row->generic_id}-{$row->match_form}-{$row->match_strength}";
            if (isset($targets[$target])) {
                $failed[$row->id] = 'another picture for the same medicine was approved in this go';

                continue;
            }
            try {
                $this->images->approve($row, $request->user(), audit: false);
                $targets[$target] = true;
                $done[] = $row->id;
            } catch (ValidationException $e) {
                $failed[$row->id] = (string) collect($e->errors())->flatten()->first();
            }
        }
        $this->audit->record('medicine_image.bulk_approved', $request->user(), null, count($done).' high-confidence pictures approved in bulk', ['ids' => $done, 'failed' => $failed]);

        return response()->json(['approved' => $done, 'failed' => (object) $failed]);
    }

    /** POST /api/medicine-images/{image}/reject {note?} */
    public function reject(Request $request, MedicineImage $image): JsonResponse
    {
        $this->allow($request, 'Admin', 'Pharmacist');
        $d = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $this->images->reject($image, $request->user(), $d['note'] ?? null);

        return response()->json(['image' => $this->present($image->load(['medicine.brand:id,name', 'generic:id,name']))]);
    }

    /** POST /api/medicine-images/{image}/rematch {medicine_id? | generic_id?, form?, strength?} - the picture waits for approval again. */
    public function rematch(Request $request, MedicineImage $image): JsonResponse
    {
        $this->allow($request, 'Admin', 'Pharmacist');
        $d = $request->validate([
            'medicine_id' => ['nullable', 'integer', 'exists:medicines,id'], 'generic_id' => ['nullable', 'integer', 'exists:generics,id'],
            'form' => ['nullable', 'in:'.implode(',', DosageForm::KINDS)], 'strength' => ['nullable', 'string', 'max:60'],
        ]);
        $this->images->rematch($image, ! empty($d['medicine_id']) ? Medicine::find($d['medicine_id']) : null, ! empty($d['generic_id']) ? Generic::find($d['generic_id']) : null, $request->user(), $d['form'] ?? null, $d['strength'] ?? null);

        return response()->json(['image' => $this->present($image->load(['medicine.brand:id,name', 'generic:id,name']))]);
    }

    /** DELETE /api/medicine-images/{image} (Admin) - removes one picture record and its files. */
    public function destroy(Request $request, MedicineImage $image): JsonResponse
    {
        $this->allow($request, 'Admin');
        $this->images->delete($image, $request->user());

        return response()->json(['deleted' => true]);
    }

    /** GET /api/medicine-images/coverage */
    public function coverage(Request $request, ImageCoverage $coverage): JsonResponse
    {
        $this->allow($request);

        return response()->json(['coverage' => $coverage->figures()]);
    }

    // ---------------------------------------------------------------- settings and placeholders

    private function settingsData(): array
    {
        $r = $this->settings->raw();

        return [
            'allow_cc_by' => $r['images_allow_cc_by'] === '1', 'allow_cc_by_sa' => $r['images_allow_cc_by_sa'] === '1',
            'dailymed_cleared' => $r['images_dailymed_cleared'] === '1', 'dailymed_note' => $r['images_dailymed_note'],
            'fetch_contact' => $r['images_fetch_contact'], 'contact_set' => $this->settings->contact() !== '', 'demo' => Demo::enabled(),
        ];
    }

    public function settings(Request $request): JsonResponse
    {
        $this->allow($request);

        return response()->json(['settings' => $this->settingsData()]);
    }

    /** PUT /api/medicine-images/settings (Admin). Changes are audited with old and new values. */
    public function updateSettings(Request $request): JsonResponse
    {
        $this->allow($request, 'Admin');
        $d = $request->validate([
            'allow_cc_by' => ['sometimes', 'boolean'], 'allow_cc_by_sa' => ['sometimes', 'boolean'], 'dailymed_cleared' => ['sometimes', 'boolean'],
            'dailymed_note' => ['sometimes', 'nullable', 'string', 'max:500'], 'fetch_contact' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^[^\r\n()]*$/'],
        ]);
        $before = $this->settings->raw();
        $cleared = array_key_exists('dailymed_cleared', $d) ? (bool) $d['dailymed_cleared'] : $before['images_dailymed_cleared'] === '1';
        $note = array_key_exists('dailymed_note', $d) ? trim((string) $d['dailymed_note']) : $before['images_dailymed_note'];
        if ($cleared && mb_strlen($note) < 20) {
            throw ValidationException::withMessages(['dailymed_note' => 'Say who cleared the use of DailyMed pictures and when (at least 20 characters). Without a legal clearance, leave DailyMed off.']);
        }
        foreach (['allow_cc_by' => 'images_allow_cc_by', 'allow_cc_by_sa' => 'images_allow_cc_by_sa', 'dailymed_cleared' => 'images_dailymed_cleared'] as $field => $key) {
            if (array_key_exists($field, $d)) {
                $this->settings->set($key, $d[$field] ? '1' : '0');
            }
        }
        foreach (['dailymed_note' => 'images_dailymed_note', 'fetch_contact' => 'images_fetch_contact'] as $field => $key) {
            if (array_key_exists($field, $d)) {
                $this->settings->set($key, trim((string) $d[$field]));
            }
        }
        $changes = AuditLogger::changes($before, $this->settings->raw());
        if ($changes) {
            $this->audit->record('medicine_image.settings_changed', $request->user(), null, 'Picture settings changed', ['changes' => $changes]);
        }

        return response()->json(['settings' => $this->settingsData()]);
    }

    /** GET /api/medicine-images/placeholders - the dosage-form kinds and the Admin's replacement pictures (none = the project's own drawing). */
    public function placeholders(Request $request, BrandImages $brand): JsonResponse
    {
        $this->allow($request);

        return response()->json(['kinds' => DosageForm::KINDS, 'chosen' => (object) $this->settings->placeholders()]);
    }

    /** PUT /api/medicine-images/placeholders {kind: reference|null} (Admin) - a brand-library picture or an uploaded storefront picture. */
    public function updatePlaceholders(Request $request, BrandImages $brand): JsonResponse
    {
        $this->allow($request, 'Admin');
        $d = $request->validate(['placeholders' => ['present', 'array'], 'placeholders.*' => ['nullable', 'string', 'max:100']]);
        $next = $this->settings->placeholders();
        foreach ($d['placeholders'] as $kind => $ref) {
            if (! in_array($kind, DosageForm::KINDS, true)) {
                throw ValidationException::withMessages(['placeholders' => "Unknown kind: $kind"]);
            }
            if ($ref === null || $ref === '') {
                unset($next[$kind]);

                continue;
            }
            $ok = BrandImages::isRef($ref) ? $brand->has($ref) : StorefrontImage::where('token', $ref)->exists();
            if (! $ok) {
                throw ValidationException::withMessages(['placeholders' => "That picture does not exist: $ref"]);
            }
            $next[$kind] = $ref;
        }
        $before = $this->settings->placeholders();
        $this->settings->set('images_placeholders', $next ? (string) json_encode($next) : '');
        if ($before !== $next) {
            $this->audit->record('medicine_image.placeholders_changed', $request->user(), null, 'Placeholder pictures changed', ['before' => $before, 'after' => $next]);
        }

        return response()->json(['chosen' => (object) $next]);
    }

    // ---------------------------------------------------------------- the open-licence fetch and import batches

    /** POST /api/medicine-images/fetch {apply?, limit?, generic_ids?} (Admin) - a few generics at a time; the command does larger runs. */
    public function fetch(Request $request, OpenImageFetcher $fetcher): JsonResponse
    {
        $this->allow($request, 'Admin');
        abort_if(Demo::enabled(), 403, 'Fetching pictures is switched off in the demo (it calls an outside service).');
        $max = (int) config('images.fetch.max_generics_web');
        $d = $request->validate(['apply' => ['nullable', 'boolean'], 'limit' => ['nullable', 'integer', 'min:1', "max:$max"], 'generic_ids' => ['nullable', 'array', "max:$max"], 'generic_ids.*' => ['integer']]);
        $batch = $fetcher->run(['apply' => (bool) ($d['apply'] ?? false), 'limit' => (int) ($d['limit'] ?? $max), 'generic_ids' => $d['generic_ids'] ?? null], $request->user());

        return response()->json(['batch' => $this->batchData($batch, true)]);
    }

    /** @return array<string,mixed> */
    private function batchData(ImageImportBatch $b, bool $rows = false): array
    {
        return [
            'id' => $b->id, 'kind' => $b->kind, 'status' => $b->status, 'source_name' => $b->source_name, 'permission_note' => $b->permission_note, 'licence_note' => $b->licence_note,
            'approve_all' => (bool) $b->approve_all, 'counts' => $b->counts, 'created_by' => $b->creator?->name, 'created_at' => $b->created_at?->toIso8601String(),
            'pictures' => $b->images()->count(), 'has_csv' => $b->report_path !== null,
        ] + ($rows ? ['report' => $b->report] : []);
    }

    public function batches(Request $request): JsonResponse
    {
        $this->allow($request);
        $page = ImageImportBatch::query()->with('creator:id,name')->orderByDesc('id')->paginate(15);
        $page->through(fn (ImageImportBatch $b) => $this->batchData($b));

        return response()->json($page);
    }

    public function batch(Request $request, ImageImportBatch $batch): JsonResponse
    {
        $this->allow($request);

        return response()->json(['batch' => $this->batchData($batch, true)]);
    }

    /** GET /api/medicine-images/batches/{batch}/report.csv */
    public function report(Request $request, ImageImportBatch $batch): Response
    {
        $this->allow($request);
        abort_unless($batch->report_path && Storage::disk('local')->exists($batch->report_path), 404);

        return response(Storage::disk('local')->get($batch->report_path), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.basename($batch->report_path).'"', 'Cache-Control' => 'private, no-store']);
    }

    /** POST /api/medicine-images/batches/{batch}/undo (Admin) */
    public function undo(Request $request, ImageImportBatch $batch, ZipImageImport $zip): JsonResponse
    {
        $this->allow($request, 'Admin');
        $removed = $zip->undo($batch, $request->user());

        return response()->json(['removed' => $removed, 'batch' => $this->batchData($batch->fresh())]);
    }
}
