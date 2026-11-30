<?php

namespace Tests\Feature;

use App\Services\Ops\OpsAlerts;
use App\Services\Ops\OpsStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PDO;
use Tests\TestCase;
use ZipArchive;

/** backup:verify (restore into a throwaway database), ops:check alerts and GET /health/details. Mail is faked: nothing is sent. */
class BackupVerifyAndAlertsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pf_bv_'.uniqid();
        mkdir($this->dir.DIRECTORY_SEPARATOR.'out', 0775, true);
        config(['backup.path' => $this->dir.DIRECTORY_SEPARATOR.'out', 'monitoring.alert_email' => 'owner@example.test']);
        Mail::fake();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/out/*') ?: [] as $f) {
            @unlink($f);
        }
        @unlink($this->dir.'/shop.sqlite');
        @rmdir($this->dir.'/out');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function shopDatabase(bool $withUser = true): void
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'shop.sqlite';
        $pdo = new PDO('sqlite:'.$path);
        foreach (['migrations', 'users', 'medicines', 'batches', 'stock_movements', 'sales', 'audit_logs', 'settings'] as $t) {
            $pdo->exec("CREATE TABLE $t (id INTEGER PRIMARY KEY)");
        }
        $pdo->exec('INSERT INTO migrations (id) VALUES (1)');
        if ($withUser) {
            $pdo->exec('INSERT INTO users (id) VALUES (1)');
        }
        $pdo = null;
        config(['database.default' => 'bk', 'database.connections.bk' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '']]);
    }

    private function verify(): array
    {
        $code = Artisan::call('backup:verify');

        return [$code, Artisan::output()];
    }

    public function test_a_real_backup_restores_and_passes(): void
    {
        $this->shopDatabase();
        $this->artisan('backup:run', ['--no-files' => true])->assertSuccessful();
        [$code, $out] = $this->verify();
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('PASS: pharmaflow_', $out);
        $this->assertStringContainsString('users 1', $out);
        Mail::assertNothingOutgoing();
    }

    public function test_missing_damaged_empty_or_incomplete_backups_fail_and_alert(): void
    {
        [$code, $out] = $this->verify();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('FAIL: No backup zip', $out);

        file_put_contents($this->dir.'/out/pharmaflow_2026-01-01_000000.zip', 'not a zip');
        $this->assertStringContainsString('damaged or not a zip', $this->verify()[1]);

        $zip = new ZipArchive;
        $zip->open($this->dir.'/out/pharmaflow_2026-01-02_000000.zip', ZipArchive::CREATE);
        $zip->addFromString('database.sqlite', 'garbage that is not a database');
        $zip->close();
        $this->assertStringStartsWith('FAIL:', trim($this->verify()[1]));

        $this->shopDatabase(withUser: false);
        $this->travel(1)->seconds();
        $this->artisan('backup:run', ['--no-files' => true])->assertSuccessful();
        $this->assertStringContainsString('no users', $this->verify()[1]);
        $this->assertGreaterThan(0, count(glob($this->dir.'/out/*.zip')), 'verifying never deletes a backup');
    }

    public function test_alerts_are_logged_mailed_once_and_again_only_after_the_problem_was_gone(): void
    {
        $alerts = app(OpsAlerts::class);
        $this->assertTrue($alerts->raise('disk', 'Disk space is low', '3% free'));
        $this->assertFalse($alerts->raise('disk', 'Disk space is low', '3% free'), 'not repeated within the window');
        $alerts->clear('disk');
        $this->assertTrue($alerts->raise('disk', 'Disk space is low', '2% free'));
    }

    public function test_ops_check_reports_a_missing_backup_a_stalled_queue_and_low_disk(): void
    {
        config(['backup.enabled' => true, 'queue.default' => 'database', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE jobs (id INTEGER PRIMARY KEY, reserved_at INTEGER, available_at INTEGER)');
        DB::table('jobs')->insert(['id' => 1, 'reserved_at' => null, 'available_at' => time() - 3600]);
        $this->mock(OpsStatus::class, function ($m) {
            $m->shouldReceive('lastBackupAt')->andReturn(null);
            $m->shouldReceive('disk')->andReturn(['free_percent' => 3.0, 'free_gb' => 1.2]);
            $m->shouldReceive('workerFresh')->andReturn(true);
        });
        $this->assertSame(1, Artisan::call('ops:check'));
        $out = Artisan::output();
        $this->assertStringContainsString('ALERT backup: No backup exists', $out);
        $this->assertStringContainsString('ALERT queue: A queued job has waited 60 minutes', $out);
        $this->assertStringContainsString('ALERT disk: Only 3%', $out);
    }

    public function test_a_failed_backup_run_raises_an_alert(): void
    {
        config(['database.default' => 'bk', 'database.connections.bk' => ['driver' => 'sqlite', 'database' => $this->dir.'/nothing.sqlite', 'prefix' => '']]);
        $this->artisan('backup:run', ['--no-files' => true])->assertFailed();
        $this->assertNotNull(Cache::get('ops.alert.backup-run'));
    }

    public function test_health_details_exist_only_with_a_long_token_and_answer_only_to_it(): void
    {
        $this->getJson('/health/details')->assertNotFound();
        config(['monitoring.health_token' => 'short']);
        $this->getJson('/health/details', ['X-Health-Token' => 'short'])->assertNotFound();
        config(['monitoring.health_token' => str_repeat('h', 40)]);
        $this->getJson('/health/details')->assertForbidden();
        $res = $this->getJson('/health/details', ['X-Health-Token' => str_repeat('h', 40)])->assertOk()->json();
        $this->assertSame(['database', 'storage_writable', 'disk', 'queue', 'worker_fresh', 'scheduler_fresh', 'backup_age_hours', 'backup_ok', 'version'], array_keys($res));
        $this->assertStringNotContainsString(str_replace('\\', '/', base_path()), str_replace('\\\\', '/', (string) json_encode($res)));
    }

    public function test_the_checks_are_scheduled_and_pruning_stays_a_dry_run(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
        $this->assertStringContainsString('ops:check', $commands);
        $this->assertStringNotContainsString('backup:prune', $commands, 'nothing deletes backups on a schedule beyond backup:run itself');
        $this->assertStringNotContainsString('--apply', $commands);
    }
}
