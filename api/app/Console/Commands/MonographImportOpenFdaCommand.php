<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\OpenFdaImporter;
use Illuminate\Console\Command;

/** Drafts generic monographs from the public-domain US FDA drug labels (openFDA). Dry run unless --apply. Every result is a DRAFT for a pharmacist to review. */
class MonographImportOpenFdaCommand extends Command
{
    protected $signature = 'monograph:import-openfda {--generic=* : generic ids (default: generics of active medicines without a monograph)} {--limit=10 : most generics to ask about} {--apply : save the drafts (without it nothing is saved)} {--user= : e-mail of the Admin or Pharmacist who runs it (needed with --apply)}';

    protected $description = 'Draft generic monographs from openFDA drug labels (dry run first; every draft needs a pharmacist review)';

    public function handle(OpenFdaImporter $importer): int
    {
        $by = null;
        if ($this->option('apply')) {
            $by = User::where('email', (string) $this->option('user'))->first();
            if (! $by || ! $by->hasAnyRole(['Admin', 'Pharmacist'])) {
                $this->components->error('--apply needs --user=<e-mail of an Admin or a Pharmacist>.');

                return self::FAILURE;
            }
        }
        $ids = array_map('intval', (array) $this->option('generic')) ?: null;
        $rows = $importer->run($ids, (int) $this->option('limit'), (bool) $this->option('apply'), $by);

        $this->table(['Generic', 'Label found', 'Sections', 'Saved', 'Note'], array_map(fn ($r) => [$r['generic'], $r['found'] ? 'yes' : 'no', implode(', ', $r['sections']), $r['saved'] ? 'draft saved' : '-', $r['note'] ?? ''], $rows));
        $this->line($this->option('apply') ? 'Drafts were saved. They are NOT shown to customers until a pharmacist marks them reviewed.' : 'Dry run: nothing was saved. Run again with --apply --user=<email> to save the drafts.');

        return self::SUCCESS;
    }
}
