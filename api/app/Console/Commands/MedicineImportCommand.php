<?php

namespace App\Console\Commands;

use App\Services\ControlledList;
use App\Services\MedicineImporter;
use Illuminate\Console\Command;

class MedicineImportCommand extends Command
{
    protected $signature = 'medicine:import
        {file : CSV file with a header row}
        {--map= : JSON file that maps our fields to the CSV column names}
        {--dry-run : Read and check the file, report what would happen, change nothing}
        {--unit=Tablet : Unit used when a row has no unit}';

    protected $description = 'Import the master medicine catalogue from a CSV file (re-running updates, never duplicates)';

    public function handle(MedicineImporter $importer): int
    {
        $file = (string) $this->argument('file');
        if (! app(ControlledList::class)->officialLoaded()) {
            $this->components->warn('Controlled list not loaded from an official source. Medicines flagged controlled in the file stay controlled, but nothing else is recognised.');
        }
        if (! is_file($file)) {
            $this->components->error("File not found: $file");

            return self::FAILURE;
        }

        $map = [];
        if ($mapFile = $this->option('map')) {
            $map = is_file($mapFile) ? json_decode((string) file_get_contents($mapFile), true) : null;
            if (! is_array($map)) {
                $this->components->error("The mapping file is missing or is not valid JSON: $mapFile");

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $this->components->warn('Only import a catalogue you have the right to use. Never scrape a website without permission.');
        $this->line($dry ? 'Dry run: nothing will be saved.' : 'Importing...');

        try {
            $r = $importer->import($file, $map, $dry, (string) $this->option('unit'), fn (int $line) => $this->line("  ...line $line"));
        } catch (\RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Result', 'Rows'], [
            [$dry ? 'would create' : 'created', $r['created']],
            [$dry ? 'would update' : 'updated', $r['updated']],
            ['unchanged', $r['unchanged']],
            ['skipped', $r['skipped']],
        ]);

        foreach ($r['reasons'] as $reason => $info) {
            $this->line(sprintf('  skipped %d: %s (e.g. lines %s)', $info['count'], $reason, implode(', ', $info['examples'])));
        }

        return self::SUCCESS;
    }
}
