<?php

namespace App\Console\Commands;

use App\Services\Ops\BackupRetention;
use Illuminate\Console\Command;

/**
 * Tiered backup retention (the latest 7 daily, 4 weekly and 3 monthly backups; set in config/backup.php). A DRY RUN by default: it only lists what it
 * would delete. Pass --apply to really delete. Nothing is ever deleted without that flag.
 */
class BackupPruneCommand extends Command
{
    protected $signature = 'backup:prune {--apply : Really delete the backups the rule does not keep (without it this is only a report)}';

    protected $description = 'Report (or with --apply, delete) backups the tiered retention rule does not keep: dry run by default';

    public function handle(): int
    {
        $dir = (string) config('backup.path');
        $files = glob($dir.DIRECTORY_SEPARATOR.'pharmaflow_*.zip') ?: [];
        $r = config('backup.retention');
        $plan = (new BackupRetention((int) $r['daily'], (int) $r['weekly'], (int) $r['monthly']))->plan($files);

        $this->line(sprintf('Rule: keep the newest backup of the last %d days, %d weeks and %d months (and always the newest one).', $r['daily'], $r['weekly'], $r['monthly']));
        $this->line(sprintf('%d backup(s) in %s: %d kept, %d would be deleted, %d not touched (name has no timestamp).', count($files), $dir, count($plan['keep']), count($plan['delete']), count($plan['untouched'])));
        foreach ($plan['delete'] as $path) {
            $this->line(($this->option('apply') ? '  deleting  ' : '  would delete  ').basename($path));
        }

        if (! $this->option('apply')) {
            $this->components->info('Dry run: nothing was deleted. Run with --apply to delete.');

            return self::SUCCESS;
        }
        foreach ($plan['delete'] as $path) {
            @unlink($path);
        }
        $this->components->info(count($plan['delete']).' backup(s) deleted.');

        return self::SUCCESS;
    }
}
