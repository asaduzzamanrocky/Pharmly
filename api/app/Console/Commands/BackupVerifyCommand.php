<?php

namespace App\Console\Commands;

use App\Services\Ops\OpsAlerts;
use Illuminate\Console\Command;
use PDO;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Proves the newest backup can be restored: the zip is checked, and its database dump is restored into a THROWAWAY database (a temporary
 * sqlite file, or a new MySQL / MariaDB database called pharmaflow_verify_<random> that is dropped afterwards). The shop's database is never
 * opened or changed. Prints PASS or FAIL; a FAIL also raises an alert.
 */
class BackupVerifyCommand extends Command
{
    protected $signature = 'backup:verify {file? : a backup zip (default: the newest in BACKUP_PATH)}';

    protected $description = 'Restore the newest backup into a throwaway database and report PASS or FAIL';

    /** Tables a restored shop database must have; users and migrations must not be empty. */
    private const REQUIRED = ['migrations', 'users', 'medicines', 'batches', 'stock_movements', 'sales', 'audit_logs', 'settings'];

    public function handle(OpsAlerts $alerts): int
    {
        $file = (string) ($this->argument('file') ?: $this->newest());
        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pf_verify_'.bin2hex(random_bytes(6));
        try {
            if ($file === '' || ! is_file($file)) {
                throw new \RuntimeException('No backup zip was found in '.config('backup.path').'.');
            }
            @mkdir($tmp, 0700, true);
            $zip = new ZipArchive;
            if ($zip->open($file, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
                throw new \RuntimeException('The zip file is damaged or not a zip.');
            }
            $dump = $zip->locateName('database.sqlite') !== false ? 'database.sqlite' : ($zip->locateName('database.sql') !== false ? 'database.sql' : null);
            if ($dump === null) {
                throw new \RuntimeException('There is no database dump in the zip.');
            }
            $private = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, 'private/')) {
                    $s = $zip->getStreamIndex($i);
                    if (! $s || stream_get_contents($s) === false) {
                        throw new \RuntimeException("A private file in the zip cannot be read: $name");
                    }
                    fclose($s);
                    $private++;
                }
            }
            if (! $zip->extractTo($tmp, [$dump])) {
                throw new \RuntimeException('The database dump could not be unpacked.');
            }
            $zip->close();
            $counts = $dump === 'database.sqlite' ? $this->verifySqlite($tmp.DIRECTORY_SEPARATOR.$dump) : $this->verifyMysql($tmp.DIRECTORY_SEPARATOR.$dump);
        } catch (\Throwable $e) {
            $this->line('FAIL: '.$e->getMessage());
            $alerts->raise('backup-verify', 'Backup verification FAILED', ($file !== '' ? basename($file).': ' : '').$e->getMessage());

            return self::FAILURE;
        } finally {
            foreach (glob($tmp.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
        $this->line('PASS: '.basename($file).' restores. '.implode(', ', array_map(fn ($t, $n) => "$t $n", array_keys($counts), $counts)).", private files $private.");

        return self::SUCCESS;
    }

    private function newest(): string
    {
        $all = glob(config('backup.path').DIRECTORY_SEPARATOR.'pharmaflow_*.zip') ?: [];
        sort($all);

        return (string) end($all);
    }

    /** @param  callable(string):?array  $query returns rows */
    private function check(callable $tables, callable $count): array
    {
        $have = $tables();
        $missing = array_diff(self::REQUIRED, $have);
        if ($missing) {
            throw new \RuntimeException('The restored database is missing tables: '.implode(', ', $missing));
        }
        $counts = [];
        foreach (self::REQUIRED as $t) {
            $counts[$t] = $count($t);
        }
        if ($counts['migrations'] === 0 || $counts['users'] === 0) {
            throw new \RuntimeException('The restored database has no users or no migration records.');
        }

        return $counts;
    }

    private function verifySqlite(string $path): array
    {
        $pdo = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $ok = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
        if ($ok !== 'ok') {
            throw new \RuntimeException("The restored database fails the integrity check: $ok");
        }
        $counts = $this->check(
            fn () => $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN),
            fn (string $t) => (int) $pdo->query("SELECT COUNT(*) FROM \"$t\"")->fetchColumn(),
        );
        $pdo = null;

        return $counts;
    }

    private function verifyMysql(string $path): array
    {
        $conn = config('database.connections.'.config('database.default'));
        if (! in_array($conn['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException('This is a MySQL dump but the app is not set up for MySQL: run it on the server that made it.');
        }
        $user = (string) (config('backup.verify_user') ?: $conn['username']);
        $password = (string) (config('backup.verify_user') ? config('backup.verify_password') : $conn['password']);
        $db = 'pharmaflow_verify_'.bin2hex(random_bytes(4));
        if ($db === $conn['database']) {
            throw new \RuntimeException('Refusing to use the shop database.');
        }
        $run = function (array $args, $input = null) use ($conn, $user, $password): string {
            $p = new Process(array_merge([config('backup.mysql') ?: 'mysql', '--host='.$conn['host'], '--port='.$conn['port'], '--protocol=tcp', '--user='.$user, '--batch', '--skip-column-names'], $args), null, ['MYSQL_PWD' => $password]);
            $p->setTimeout(1800);
            if ($input !== null) {
                $p->setInput($input);
            }
            $p->run();
            if (! $p->isSuccessful()) {
                throw new \RuntimeException('mysql: '.mb_substr(trim($p->getErrorOutput()) ?: 'failed (set BACKUP_MYSQL to its full path)', 0, 300));
            }

            return trim($p->getOutput());
        };

        $run(['--execute=CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4']);
        try {
            $in = fopen($path, 'r');
            $run([$db], $in);
            fclose($in);

            return $this->check(
                fn () => preg_split('/\R/', $run(['--execute=SHOW TABLES', $db])) ?: [],
                fn (string $t) => (int) $run(['--execute=SELECT COUNT(*) FROM `'.$t.'`', $db]),
            );
        } finally {
            $run(['--execute=DROP DATABASE IF EXISTS `'.$db.'`']);
        }
    }
}
