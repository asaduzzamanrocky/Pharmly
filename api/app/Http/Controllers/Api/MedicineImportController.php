<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use App\Models\MedicineImport;
use App\Services\AuditLogger;
use App\Services\ControlledList;
use App\Services\Import\CatalogueImporter;
use App\Services\Import\RowReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Admin import screen's API: upload a catalogue file, confirm the column mapping, dry run, then apply.
 * Admin only. Applying needs a dry run of the SAME file with the SAME mapping first. Creates no stock.
 */
class MedicineImportController extends Controller
{
    public function __construct(private CatalogueImporter $importer, private AuditLogger $audit)
    {
        $this->middleware('auth:sanctum');
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin imports the catalogue.');
    }

    private function present(MedicineImport $i, bool $full = false): array
    {
        return [
            'id' => $i->id, 'file_name' => $i->file_name, 'file_type' => $i->file_type, 'sheet' => $i->sheet, 'status' => $i->status,
            'by' => $i->user?->name, 'created_at' => $i->created_at?->toIso8601String(),
            'dry_run_at' => $i->dry_run_at?->toIso8601String(), 'applied_at' => $i->applied_at?->toIso8601String(),
            'summary' => $i->report ? array_intersect_key($i->report, array_flip(['rows_read', 'rows_ok', 'would_create', 'would_update', 'unchanged', 'skipped', 'created', 'updated'])) : null,
            'has_errors_file' => (bool) $i->errors_path,
        ] + ($full ? ['columns' => $i->columns, 'mapping' => $i->mapping, 'report' => $i->report, 'suggested_mapping' => $this->importer->suggestMapping($i->columns ?? [])] : []);
    }

    /** GET /api/medicine-imports - the import log. */
    public function index(Request $request): JsonResponse
    {
        $this->admin($request);

        return response()->json([
            'fields' => CatalogueImporter::FIELDS,
            'imports' => MedicineImport::query()->with('user:id,name')->latest('id')->limit(30)->get()->map(fn ($i) => $this->present($i))->values(),
            'controlled_list' => app(ControlledList::class)->status(),
            'review' => app(ControlledList::class)->reviewStatus(),
        ]);
    }

    /** POST /api/medicine-imports (multipart: file, sheet?) - keeps the file and tells what is in it. */
    public function store(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['file' => ['required', 'file', 'max:30720'], 'sheet' => ['nullable', 'string', 'max:120']]);
        $file = $request->file('file');
        $type = RowReader::typeOf($file->getClientOriginalName());
        if (! $type) {
            throw ValidationException::withMessages(['file' => __('Only .csv and .xlsx files can be imported.')]);
        }

