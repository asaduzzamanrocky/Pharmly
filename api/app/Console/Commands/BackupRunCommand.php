<?php

namespace App\Console\Commands;

use App\Services\Ops\OpsAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Backs up the database and the private files (prescription images) into one zip in a configurable folder,
 * then keeps only the newest N backups. Local only: nothing is uploaded anywhere (copy the folder off the
 * machine yourself, see docs/setup.md and docs/deploy.md).
 */
class BackupRunCommand extends Command
{
    protected $signature = 'backup:run {--keep= : How many backups to keep (default from config)} {--no-files : Database only} {--tiered : After the backup also REPORT what the tiered retention rule would delete (7 daily, 4 weekly, 3 monthly)} {--apply : Only with --tiered: really delete those}';

    protected $description = 'Back up the database and private storage to the backup folder';

    public function handle(): int
    {
        $dir = config('backup.path');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Cannot create the backup folder: $dir");
            app(OpsAlerts::class)->raise('backup-run', 'The backup FAILED', 'The backup folder cannot be created.');

            return self::FAILURE;
        }

        $stamp = now(config('app.shop_timezone'))->format('Y-m-d_His');
        $dump = $dir.DIRECTORY_SEPARATOR."db_$stamp.sql";
        $zipPath = $dir.DIRECTORY_SEPARATOR."pharmaflow_$stamp.zip";

        try {
            $dbName = $this->dumpDatabase($dump);
        } catch (\Throwable $e) {
            @unlink($dump);
            $this->error('Database dump failed: '.$e->getMessage());
            app(OpsAlerts::class)->raise('backup-run', 'The backup FAILED', 'The database dump failed: '.mb_substr($e->getMessage(), 0, 200));

            return self::FAILURE;
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($dump);
            $this->error("Cannot create $zipPath");
            app(OpsAlerts::class)->raise('backup-run', 'The backup FAILED', 'The zip file could not be created.');

            return self::FAILURE;
        }
        $zip->addFile($dump, $dbName);
        $files = 0;
        if (! $this->option('no-files')) {
            $root = storage_path('app/private');
            if (is_dir($root)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $file) {
                    if ($file->isFile()) {
                        $zip->addFile($file->getPathname(), 'private/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1)));
                        $files++;
                    }
                }
            }
        }
        $closed = $zip->close();
        @unlink($dump);
        if (! $closed || ! is_file($zipPath)) {
            $this->error("Cannot write $zipPath (is the disk full?)");
            app(OpsAlerts::class)->raise('backup-run', 'The backup FAILED', 'The zip file could not be written (disk full?).');

            return self::FAILURE;
        }
        app(OpsAlerts::class)->clear('backup-run');

        $kept = $this->prune((int) ($this->option('keep') ?: config('backup.keep')));
        if ($this->option('tiered')) {
            $this->call('backup:prune', $this->option('apply') ? ['--apply' => true] : []);
        }
        $this->info(sprintf('Backup written: %s (%s KB, %d private files). Kept %d backup(s).', $zipPath, number_format(filesize($zipPath) / 1024, 1), $files, $kept));

        return self::SUCCESS;
    }

    /** Writes the dump and returns the name it gets inside the zip. */
    private function dumpDatabase(string $target): string
    {
        $conn = config('database.default');
        $cfg = config("database.connections.$conn");

        if ($cfg['driver'] === 'sqlite') {
            $db = $cfg['database'];
            if ($db === ':memory:' || ! is_file($db)) {
                throw new \RuntimeException('The sqlite database is not a file, nothing to back up.');
            }
            copy($db, $target);

            return 'database.sqlite';
        }

        if (! in_array($cfg['driver'], ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException("Unsupported database driver {$cfg['driver']}");
        }

        $bin = config('backup.mysqldump') ?: 'mysqldump';
        $args = [$bin, '--single-transaction', '--routines', '--triggers', '--host='.$cfg['host'], '--port='.$cfg['port'], '--user='.$cfg['username'], '--result-file='.$target, $cfg['database']];
        // The password goes in the environment, not on the command line (visible in process lists).
        $p = new Process($args, null, ['MYSQL_PWD' => (string) $cfg['password']]);
        $p->setTimeout(600);
        $p->run();
        if (! $p->isSuccessful() || ! is_file($target) || filesize($target) === 0) {
            throw new \RuntimeException(trim($p->getErrorOutput()) ?: 'mysqldump failed (set BACKUP_MYSQLDUMP to its full path)');
        }
        DB::disconnect();

        return 'database.sql';
    }

    /** Deletes the oldest backups beyond $keep; returns how many remain. */
    private function prune(int $keep): int
    {
        $all = glob(config('backup.path').DIRECTORY_SEPARATOR.'pharmaflow_*.zip') ?: [];
        sort($all); // names carry the timestamp
        $keep = max(1, $keep);
        foreach (array_slice($all, 0, max(0, count($all) - $keep)) as $old) {
            @unlink($old);
        }

        return min(count($all), $keep);
    }
}
