<?php

namespace App\Console\Commands;

use App\Services\MedicineImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Deletes bulk-upload previews that were never applied (older than a day). Pictures that belong to a medicine are never touched. */
class MedicineImagesCleanCommand extends Command
{
    protected $signature = 'images:clean-temp {--hours=24 : Age after which a preview folder is deleted}';

    protected $description = 'Delete old bulk-upload preview pictures';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $limit = now()->subHours((int) $this->option('hours'))->getTimestamp();
        $removed = 0;
        foreach ($disk->directories(MedicineImages::TMP) as $dir) {
            $newest = 0;
            foreach ($disk->files($dir) as $f) {
                $newest = max($newest, $disk->lastModified($f));
            }
            if ($newest < $limit) {
                $disk->deleteDirectory($dir);
                $removed++;
            }
        }
        $this->components->info("Removed $removed old preview folder(s).");

        return self::SUCCESS;
    }
}
