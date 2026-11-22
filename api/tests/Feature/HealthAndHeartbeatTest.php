<?php

namespace Tests\Feature;

use App\Console\Commands\HeartbeatCommand;
use App\Models\StoreAccount;
use App\Services\Ops\OpsStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** GET /health (public, nothing private) and the daily heartbeat (off unless a URL is set; never calls anything in these tests). */
class HealthAndHeartbeatTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    public function test_the_same_status_is_also_at_api_health_for_a_single_public_address(): void
    {
        $a = $this->getJson('/health');
        $b = $this->getJson('/api/health');
        $this->assertSame($a->status(), $b->status());
        $this->assertSame($a->json(), $b->json());
    }

    public function test_health_is_public_and_says_only_ok_per_part(): void
    {
        [, $account] = $this->registerCustomer('01712345678', 'Rahim Uddin');
        $res = $this->getJson('/health')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $res->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'queue' => 'ok', 'storage' => 'ok']]);
        $body = $res->getContent();
        foreach (['01712345678', 'Rahim', 'version', base_path(), 'pharmaflow'] as $private) {
            $this->assertStringNotContainsString($private, $body, "health must not show [$private]");
        }
        $this->assertNotNull($account);
    }

    public function test_health_answers_503_when_the_database_is_unreachable_and_still_leaks_nothing(): void
    {
        $this->partialMock(OpsStatus::class, fn ($m) => $m->shouldReceive('database')->andReturn(false));
        $res = $this->getJson('/health')->assertStatus(503);
        $this->assertSame('fail', $res->json('status'));
        $this->assertSame('fail', $res->json('checks.database'));
        $this->assertStringNotContainsString('nonexistent', $res->getContent());
    }

    public function test_in_production_a_stopped_worker_or_scheduler_makes_health_fail(): void
    {
        $this->app['env'] = 'production';
        config(['queue.default' => 'database']);
        Cache::forget(OpsStatus::WORKER_KEY);
        Cache::forget(OpsStatus::SCHEDULER_KEY);
        $res = $this->getJson('/health')->assertStatus(503);
        $this->assertSame('fail', $res->json('checks.worker'));
        $this->assertSame('fail', $res->json('checks.scheduler'));

        Cache::put(OpsStatus::WORKER_KEY, now()->timestamp);
        Cache::put(OpsStatus::SCHEDULER_KEY, now()->timestamp);
        $this->getJson('/health')->assertOk()->assertJsonPath('checks.worker', 'ok');
    }

    public function test_the_heartbeat_without_a_url_prints_and_sends_nothing(): void
    {
        Http::fake();
        config(['monitoring.heartbeat_url' => null]);
        $this->artisan('pharmaflow:heartbeat')->assertSuccessful()->expectsOutputToContain('HEARTBEAT_URL is not set: nothing was sent.');
        Http::assertNothingSent();
    }

    public function test_the_heartbeat_with_a_url_sends_one_small_document_with_no_private_data(): void
    {
        Http::fake(['https://monitor.example/beat' => Http::response('ok', 200)]);
        config(['monitoring.heartbeat_url' => 'https://monitor.example/beat']);
        $this->registerCustomer('01712345678', 'Rahim Uddin');
        $m = $this->medicine('Napa');
        $this->batch($m, 10);

        $this->artisan('pharmaflow:heartbeat')->assertSuccessful()->expectsOutputToContain('Heartbeat sent.');

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $doc = $request->data();
            $this->assertSame('https://monitor.example/beat', $request->url());
            $this->assertEqualsCanonicalizing(['shop', 'sent_at', 'version', 'last_sale_at', 'last_backup_at', 'backup_age_hours', 'backup_ok', 'disk', 'queue', 'database', 'sms'], array_keys($doc));
            $this->assertTrue($doc['database']);
            $this->assertFalse($doc['backup_ok'], 'no backup in the test folder');
            $this->assertSame(['pending', 'failed', 'worker_age_seconds', 'scheduler_age_seconds'], array_keys($doc['queue']));
            foreach (['01712345678', 'Rahim', 'Napa'] as $private) {
                $this->assertStringNotContainsString($private, json_encode($doc), $private);
            }

            return true;
        });
    }

    public function test_the_heartbeat_reports_the_last_sale_and_backup_and_fails_loudly_when_the_url_is_down(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pf-hb-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/pharmaflow_2026-01-01_000000.zip', 'x');
        config(['backup.path' => $dir, 'monitoring.heartbeat_url' => 'https://monitor.example/beat']);
        Http::fake(['*' => Http::response('nope', 500)]);

        $doc = app(HeartbeatCommand::class)->document(app(OpsStatus::class));
        $this->assertTrue($doc['backup_ok']);
        $this->assertLessThan(1, $doc['backup_age_hours']);
        $this->artisan('pharmaflow:heartbeat')->assertFailed()->expectsOutputToContain('answered 500');

        Http::fake(fn () => throw new ConnectionException('down'));
        $this->artisan('pharmaflow:heartbeat')->assertFailed();

        unlink($dir.'/pharmaflow_2026-01-01_000000.zip');
        rmdir($dir);
    }

    public function test_the_scheduler_runs_the_tick_every_minute_and_the_heartbeat_only_when_a_url_is_set(): void
    {
        $events = collect(app(Schedule::class)->events());
        $commands = $events->map(fn ($e) => $e->command)->implode("\n");
        $this->assertStringContainsString('pharmaflow:tick', $commands);
        $this->assertStringNotContainsString('pharmaflow:heartbeat', $commands, 'off by default');
        $this->assertNotNull(StoreAccount::query()->getModel());
    }
}