        $path = $file->storeAs('imports', now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.'.($type === 'xlsx' ? 'xlsx' : 'csv'), 'local');
        $full = Storage::disk('local')->path($path);
        try {
            $info = RowReader::inspect($full, $type, $data['sheet'] ?? null, 5);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => 'The file cannot be read: '.$e->getMessage()]);
        }

        $import = MedicineImport::create([
            'user_id' => $request->user()->id, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'file_path' => $path, 'file_hash' => hash_file('sha256', $full),
            'file_type' => $type, 'sheet' => $info['sheet'], 'columns' => $info['columns'], 'status' => 'uploaded',
        ]);

        return response()->json($this->present($import, true) + ['rows' => $info['rows'], 'sheets' => $info['sheets'], 'sample' => $info['sample']], 201);
    }

    public function show(Request $request, MedicineImport $medicineImport): JsonResponse
    {
        $this->admin($request);

        return response()->json($this->present($medicineImport->load('user:id,name'), true));
    }

    /** @return array<string,string> */
    private function mapping(Request $request, MedicineImport $import): array
    {
        $data = $request->validate(['mapping' => ['required', 'array'], 'mapping.*' => ['nullable', 'string', 'max:200']]);
        $map = [];
        foreach ($data['mapping'] as $field => $column) {
            if ($column === null || $column === '') {
                continue;
            }
            if (! isset(CatalogueImporter::FIELDS[$field]) || ! in_array($column, $import->columns ?? [], true)) {
                throw ValidationException::withMessages(['mapping' => __('":field" is mapped to a column that is not in the file.', ['field' => $field])]);
            }
            $map[$field] = $column;
        }
        ksort($map);

        return $map;
    }

    private function absolute(MedicineImport $i): string
    {
        return Storage::disk('local')->path($i->file_path);
    }

    private function run(MedicineImport $i, array $map, bool $dry): array
    {
        $dir = 'imports/'.$i->id;
        Storage::disk('local')->makeDirectory($dir);
        $errors = Storage::disk('local')->path("$dir/errors.csv");
        $review = Storage::disk('local')->path("$dir/review.csv");
        @set_time_limit(0);

        try {
            return $this->importer->run($this->absolute($i), $i->file_type, $map, ['dry_run' => $dry, 'sheet' => $i->sheet, 'errors_file' => $errors, 'review_file' => $review]);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['mapping' => $e->getMessage()]);
        }
    }

    /** POST /api/medicine-imports/{id}/dry-run {mapping} - reads and checks everything, changes no catalogue data. */
    public function dryRun(Request $request, MedicineImport $medicineImport): JsonResponse
    {
        $this->admin($request);
        abort_if($medicineImport->status === 'applied', 409, 'This file was already imported. Upload it again to run it again.');
        $map = $this->mapping($request, $medicineImport);
        $report = $this->run($medicineImport, $map, dry: true);

        $medicineImport->update([
            'mapping' => $map, 'mapping_hash' => hash('sha256', json_encode($map)), 'status' => 'dry_run', 'report' => $report, 'dry_run_at' => now(),
            'errors_path' => 'imports/'.$medicineImport->id.'/errors.csv',
        ]);

        return response()->json($this->present($medicineImport->fresh('user'), true));
    }

    /** POST /api/medicine-imports/{id}/apply {mapping} - one transaction; needs a dry run of this file with this mapping first. */
    public function apply(Request $request, MedicineImport $medicineImport): JsonResponse
    {
        $this->admin($request);
        $map = $this->mapping($request, $medicineImport);

        if ($medicineImport->status !== 'dry_run' || $medicineImport->mapping_hash !== hash('sha256', json_encode($map))
            || hash_file('sha256', $this->absolute($medicineImport)) !== $medicineImport->file_hash) {
            return response()->json(['message' => __('Run the dry run for this file with this exact mapping first, and read its result. Nothing was imported.')], 409);
        }

        try {
            $report = $this->run($medicineImport, $map, dry: false);
        } catch (\Throwable $e) {
            $medicineImport->update(['status' => 'failed', 'report' => ['error' => $e->getMessage()]]);
            report($e);

            return response()->json(['message' => 'The import failed and nothing was changed: '.$e->getMessage()], 500);
        }

        DB::transaction(function () use ($medicineImport, $report, $request) {
            $medicineImport->update(['status' => 'applied', 'report' => $report, 'applied_at' => now()]);
            $this->audit->record('medicine_import.applied', $request->user(), null, "Catalogue imported from {$medicineImport->file_name}: {$report['created']} created, {$report['updated']} updated", [
                'file' => $medicineImport->file_name, 'file_hash' => $medicineImport->file_hash, 'rows_read' => $report['rows_read'], 'created' => $report['created'], 'updated' => $report['updated'],
                'skipped' => $report['skipped'], 'flagged_not_in_latest_list' => $report['flagged_not_in_latest_list'], 'import_id' => $medicineImport->id,
            ]);
        });

        return response()->json($this->present($medicineImport->fresh('user'), true));
    }

    /** GET /api/medicine-imports/{id}/file/{errors|review} - the CSV of rows not imported / rows to check. */
    public function download(Request $request, MedicineImport $medicineImport, string $kind): StreamedResponse
    {
        $this->admin($request);
        abort_unless(in_array($kind, ['errors', 'review'], true), 404);
        $path = "imports/{$medicineImport->id}/$kind.csv";
        abort_unless(Storage::disk('local')->exists($path), 404, 'No such file for this import.');

        return Storage::disk('local')->download($path, "import-{$medicineImport->id}-$kind.csv", ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    // ---- medicines an import found on the controlled list ------------------------------------------------------------------------

    /** GET /api/medicines/controlled-review - imported medicines whose generic is on the controlled list, waiting for the owner. */
    public function controlledReview(Request $request): JsonResponse
    {
        $this->admin($request);
        $rows = Medicine::query()->where('controlled_review', true)->orderBy('name')->limit(500)->get(['id', 'name', 'strength', 'dosage_form', 'generic_name', 'controlled_review_reason', 'is_controlled']);

        return response()->json(['count' => Medicine::query()->where('controlled_review', true)->count(), 'data' => $rows]);
    }

    /**
     * POST /api/medicines/controlled-review {ids[], decision: controlled|dismiss}
     * "controlled" marks them controlled (and prescription-only); "dismiss" only clears the review mark (the generic stays on the list, so
     * they are still treated as controlled). One audit entry.
     */
    public function resolveControlledReview(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['integer'], 'decision' => ['required', 'in:controlled,dismiss']]);

        $n = DB::transaction(function () use ($data, $request) {
            $q = Medicine::query()->whereIn('id', $data['ids'])->where('controlled_review', true);
            $update = ['controlled_review' => false, 'controlled_review_reason' => null, 'updated_at' => now()];
            if ($data['decision'] === 'controlled') {
                $update += ['is_controlled' => true, 'requires_prescription' => true];
            }
            $n = $q->update($update);
            $this->audit->record('medicine_import.controlled_review', $request->user(), null, "Controlled review: $n medicines resolved as {$data['decision']}", ['decision' => $data['decision'], 'count' => $n]);

            return $n;
        });

        return response()->json(['resolved' => $n]);
    }
}
