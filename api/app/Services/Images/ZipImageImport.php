<?php

namespace App\Services\Images;

use App\Models\ImageImportBatch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MedicineImageMatcher;
use App\Services\MedicineImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * "Import images (ZIP)": a ZIP (or a set of files) of pictures the shop is ALLOWED to use, plus an optional CSV (the image-worker's
 * manifest.csv works as it is). Step 1 (preview) checks every file and says what it matches; nothing is stored as a picture. Step 2
 * (apply) stores the chosen ones as PENDING, or approved only when the Admin ticks "approve all matched" after seeing the preview. The
 * whole batch can be undone. Source, written permission and licence notes are required and kept in the audit log.
 *
 * Safety: a ZIP is never unpacked to disk under its own names; entry count, each file's size and the total unpacked size are limited (a
 * "zip bomb" is refused), file types are decided by content, and every picture is decoded and drawn again (which removes metadata and
 * anything hidden). The original is kept privately.
 */
class ZipImageImport
{
    /** Columns of the CSV; anything else is ignored. */
    public const CSV_COLUMNS = ['file', 'medicine_id', 'barcode', 'brand', 'strength', 'form', 'dosage_form', 'source_name', 'source_url', 'permission_or_licence', 'author', 'retrieved_at'];

    private const CSV_NAMES = ['manifest.csv', 'images.csv'];

    public function __construct(
        private MedicineImages $images,
        private MedicineImageMatcher $matcher,
        private LicencePolicy $licences,
        private AuditLogger $audit,
    ) {}

    public static function tmpDir(ImageImportBatch $batch): string
    {
        return MedicineImages::TMP.'/zip-'.$batch->id;
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  array{source_name:string,permission_note:string,licence_note:string}  $meta
     */
    public function preview(?UploadedFile $zip, array $files, ?UploadedFile $csv, array $meta, User $by): ImageImportBatch
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        [$entries, $csvText] = $zip ? $this->readZip($zip) : $this->readFiles($files);
        if ($csv) {
            $csvText = (string) file_get_contents($csv->getRealPath());
        }
        if (! $entries) {
            throw ValidationException::withMessages(['zip' => 'No picture files were found.']);
        }
        $map = $this->parseCsv($csvText);

        $batch = ImageImportBatch::create([
            'kind' => 'zip', 'status' => 'preview', 'source_name' => mb_substr(trim($meta['source_name']), 0, 150),
            'permission_note' => mb_substr(trim($meta['permission_note']), 0, 500), 'licence_note' => mb_substr(trim($meta['licence_note']), 0, 300), 'created_by' => $by->id,
        ]);
        $disk = Storage::disk('local');
        $dir = self::tmpDir($batch);
        $hashes = MedicineImage::query()->whereNotNull('perceptual_hash')->pluck('perceptual_hash')->all();
        $minSide = (int) config('images.zip.min_side');
        $rows = [];

        foreach ($entries as $entry) {
            $name = $entry['name'];
            $row = ['key' => null, 'name' => $name, 'status' => 'wrong_type', 'message' => null, 'by' => null, 'medicines' => [], 'preview' => null, 'provenance' => null];
            if ($entry['error']) {
                $row['status'] = $entry['error'][0];
                $row['message'] = $entry['error'][1];
                $rows[] = $row;

                continue;
            }
            $bytes = ($entry['read'])();
            if ($bytes === null) {
                $row['status'] = 'too_large';
                $row['message'] = 'The file is larger than '.config('images.zip.max_file_mb').' MB.';
                $rows[] = $row;

                continue;
            }
            $info = @getimagesizefromstring($bytes);
            if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
                $row['message'] = 'Not a PNG, JPEG or WebP picture (checked by its content).';
                $rows[] = $row;

                continue;
            }
            if (min($info[0], $info[1]) < $minSide) {
                $row['status'] = 'too_small';
                $row['message'] = "{$info[0]} x {$info[1]} pixels; the shorter side must be at least $minSide.";
                $rows[] = $row;

                continue;
            }
            try {
                $processed = $this->images->process($bytes);
            } catch (ValidationException $e) {
                $row['status'] = 'wrong_type';
                $row['message'] = (string) collect($e->errors())->flatten()->first();
                $rows[] = $row;

                continue;
            }
            $largest = $processed['variants'][max(array_keys($processed['variants']))];
            $hash = PerceptualHash::of($largest);
            if ($hash !== null && PerceptualHash::findSame($hash, $hashes)) {
                $row['status'] = 'duplicate';
                $row['message'] = 'A copy of a picture that is already stored or earlier in this import.';
                $rows[] = $row;

                continue;
            }

            $fromCsv = $map[mb_strtolower($name)] ?? null;
            $permission = trim((string) ($fromCsv['permission_or_licence'] ?? '')) ?: $batch->licence_note;
            $licence = $this->licences->fromText($permission);
            if (! $licence['ok']) {
                $row['status'] = 'refused';
                $row['message'] = $licence['reason'];
                $rows[] = $row;

                continue;
            }
            $author = trim((string) ($fromCsv['author'] ?? ''));
            if ($licence['attribution'] && $author === '') {
                $row['status'] = 'refused';
                $row['message'] = $licence['name'].' needs an author: add the author column in the CSV.';
                $rows[] = $row;

                continue;
            }

            $match = $this->match($name, $fromCsv);
            $key = Str::lower(Str::random(12));
            $disk->put("$dir/$key.orig", $bytes);
            $disk->put("$dir/$key.jpg", $processed['variants'][max(array_keys($processed['variants']))]);
            $hashes[] = $hash;
            $source = trim((string) ($fromCsv['source_name'] ?? '')) ?: $batch->source_name;
            $url = trim((string) ($fromCsv['source_url'] ?? ''));
            $row = [
                'key' => $key, 'name' => $name,
                'status' => ['matched' => 'matched', 'ambiguous' => 'ambiguous', 'not_found' => 'unmatched'][$match['status']],
                'message' => $match['message'] ?? null, 'by' => $match['by'], 'medicines' => $match['medicines'], 'preview' => "/api/medicine-images/zip/{$batch->id}/files/$key",
                'provenance' => [
                    'source_name' => mb_substr($source, 0, 150), 'source_url' => preg_match('#^https?://#i', $url) ? mb_substr($url, 0, 500) : null,
                    'permission' => mb_substr($permission, 0, 500), 'author' => $author !== '' ? mb_substr($author, 0, 200) : null,
                    'retrieved_at' => $this->date($fromCsv['retrieved_at'] ?? null),
                    'licence_code' => $licence['code'], 'licence_name' => $licence['name'],
                    'attribution' => $licence['attribution'] ? mb_substr("$author, {$licence['name']}, $source (resized)", 0, 500) : null,
                ],
            ];
            $rows[] = $row;
        }

