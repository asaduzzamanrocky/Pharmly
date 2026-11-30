<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Images\ImageSettings;
use App\Services\Images\OpenImageFetcher;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Looks for openly licensed pictures through the official Wikimedia Commons API (and DailyMed only with a recorded legal clearance). Dry run unless
 * --apply. Whatever is kept waits in the picture review queue: nothing is approved or shown automatically. Never scraping, never search engines.
 */
class ImagesFetchOpenCommand extends Command
{
    protected $signature = 'images:fetch-open {--generic=* : generic ids (default: generics of active medicines, stocked ones first)} {--limit=10 : most generics to ask about} {--source=* : wikimedia_commons and / or dailymed (default both)} {--apply : download and store what passes, as pending (without it nothing is downloaded or stored)} {--user= : e-mail of the Admin who runs it (needed with --apply)} {--contact= : website or e-mail for the User-Agent, saved for next time}';

    protected $description = 'Fetch openly licensed medicine pictures from Wikimedia Commons (dry run first; everything stays pending until approved)';

    public function handle(OpenImageFetcher $fetcher, ImageSettings $settings): int
    {
        $by = null;
        if ($this->option('user')) {
            $by = User::where('email', (string) $this->option('user'))->first();
        }
        if ($this->option('apply') && (! $by || ! $by->hasRole('Admin'))) {
            $this->components->error('--apply needs --user=<e-mail of an Admin>.');

            return self::FAILURE;
        }
        if ($contact = trim((string) $this->option('contact'))) {
            $settings->set('images_fetch_contact', mb_substr($contact, 0, 200));
        }

        try {
            $batch = $fetcher->run([
                'apply' => (bool) $this->option('apply'),
                'generic_ids' => array_map('intval', (array) $this->option('generic')) ?: null,
                'limit' => (int) $this->option('limit'),
                'sources' => (array) $this->option('source') ?: ['wikimedia_commons', 'dailymed'],
            ], $by);
        } catch (ValidationException $e) {
            $this->components->error((string) collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->table(['Generic', 'Result', 'Licence', 'Match', 'Why', 'Title'], array_map(fn ($r) => [$r['generic'], $r['result'], $r['licence'], $r['confidence'] ?: '-', mb_strimwidth($r['reason'], 0, 60, '...'), mb_strimwidth($r['title'], 0, 50, '...')], $batch->report ?? []));
        $c = $batch->counts;
        $this->line("Generics asked: {$c['generics']}. Pictures looked at: {$c['fetched']}. Stored: {$c['kept']}. Would keep (dry run): {$c['would_keep']}. Refused: {$c['rejected']}. Skipped: {$c['skipped']}. Errors: {$c['errors']}.");
        foreach ($c['notes'] as $note) {
            $this->components->warn($note);
        }
        $this->line('Report: storage/app/private/'.$batch->report_path);
        $this->line($this->option('apply') ? 'What was stored is PENDING: approve it in Admin > Inventory > Picture review before it is shown.' : 'Dry run: nothing was downloaded or stored. Run again with --apply --user=<email>.');

        return self::SUCCESS;
    }
}
