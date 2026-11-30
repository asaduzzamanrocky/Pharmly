<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Services\AuditLogger;
use App\Services\MedicineImageMatcher;
use App\Services\MedicineImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Medicine photos (Admin and Manager): one by one, and in bulk by file name or barcode with a preview. */
class MedicineImageController extends Controller
{
    public const BULK_MAX_FILES = 50;

    public function __construct(private MedicineImages $images)
    {
        $this->middleware('auth:sanctum');
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager']), 403, __('You do not have permission to do that.'));
    }

    /** GET /api/medicines/{medicine}/image */
    public function show(Request $request, Medicine $medicine): JsonResponse
    {
        $this->allow($request);

        return response()->json(['image' => $this->images->adminData($medicine)]);
    }

    /** POST /api/medicines/{medicine}/image - multipart: file, alt_en, alt_bn */
    public function store(Request $request, Medicine $medicine): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['file' => MedicineImages::fileRules(), 'alt_en' => ['nullable', 'string', 'max:200'], 'alt_bn' => ['nullable', 'string', 'max:200']]);
        $bytes = $this->images->bytes($request->file('file'));
        $processed = $this->images->process($bytes, modern: true);
        $this->images->attach($medicine, $processed, $request->user(), $data['alt_en'] ?? null, $data['alt_bn'] ?? null, original: $bytes);

        return response()->json(['image' => $this->images->adminData($medicine)], 201);
    }

    /** PUT /api/medicines/{medicine}/image - alt text only */
    public function update(Request $request, Medicine $medicine): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['alt_en' => ['nullable', 'string', 'max:200'], 'alt_bn' => ['nullable', 'string', 'max:200']]);
        $row = $this->images->approvedFor($medicine);
        abort_unless($row, 404);
        $before = ['alt_en' => $row->alt_en, 'alt_bn' => $row->alt_bn];
        $row->forceFill(['alt_en' => trim(strip_tags((string) ($data['alt_en'] ?? $row->alt_en))), 'alt_bn' => trim(strip_tags((string) ($data['alt_bn'] ?? $row->alt_bn)))])->save();
        if ($before !== ['alt_en' => $row->alt_en, 'alt_bn' => $row->alt_bn]) {
            app(AuditLogger::class)->record('medicine_image.alt_changed', $request->user(), null, "Alt text of the photo of medicine #{$medicine->id} changed", ['medicine_id' => $medicine->id]);
        }

        return response()->json(['image' => $this->images->adminData($medicine)]);
    }

    /** DELETE /api/medicines/{medicine}/image */
    public function destroy(Request $request, Medicine $medicine): JsonResponse
    {
        $this->allow($request);
        $this->images->remove($medicine, $request->user());

        return response()->json(['image' => null]);
    }

    /**
     * GET /api/medicine-images/missing?stocked=1&q=&per_page= - medicines without a photo: those with stock first, then by sales of the last 90 days.
     * Feeds the "Photos missing" report; the bulk attach tool is one click away.
     */
    public function missing(Request $request): JsonResponse
    {
        $this->allow($request);
        $f = $request->validate(['stocked' => ['nullable', 'boolean'], 'q' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $stock = Batch::query()->selectRaw('medicine_id, SUM(qty_available) AS qty')->sellable()->groupBy('medicine_id');
        $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', 'completed')
            ->where('sales.created_at', '>=', now()->subDays(90))->groupBy('sale_items.medicine_id')->selectRaw('sale_items.medicine_id AS mid, COUNT(DISTINCT sales.id) AS sold');
        $q = Medicine::query()->where('medicines.is_active', true)
            ->whereNotIn('medicines.id', MedicineImage::query()->approved()->whereNotNull('medicine_id')->select('medicine_id'))
            ->leftJoinSub($stock, 'st', 'st.medicine_id', '=', 'medicines.id')->leftJoinSub($sold, 'sl', 'sl.mid', '=', 'medicines.id')
            ->leftJoin('brands', 'brands.id', '=', 'medicines.brand_id')
            ->select('medicines.id', 'medicines.name', 'medicines.strength', 'medicines.dosage_form', 'medicines.barcode', 'brands.name as manufacturer',
                DB::raw('COALESCE(st.qty, 0) AS stock_qty'), DB::raw('COALESCE(sl.sold, 0) AS sold'));
        if ($request->boolean('stocked')) {
            $q->whereRaw('COALESCE(st.qty, 0) > 0');
        }
        if ($term = trim((string) ($f['q'] ?? ''))) {
            $q->where('medicines.name', 'like', '%'.str_replace(['%', '_', chr(92)], '', $term).'%');
        }
        $page = $q->orderByRaw('(COALESCE(st.qty, 0) > 0) DESC')->orderByDesc('sold')->orderBy('medicines.name')->paginate((int) ($f['per_page'] ?? 25))->withQueryString();

        return response()->json($page);
    }

    // ---------------------------------------------------------------- bulk: by file name or barcode, with a preview

    /**
     * POST /api/medicine-images/bulk/preview - multipart files[] (up to 50). Nothing is attached: every picture is checked and kept in a temporary
     * folder (deleted after a day), and the answer says, per file, which medicine it matches (or why not).
     */
    public function bulkPreview(Request $request, MedicineImageMatcher $matcher): JsonResponse
    {
        $this->allow($request);
        $request->validate(['files' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX_FILES]]);
        $batch = Str::lower(Str::random(24));
        $rows = [];
        $disk = Storage::disk('local');

        foreach ((array) $request->file('files') as $file) {
            $name = $file ? $file->getClientOriginalName() : '';
            $name = mb_substr(strip_tags($name), 0, 120);
            $row = ['key' => null, 'name' => $name, 'status' => 'invalid', 'message' => null, 'medicines' => [], 'by' => null, 'preview' => null];
            $check = validator(['file' => $file], ['file' => MedicineImages::fileRules()]);
            if ($check->fails()) {
                $row['message'] = $check->errors()->first('file');
                $rows[] = $row;

                continue;
            }
            try {
                $processed = $this->images->process($this->images->bytes($file));
            } catch (ValidationException $e) {
                $row['message'] = collect($e->errors())->flatten()->first();
                $rows[] = $row;

                continue;
            }
            $key = Str::lower(Str::random(10));
            $largest = $processed['variants'][max(array_keys($processed['variants']))];
            $disk->put(MedicineImages::TMP.'/'.$batch.'/'.$key.'.jpg', $largest);
            $disk->put(MedicineImages::TMP.'/'.$batch.'/'.$key.'.orig', $this->images->bytes($file));
            $m = $matcher->match($name);
            $rows[] = ['key' => $key, 'name' => $name, 'status' => $m['status'], 'message' => null, 'medicines' => $m['medicines'], 'by' => $m['by'], 'preview' => "/api/medicine-images/bulk/$batch/$key"];
        }

        return response()->json(['batch' => $batch, 'files' => $rows, 'counts' => collect($rows)->countBy('status')->all()]);
    }

    /** GET /api/medicine-images/bulk/{batch}/{key} - the picture as it will be saved, for the preview (staff only). */
    public function bulkFile(Request $request, string $batch, string $key): Response
    {
        $this->allow($request);
        abort_unless(preg_match('/^[a-z0-9]{24}$/', $batch) && preg_match('/^[a-z0-9]{10}$/', $key), 404);
        $path = MedicineImages::TMP.'/'.$batch.'/'.$key.'.jpg';
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * POST /api/medicine-images/bulk/apply {batch, items: [{key, medicine_id}], replace}
     * Attaches the checked pictures. A medicine that already has a photo is skipped unless `replace` is true. One audit entry for the whole action.
     */
    public function bulkApply(Request $request): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate([
            'batch' => ['required', 'string', 'regex:/^[a-z0-9]{24}$/'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX_FILES],
            'items.*.key' => ['required', 'string', 'regex:/^[a-z0-9]{10}$/'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'replace' => ['sometimes', 'boolean'],
            // Photos must be taken by the shop or supplied with permission: say which (kept in the audit log with this action).
            'source_note' => ['required', 'string', 'min:5', 'max:300'],
            'source' => ['sometimes', 'in:own_photo,manufacturer_permission'],
        ]);
        $source = $data['source'] ?? 'own_photo';
        $disk = Storage::disk('local');
        $replace = (bool) ($data['replace'] ?? false);
        $done = $skipped = $failed = 0;
        $seen = [];

        foreach ($data['items'] as $item) {
            $path = MedicineImages::TMP.'/'.$data['batch'].'/'.$item['key'].'.jpg';
            if (! $disk->exists($path) || isset($seen[$item['medicine_id']])) {
                $failed++;

                continue;     // an unknown file, or two pictures for the same medicine in one go: the first one wins
            }
            $seen[$item['medicine_id']] = true;
            $medicine = Medicine::find($item['medicine_id']);
            if (! $medicine) {
                $failed++;

                continue;
            }
            if (! $replace && $this->images->approvedFor($medicine)) {
                $skipped++;

                continue;
            }
            try {
                $orig = MedicineImages::TMP.'/'.$data['batch'].'/'.$item['key'].'.orig';
                $bytes = (string) $disk->get($disk->exists($orig) ? $orig : $path);
                $this->images->attach($medicine, $this->images->process($bytes, modern: true), $request->user(), null, null, 'bulk', audit: false,
                    provenance: ['source' => $source, 'review_note' => mb_substr(trim($data['source_note']), 0, 500)], original: $bytes);
                $done++;
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }
        $disk->deleteDirectory(MedicineImages::TMP.'/'.$data['batch']);
        app(AuditLogger::class)->record('medicine_image.bulk', $request->user(), null, "Medicine photos attached in bulk: $done attached, $skipped skipped, $failed failed", ['attached' => $done, 'skipped' => $skipped, 'failed' => $failed, 'replace' => $replace, 'source_note' => trim($data['source_note'])]);

        return response()->json(['attached' => $done, 'skipped' => $skipped, 'failed' => $failed]);
    }
}
