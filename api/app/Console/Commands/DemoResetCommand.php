<?php

namespace App\Console\Commands;

use App\Support\Demo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Wipe the demo database and the demo uploads and build the fake pharmacy again (demo mode and a *_demo database only)';

    public function handle(): int
    {
        if (! Demo::enabled() || ! Demo::databaseIsDemo()) {
            $this->components->error('Refused: demo:reset runs only with DEMO_MODE=true and a database whose name ends in "_demo".');

            return self::FAILURE;
        }

        $this->components->info('Resetting the demo...');
        $this->wipeUploads();
        $this->wipeDatabase();
        $this->call('demo:seed');
        $this->call('cache:clear');

        return self::SUCCESS;
    }

    /**
     * The demo runs on MariaDB: every table is dropped and rebuilt (migrate:fresh). SQLite (only the automated tests) cannot VACUUM inside a test
     * transaction, so there the rows of every table are deleted instead.
     */
    private function wipeDatabase(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->call('migrate:fresh', ['--force' => true]);

            return;
        }
        DB::statement('PRAGMA defer_foreign_keys = ON');       // inside the test transaction a plain FOREIGN_KEYS=OFF has no effect
        foreach (DB::select("select name from sqlite_master where type = 'table' and name not in ('migrations', 'sqlite_sequence')") as $t) {
            if ($t->name !== 'controlled_drug_register') {      // append-only: its triggers refuse a DELETE (the demo's MariaDB path drops the table instead)
                DB::table($t->name)->delete();
            }
        }
    }

    /** Uploads (prescriptions are blocked, but photos and logos can be uploaded) live under storage/app: wiped only in the demo's own storage folder. */
    private function wipeUploads(): void
    {
        if (! Demo::storageIsDemo()) {
            $this->components->warn('Uploads were not wiped: this storage folder is not the demo\'s own (deploy/demo/data/).');

            return;
        }
        foreach (['private', 'public'] as $dir) {
            $path = storage_path('app/'.$dir);
            if (is_dir($path)) {
                foreach (File::directories($path) as $d) {
                    File::deleteDirectory($d);
                }
                foreach (File::files($path) as $f) {
                    if ($f->getFilename() !== '.gitignore') {
                        File::delete($f->getPathname());
                    }
                }
            }
        }
        $this->line('Uploads wiped.');
    }
}