        $batch->forceFill(['report' => $rows, 'counts' => collect($rows)->countBy('status')->all()])->save();
        $this->audit->record('medicine_image.zip_preview', $by, null, 'Picture ZIP checked (nothing stored yet): '.count($rows).' files', ['batch_id' => $batch->id, 'source_name' => $batch->source_name, 'permission_note' => $batch->permission_note, 'licence_note' => $batch->licence_note, 'counts' => $batch->counts]);

        return $batch;
    }

    /** CSV row first (id, then barcode, then brand + strength + form), otherwise the file name. */
    private function match(string $name, ?array $row): array
    {
        if ($row) {
            $id = trim((string) ($row['medicine_id'] ?? ''));
            $barcode = trim((string) ($row['barcode'] ?? ''));
            $brand = trim((string) ($row['brand'] ?? ''));
            if ($id !== '' || $barcode !== '' || $brand !== '') {
                $hits = [];
                $by = null;
                if ($id !== '') {
                    $m = ctype_digit($id) ? Medicine::find((int) $id) : null;
                    [$hits, $by] = [$m ? [$m] : [], 'csv medicine_id'];
                } elseif ($barcode !== '') {
                    [$hits, $by] = [Medicine::query()->whereRaw('LOWER(barcode) = ?', [mb_strtolower($barcode)])->limit(6)->get()->all(), 'csv barcode'];
                } else {
                    [$hits, $by] = [$this->matcher->byBrandStrengthForm($brand, (string) ($row['strength'] ?? ''), (string) ($row['form'] ?? $row['dosage_form'] ?? '')), 'csv brand, strength and form'];
                }
                $r = $this->matcher->found($hits, $by);

                // a CSV that names a medicine we do not have is never replaced by a guess from the file name
                return $r['status'] === 'not_found' ? $r + ['message' => 'The CSV row names a medicine that was not found.'] : $r;
            }
        }

        return $this->matcher->match($name);
    }

    private function date(?string $value): ?string
    {
        try {
            return trim((string) $value) !== '' ? Carbon::parse((string) $value)->utc()->toIso8601String() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,array<string,string>> lower-case file name => row */
    private function parseCsv(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }
        $h = fopen('php://temp', 'r+');
        fwrite($h, (string) preg_replace('/^\xEF\xBB\xBF/', '', $text));
        rewind($h);
        $head = array_map(fn ($x) => mb_strtolower(trim((string) $x)), fgetcsv($h, null, ',', '"', '') ?: []);
        if (! in_array('file', $head, true)) {
            throw ValidationException::withMessages(['csv' => 'The CSV needs a "file" column (and medicine_id, barcode, or brand + strength + form).']);
        }
        $out = [];
        for ($n = 0; $n < 5000 && ($cells = fgetcsv($h, null, ',', '"', '')) !== false; $n++) {
            $row = array_intersect_key(array_combine($head, array_slice(array_pad($cells, count($head), ''), 0, count($head))) ?: [], array_flip(self::CSV_COLUMNS));
            $file = trim((string) ($row['file'] ?? ''));
            if ($file !== '') {
                $out[mb_strtolower(basename(str_replace('\\', '/', $file)))] = array_map(fn ($v) => trim((string) $v), $row);
            }
        }

        return $out;
    }

    private static function cleanName(string $name): string
    {
        return mb_substr(strip_tags(basename(str_replace('\\', '/', $name))), 0, 150);
    }

    /** @return array{0:list<array{name:string,error:?array,read:?\Closure}>,1:?string} */
    private function readZip(UploadedFile $upload): array
    {
        $zip = new ZipArchive;
        if ($zip->open($upload->getRealPath(), ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['zip' => 'This is not a readable ZIP file.']);
        }
        $maxEntries = (int) config('images.zip.max_entries');
        $maxFile = (int) config('images.zip.max_file_mb') * 1048576;
        $maxTotal = (int) config('images.zip.max_total_mb') * 1048576;
        if ($zip->numFiles > $maxEntries + 20) {
            throw ValidationException::withMessages(['zip' => "At most $maxEntries pictures per ZIP."]);
        }
        $entries = [];
        $csv = null;
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $path = (string) ($stat['name'] ?? '');
            $base = self::cleanName($path);
            if ($path === '' || str_ends_with($path, '/') || str_starts_with($path, '__MACOSX/') || str_starts_with($base, '.') || strcasecmp($base, 'Thumbs.db') === 0) {
                continue;
            }
            $total += (int) $stat['size'];
            if ($total > $maxTotal) {
                throw ValidationException::withMessages(['zip' => 'The ZIP unpacks to more than '.config('images.zip.max_total_mb').' MB. Split it.']);
            }
            $isCsv = in_array(mb_strtolower($base), self::CSV_NAMES, true);
            if ((int) $stat['size'] > $maxFile) {
                $entries[] = ['name' => $base, 'error' => ['too_large', 'The file is larger than '.config('images.zip.max_file_mb').' MB.'], 'read' => null];

                continue;
            }
            // read lazily and never more than the limit, whatever the ZIP header claims
            $read = function () use ($zip, $i, $maxFile): ?string {
                $s = $zip->getStreamIndex($i);
                if (! $s) {
                    return null;
                }
                $data = (string) stream_get_contents($s, $maxFile + 1);
                fclose($s);

                return strlen($data) > $maxFile ? null : $data;
            };
            if ($isCsv) {
                $csv = $read();

                continue;
            }
            if (count($entries) >= $maxEntries) {
                throw ValidationException::withMessages(['zip' => "At most $maxEntries pictures per ZIP."]);
            }
            $entries[] = ['name' => $base, 'error' => null, 'read' => $read];
        }

        return [$entries, $csv];
    }

    /** A "folder" upload: separate files (the browser sends each one). */
    private function readFiles(array $files): array
    {
        $maxFile = (int) config('images.zip.max_file_mb') * 1048576;
        $entries = [];
        $csv = null;
        foreach ($files as $f) {
            $name = self::cleanName($f->getClientOriginalName());
            if (in_array(mb_strtolower($name), self::CSV_NAMES, true)) {
                $csv = (string) file_get_contents($f->getRealPath());

                continue;
            }
            $entries[] = $f->getSize() > $maxFile
                ? ['name' => $name, 'error' => ['too_large', 'The file is larger than '.config('images.zip.max_file_mb').' MB.'], 'read' => null]
                : ['name' => $name, 'error' => null, 'read' => fn (): string => (string) file_get_contents($f->getRealPath())];
        }

        return [$entries, $csv];
    }

    /**
     * Stores the chosen pictures. Every one is pending, unless $approveAll: then those the preview MATCHED (and that are stored for exactly that
     * medicine) are approved at once. Pictures a person paired by hand stay pending.
     *
     * @param  list<array{key:string,medicine_id:int}>  $items
     */
    public function apply(ImageImportBatch $batch, array $items, bool $approveAll, User $by): ImageImportBatch
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        // claim the batch first so two clicks cannot store it twice
        $claimed = ImageImportBatch::query()->whereKey($batch->id)->where('kind', 'zip')->where('status', 'preview')->update(['status' => 'applied', 'applied_at' => now(), 'approve_all' => $approveAll]);
        if (! $claimed) {
            throw ValidationException::withMessages(['batch' => 'This import was already applied or undone.']);
        }
        $batch->refresh();
        $disk = Storage::disk('local');
        $dir = self::tmpDir($batch);
        $rows = collect($batch->report ?? [])->whereNotNull('key')->keyBy('key');
        $stored = $approved = $failed = 0;
        $seen = [];

        foreach ($items as $item) {
            $row = $rows->get($item['key']);
            $medicine = Medicine::find($item['medicine_id']);
            if (! $row || ! $medicine || isset($seen[$medicine->id]) || ! in_array($row['status'], ['matched', 'ambiguous', 'unmatched'], true) || ! $disk->exists("$dir/{$item['key']}.orig")) {
                $failed++;

                continue;
            }
            $seen[$medicine->id] = true;
            $p = $row['provenance'];
            $exact = $row['status'] === 'matched' && (int) ($row['medicines'][0]['id'] ?? 0) === $medicine->id;
            try {
                $bytes = (string) $disk->get("$dir/{$item['key']}.orig");
                $image = $this->images->addCandidate([
                    'medicine_id' => $medicine->id, 'source' => 'zip_import', 'source_url' => $p['source_url'], 'author' => $p['author'],
                    'licence_code' => $p['licence_code'], 'licence_name' => mb_substr((string) $p['licence_name'], 0, 100), 'attribution_text' => $p['attribution'],
                    'retrieved_at' => $p['retrieved_at'] ? Carbon::parse($p['retrieved_at']) : now(),
                    'confidence' => $exact ? 'high' : 'manual', 'match_note' => mb_substr("{$row['name']} ({$p['source_name']}), matched by ".($exact ? $row['by'] : 'hand'), 0, 500),
                    'review_note' => mb_substr($p['permission'], 0, 500), 'batch_id' => $batch->id, 'uploaded_by' => $by->id,
                    'alt_en' => mb_substr(trim($medicine->name.' '.$medicine->strength), 0, 200),
                ], $this->images->process($bytes, modern: true), $bytes);
                $stored++;
                if ($approveAll && $exact) {
                    $this->images->approve($image, $by, audit: false);
                    $approved++;
                }
            } catch (ValidationException $e) {
                $failed++;
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }
        $disk->deleteDirectory($dir);
        $counts = ($batch->counts ?? []) + [];
        $counts['stored'] = $stored;
        $counts['approved'] = $approved;
        $counts['not_stored'] = $failed;
        $batch->forceFill(['counts' => $counts])->save();
        $this->audit->record('medicine_image.zip_import', $by, null, "Picture ZIP imported: $stored stored ($approved approved), $failed not stored", [
            'batch_id' => $batch->id, 'source_name' => $batch->source_name, 'permission_note' => $batch->permission_note, 'licence_note' => $batch->licence_note,
            'approve_all' => $approveAll, 'stored' => $stored, 'approved' => $approved, 'not_stored' => $failed,
        ]);

        return $batch;
    }

    /** Takes a whole batch away again: its pictures are deleted, and a picture one of them had replaced comes back. Works for fetch batches too. */
    public function undo(ImageImportBatch $batch, User $by): int
    {
        return DB::transaction(function () use ($batch, $by) {
            $batch = ImageImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($batch->status === 'undone') {
                throw ValidationException::withMessages(['batch' => 'This batch was already undone.']);
            }
            $restored = 0;
            $images = MedicineImage::where('batch_id', $batch->id)->orderByDesc('id')->get();
            foreach ($images as $image) {
                $wasApproved = $image->status === MedicineImage::APPROVED;
                $old = $image->replaced_image_id ? MedicineImage::find($image->replaced_image_id) : null;
                $this->images->delete($image, $by, audit: false);
                if ($wasApproved && $old && $old->batch_id !== $batch->id && $old->status === MedicineImage::REJECTED && $old->review_note === "replaced by #{$image->id}") {
                    $old->forceFill(['status' => MedicineImage::APPROVED, 'review_note' => null])->save();
                    $restored++;
                }
            }
            Storage::disk('local')->deleteDirectory(self::tmpDir($batch));
            $batch->forceFill(['status' => 'undone', 'undone_at' => now()])->save();
            $this->audit->record('medicine_image.batch_undone', $by, null, "Picture batch #{$batch->id} undone: {$images->count()} removed, $restored earlier pictures restored", ['batch_id' => $batch->id, 'kind' => $batch->kind, 'removed' => $images->count(), 'restored' => $restored]);

            return $images->count();
        });
    }
}
