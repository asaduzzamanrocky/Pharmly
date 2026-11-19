<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\ControlledList;
use App\Services\Import\CatalogueImporter;
use App\Services\Import\RowReader;
use Illuminate\Console\Command;

class MedicineImportCommand extends Command
{
    protected $signature = 'medicine:import
        {file : CSV or XLSX file with a header row}
        {--map= : JSON file that maps our fields to the file\'s column names (otherwise the columns are recognised by name)}
        {--sheet= : Sheet name of an XLSX file (default: the first sheet)}
        {--dry-run : Same as the default: read, check and report; change nothing}
        {--apply : Really import. Without it only a DRY RUN is done: the file is read and checked and nothing is changed}
        {--errors-dir= : Where the errors file and the review file are written (default: storage/app/private/imports)}';

    protected $description = 'Import the master medicine catalogue (CSV / XLSX). Dry run by default; --apply writes, in one transaction. Creates no stock.';

    public function handle(CatalogueImporter $importer): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->components->error("File not found: $file");

            return self::FAILURE;
        }
        $type = RowReader::typeOf($file);
        if (! $type) {
            $this->components->error('Only .csv and .xlsx files can be imported.');

            return self::FAILURE;
        }
        if (! app(ControlledList::class)->officialLoaded()) {
            $this->components->warn('Controlled list not loaded from an official source. Only medicines the file itself marks controlled, and generics already on the list, are recognised as controlled.');
        }

        try {
            $info = RowReader::inspect($file, $type, $this->option('sheet') ?: null, 5);
        } catch (\Throwable $e) {
            $this->components->error('The file cannot be read: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->line("File type: {$info['type']}".($info['sheets'] ? ', sheets: '.implode(', ', $info['sheets']).' (reading "'.$info['sheet'].'")' : '').", data rows: {$info['rows']}");
        $this->line('Columns: '.implode(' | ', $info['columns']));

        $map = $importer->suggestMapping($info['columns']);
        if ($mapFile = $this->option('map')) {
            $given = is_file($mapFile) ? json_decode((string) file_get_contents($mapFile), true) : null;
            if (! is_array($given)) {
                $this->components->error("The mapping file is missing or is not valid JSON: $mapFile");

                return self::FAILURE;
            }
            $map = $given;
        }
        $this->newLine();
        $this->table(['Our field', 'File column'], collect(CatalogueImporter::FIELDS)->map(fn ($label, $field) => [$label, $map[$field] ?? '(not in the file)'])->values()->all());

        $apply = (bool) $this->option('apply');
        $dir = $this->option('errors-dir') ?: storage_path('app/private/imports');
        is_dir($dir) || mkdir($dir, 0775, true);
        $stamp = now()->format('Ymd-His');
        $opts = ['dry_run' => ! $apply, 'sheet' => $info['sheet'], 'errors_file' => "$dir/import-errors-$stamp.csv", 'review_file' => "$dir/import-review-$stamp.csv",
            'progress' => fn (int $n) => $this->line("  ...$n rows read")];

        $this->components->info($apply ? 'Importing (one transaction)...' : 'DRY RUN: nothing will be saved.');
        try {
            $r = $importer->run($file, $type, $map, $opts);
        } catch (\RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($apply) {
            app(AuditLogger::class)->record('medicine_import.applied', null, null, 'Catalogue imported from the command line: '.basename($file).", {$r['created']} created, {$r['updated']} updated", [
                'file' => basename($file), 'file_hash' => hash_file('sha256', $file), 'rows_read' => $r['rows_read'], 'created' => $r['created'], 'updated' => $r['updated'],
                'skipped' => $r['skipped'], 'flagged_not_in_latest_list' => $r['flagged_not_in_latest_list'], 'via' => 'artisan medicine:import --apply',
            ], 'system', 'artisan');
        }
        $this->report($r, $apply);
        $this->line("Errors file (rows NOT imported): {$opts['errors_file']}");
        $this->line("Review file (imported, but check them): {$opts['review_file']}");
        $apply || $this->components->warn('Nothing was changed. Run again with --apply to import.');

        return self::SUCCESS;
    }

    private function report(array $r, bool $apply): void
    {
        $this->table(['Result', 'Rows'], [
            ['rows read', $r['rows_read']],
            ['rows that can be imported', $r['rows_ok']],
            ['medicines they make (split rows make several)', $r['medicines']],
            [$apply ? 'created' : 'would create', $apply ? $r['created'] : $r['would_create']],
            [$apply ? 'updated' : 'would update', $apply ? $r['updated'] : $r['would_update']],
            ['unchanged', $r['unchanged']],
            ['rows not imported (bad rows)', $r['skipped']],
            ['new generics', $r['new_generics']],
            ['new manufacturers', $r['new_manufacturers']],
            ['new categories', $r['new_categories']],
            ['new units', $r['new_units']],
            ['distinct dosage forms', $r['dosage_forms']],
            ['updates that change the price of a medicine with stock', $r['price_changes_with_stock']],
            [$apply ? 'flagged "not in latest list"' : 'would be flagged "not in latest list"', $apply ? $r['flagged_not_in_latest_list'] : $r['would_flag_not_in_latest_list']],
            ['stock, batches or movements created', 'none (the import never creates stock)'],
        ]);
        foreach ($r['errors'] as $reason => $info) {
            $this->line(sprintf('  not imported, %d: %s (e.g. lines %s)', $info['count'], $reason, implode(', ', $info['lines'])));
        }
        $this->line(sprintf('  imported but to check: %d rows split into several medicines, %d prices of 50,000 BDT or more, %d single packs of 50 or more that may be a box of strips, %d pack sizes not worked out, %d pack prices that do not match, %d rows without a strength, %d needing controlled review',
            $r['review']['split_row'], $r['review']['high_price'], $r['review']['maybe_box'], $r['review']['pack_gap'], $r['review']['price_warning'], $r['review']['no_strength'], $r['review']['controlled_review']));
    }
}
