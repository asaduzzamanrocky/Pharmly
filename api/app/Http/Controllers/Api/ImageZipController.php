<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ImageImportBatch;
use App\Services\Images\ZipImageImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** "Import images (ZIP)" for the Admin: check (preview), then apply the chosen pictures. Undo is on the batch (ImageReviewController). */
class ImageZipController extends Controller
{
    public function __construct(private ZipImageImport $import)
    {
        $this->middleware('auth:sanctum');
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, __('You do not have permission to do that.'));
    }

    /** POST /api/medicine-images/zip/preview - multipart: zip (or files[]), csv?, source_name, permission_note, licence_note */
    public function preview(Request $request): JsonResponse
    {
        $this->allow($request);
        $maxKb = (int) config('images.zip.max_zip_mb') * 1024;
        $d = $request->validate([
            'zip' => ['required_without:files', 'file', 'extensions:zip', 'max:'.$maxKb],
            'files' => ['required_without:zip', 'array', 'max:'.(int) config('images.zip.max_entries')], 'files.*' => ['file', 'max:'.((int) config('images.zip.max_file_mb') * 1024)],
            'csv' => ['nullable', 'file', 'extensions:csv,txt', 'max:2048'],
            'source_name' => ['required', 'string', 'min:2', 'max:150'],
            'permission_note' => ['required', 'string', 'min:10', 'max:500'],
            'licence_note' => ['required', 'string', 'min:2', 'max:300'],
        ]);
        $batch = $this->import->preview($request->file('zip'), (array) ($request->file('files') ?? []), $request->file('csv'), $d, $request->user());

        return response()->json($this->data($batch), 201);
    }

    /** GET /api/medicine-images/zip/{batch}/files/{key} - a checked picture before it is stored (staff only). */
    public function file(Request $request, ImageImportBatch $batch, string $key): Response
    {
        $this->allow($request);
        abort_unless($batch->kind === 'zip' && preg_match('/^[a-z0-9]{12}$/', $key), 404);
        $path = ZipImageImport::tmpDir($batch)."/$key.jpg";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** POST /api/medicine-images/zip/{batch}/apply {items:[{key,medicine_id}], approve_all} */
    public function apply(Request $request, ImageImportBatch $batch): JsonResponse
    {
        $this->allow($request);
        $d = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.(int) config('images.zip.max_entries')],
            'items.*.key' => ['required', 'string', 'regex:/^[a-z0-9]{12}$/'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'approve_all' => ['sometimes', 'boolean'],
        ]);
        $batch = $this->import->apply($batch, $d['items'], (bool) ($d['approve_all'] ?? false), $request->user());

        return response()->json($this->data($batch));
    }

    private function data(ImageImportBatch $b): array
    {
        return ['batch' => ['id' => $b->id, 'status' => $b->status, 'counts' => $b->counts, 'approve_all' => (bool) $b->approve_all, 'report' => $b->report, 'source_name' => $b->source_name]];
    }
}
