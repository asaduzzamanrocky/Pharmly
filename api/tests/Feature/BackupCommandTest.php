<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/** backup:run on a file database (no RefreshDatabase: it needs its own connection). */
class BackupCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pf_bk_'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        $this->rm($this->dir);
        parent::tearDown();
    }

    private function rm(string $dir): void
    {
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            is_dir($f) ? $this->rm($f) : @unlink($f);
        }
        @rmdir($dir);
    }

    private function useSqliteFile(): string
    {
        $db = $this->dir.DIRECTORY_SEPARATOR.'shop.sqlite';
        file_put_contents($db, 'sqlite-bytes');
        config([
            'database.default' => 'bk',
            'database.connections.bk' => ['driver' => 'sqlite', 'database' => $db, 'prefix' => '', 'foreign_key_constraints' => false],
            'backup.path' => $this->dir.DIRECTORY_SEPARATOR.'out',
        ]);

        return $db;
    }

    public function test_backup_zips_the_database_and_private_files_and_keeps_only_the_newest(): void
    {
        $this->useSqliteFile();
        $private = storage_path('app/private/_backup_test');
        @mkdir($private, 0775, true);
        file_put_contents($private.'/rx.txt', 'prescription');

        foreach (['2020-01-0%d_000000'] as $pattern) {
            @mkdir(config('backup.path'), 0775, true);
            for ($i = 1; $i <= 5; $i++) {
                touch(config('backup.path').DIRECTORY_SEPARATOR.'pharmaflow_'.sprintf($pattern, $i).'.zip');
            }
        }

        $this->artisan('backup:run', ['--keep' => 3])->assertSuccessful();
        $zips = glob(config('backup.path').DIRECTORY_SEPARATOR.'pharmaflow_*.zip');
        $this->assertCount(3, $zips);
        $newest = collect($zips)->sort()->last();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($newest));
        $this->assertNotFalse($zip->locateName('database.sqlite'));
        $this->assertNotFalse($zip->locateName('private/_backup_test/rx.txt'));
        $zip->close();

        $this->artisan('backup:run', ['--keep' => 3, '--no-files' => true])->assertSuccessful();
        $latest = collect(glob(config('backup.path').DIRECTORY_SEPARATOR.'pharmaflow_*.zip'))->sort()->last();
        $zip->open($latest);
        $this->assertFalse($zip->locateName('private/_backup_test/rx.txt'));
        $zip->close();

        @unlink($private.'/rx.txt');
        @rmdir($private);
        foreach (glob(config('backup.path').DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir(config('backup.path'));
    }

    public function test_a_failed_dump_returns_failure_and_deletes_no_old_backup(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        config(['backup.path' => $this->dir.DIRECTORY_SEPARATOR.'out2']);   // the in-memory test database cannot be backed up
        @mkdir(config('backup.path'));
        $old = config('backup.path').DIRECTORY_SEPARATOR.'pharmaflow_2020-01-01_000000.zip';
        touch($old);
        $this->artisan('backup:run')->assertFailed();
        $this->assertFileExists($old);
        @unlink($old);
        @rmdir(config('backup.path'));
    }

    public function test_the_nightly_backup_is_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");
        $this->assertStringContainsString('backup:run', $events);
    }
}
