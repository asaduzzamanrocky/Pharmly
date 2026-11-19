<?php

namespace App\Console\Commands;

use App\Services\AuditScrubber;
use Illuminate\Console\Command;

class AuditScrubCommand extends Command
{
    protected $signature = 'audit:scrub {--days= : Override the setting audit_retention_days (never below 90)} {--dry-run : Count what would change, change nothing}';

    protected $description = 'Remove personal free text from old audit entries (the entries are never deleted)';

    public function handle(AuditScrubber $scrubber): int
    {
        $r = $scrubber->run($this->option('days') !== null ? (int) $this->option('days') : null, (bool) $this->option('dry-run'));
        $this->components->info(sprintf('%s: %d old audit entries checked (before %s), %d %s.', $this->option('dry-run') ? 'Dry run' : 'Done', $r['checked'], $r['cutoff'], $r['scrubbed'], $this->option('dry-run') ? 'would change' : 'changed'));

        return self::SUCCESS;
    }
}
