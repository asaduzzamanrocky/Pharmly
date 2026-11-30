<?php

namespace App\Console\Commands;

use App\Models\Medicine;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MedicineImageMatcher;
use App\Services\MedicineImages;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Imports medicine pictures from a LOCAL folder that a manufacturer or distributor has given the shop permission to use. Nothing is downloaded: the
 * command only reads files already on this computer. A "source and permission" note is required to save and is written to the audit log with the
 * counts. Dry run unless --apply. Pictures go through the same checks and resizing as every other photo.
 *
 * Matching: an optional CSV (columns file, and medicine_id or barcode) decides first; otherwise the file name (a barcode, or the medicine name with an
 * optional strength) as in the bulk attach tool. Only a single clear match is attached.
 */
class MedicineImagesImportCommand extends Command
{
    protected $signature = 'medicine:images-import {folder : a folder of pictures on this computer} {--csv= : optional CSV with columns file and medicine_id or barcode} {--source= : who gave you these pictures and under what permission (required with --apply)} {--replace : replace a photo a medicine already has} {--apply : save (without it nothing is saved)} {--user= : e-mail of the Admin or Manager who runs it (required with --apply)}';

    protected $description = 'Import medicine pictures a manufacturer or distributor gave the shop permission to use (local folder, dry run first, source note in the audit log)';

    public const MAX_FILES = 500;

    public function handle(MedicineImageMatcher $matcher, MedicineImages $images, AuditLogger $audit): int
    {
        $folder = (string) $this->argument('folder');
        if (! is_dir($folder)) {
            $this->components->error('That folder does not exist on this computer. Nothing is downloaded: copy the pictures to a folder first.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');
        $source = trim((string) $this->option('source'));
        $by = null;
        if ($apply) {
            if (mb_strlen($source) < 10) {
                $this->components->error('--source is required with --apply: say who gave you these pictures and under what permission (at least 10 characters).');

                return self::FAILURE;
            }
            $by = User::where('email', (string) $this->option('user'))->first();
            if (! $by || ! $by->hasAnyRole(['Admin', 'Manager'])) {
                $this->components->error('--apply needs --user=<e-mail of an Admin or a Manager>.');

                return self::FAILURE;
            }
        }

        $map = $this->csv((string) $this->option('csv'));
        $files = array_values(array_filter(scandir($folder) ?: [], fn ($f) => preg_match('/\.(png|jpe?g|webp)$/i', $f) && is_file($folder.DIRECTORY_SEPARATOR.$f)));
        if (count($files) > self::MAX_FILES) {
            $this->components->error('At most '.self::MAX_FILES.' pictures per run. Split the folder.');

            return self::FAILURE;
        }

        $rows = [];
        $done = $skipped = $failed = 0;
        $seen = [];
        foreach ($files as $file) {
            $path = $folder.DIRECTORY_SEPARATOR.$file;
            $medicine = null;
            $note = '';
            if (isset($map[mb_strtolower($file)])) {
                $m = $map[mb_strtolower($file)];
                $medicine = ! empty($m['medicine_id']) ? Medicine::find((int) $m['medicine_id']) : (! empty($m['barcode']) ? Medicine::where('barcode', $m['barcode'])->first() : null);
                $note = $medicine ? 'matched by the CSV' : 'the CSV row points to no medicine';
            } else {
                $res = $matcher->match($file);
                $medicine = $res['status'] === 'matched' ? Medicine::find($res['medicines'][0]['id']) : null;
                $note = $res['status'] === 'matched' ? 'matched by '.$res['by'] : ($res['status'] === 'ambiguous' ? 'several medicines match: add it to the CSV' : 'no medicine matches the file name');
            }
            if (! $medicine) {
                $rows[] = [$file, '-', 'not matched', $note];
                $failed++;

                continue;
            }
            if (isset($seen[$medicine->id])) {
                $rows[] = [$file, "{$medicine->name} {$medicine->strength}", 'skipped', 'another file already goes to this medicine'];
                $skipped++;

                continue;
            }
            if (! $this->option('replace') && $images->approvedFor($medicine)) {
                $rows[] = [$file, "{$medicine->name} {$medicine->strength}", 'skipped', 'already has a photo (use --replace)'];
                $skipped++;

                continue;
            }
            try {
                $bytes = (string) file_get_contents($path);
                if (strlen($bytes) > MedicineImages::MAX_KB * 1024) {
                    throw ValidationException::withMessages(['file' => 'The picture is larger than '.(MedicineImages::MAX_KB / 1024).' MB.']);
                }
                $processed = $images->process($bytes, modern: $apply);
            } catch (ValidationException $e) {
                $rows[] = [$file, "{$medicine->name} {$medicine->strength}", 'refused', (string) collect($e->errors())->flatten()->first()];
                $failed++;

                continue;
            }
            $seen[$medicine->id] = true;
            if ($apply) {
                $images->attach($medicine, $processed, $by, null, null, 'import', audit: false,
                    provenance: ['source' => 'manufacturer_permission', 'review_note' => mb_substr($source, 0, 500)], original: $bytes);
            }
            $rows[] = [$file, "{$medicine->name} {$medicine->strength}", $apply ? 'attached' : 'would attach', $note];
            $done++;
        }

        $this->table(['File', 'Medicine', 'Result', 'Note'], $rows);
        if ($apply) {
            $audit->record('medicine_image.import', $by, null, "Medicine pictures imported from a folder: $done attached, $skipped skipped, $failed not used", [
                'attached' => $done, 'skipped' => $skipped, 'not_used' => $failed, 'source_note' => mb_substr($source, 0, 300), 'folder' => basename($folder), 'csv' => $this->option('csv') ? basename((string) $this->option('csv')) : null, 'replace' => (bool) $this->option('replace'),
            ]);
            $this->line("Done: $done attached. The source note was written to the audit log.");
        } else {
            $this->line("Dry run: $done would be attached, $skipped skipped, $failed not used. Nothing was saved. Run again with --apply --source=\"...\" --user=<email>.");
        }

        return self::SUCCESS;
    }

    /** @return array<string,array<string,string>> lower-case file name => row */
    private function csv(string $path): array
    {
        if ($path === '' || ! is_file($path)) {
            return [];
        }
        $out = [];
        $h = fopen($path, 'r');
        $head = fgetcsv($h) ?: [];
        $head = array_map(fn ($x) => mb_strtolower(trim((string) $x)), $head);
        while (($row = fgetcsv($h)) !== false) {
            $assoc = array_combine($head, array_pad($row, count($head), '')) ?: [];
            if (! empty($assoc['file'])) {
                $out[mb_strtolower(trim($assoc['file']))] = $assoc;
            }
        }
        fclose($h);

        return $out;
    }
}
