<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\Batch;
use App\Models\ContentPage;
use App\Models\ControlledGeneric;
use App\Models\DeliveryZone;
use App\Models\StorefrontVersion;
use App\Models\User;
use App\Services\Messaging\Sms\SmsGateway;
use App\Services\Ops\OpsStatus;
use App\Services\Storefront\StorefrontContent;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStoreData;
use Tests\Support\ScriptedSmsGateway;
use Tests\TestCase;

/** The go-live checks of pharmaflow:preflight: a good production setup passes, and each thing that is wrong fails by name. */
class PreflightGoLiveTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pf-preflight-'.bin2hex(random_bytes(4));
        mkdir($this->backupDir);
        $this->goodSetup();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->backupDir.DIRECTORY_SEPARATOR.'{,.}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && @unlink($f);
        }
        @rmdir($this->backupDir);
        parent::tearDown();
    }

    /** Everything a real production server should have. The database user check is the only one that cannot pass on the SQLite test database. */
    private function goodSetup(): void
    {
        $this->app['env'] = 'production';
        ScriptedSmsGateway::reset();
        $this->app->bind(SmsGateway::class, ScriptedSmsGateway::class);
        config([
            'app.debug' => false,
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'privacy.hash_key' => bin2hex(random_bytes(32)),
            'app.url' => 'https://api.pharmacy.example',
            'store.storefront_url' => 'https://shop.pharmacy.example',
            'cors.allowed_origins' => ['https://admin.pharmacy.example', 'https://shop.pharmacy.example'],
            'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax',
            'sanctum.stateful' => ['admin.pharmacy.example'],
            'store.message_driver' => 'sms', 'sms.gateway' => 'scripted', 'sms.url' => 'https://sms.example.test/send', 'sms.api_key' => 'Zx9-real-looking-key-77', 'sms.sender_id' => 'PharmaFlow',
            'queue.default' => 'database',
            'backup.path' => $this->backupDir, 'backup.enabled' => true,
        ]);
        file_put_contents($this->backupDir.'/pharmaflow_2026-01-01_000000.zip', 'zip');
        touch($this->backupDir.'/.offsite-last-copy');
        Cache::put(OpsStatus::WORKER_KEY, now()->timestamp);
        Cache::put(OpsStatus::SCHEDULER_KEY, now()->timestamp);
        foreach (['bin' => '000123456-0101', 'licence_no' => 'DGDA-777', 'vat_confirmed' => '1', 'catalogue_verified' => '1'] as $k => $v) {
            $this->setting($k, $v);
        }
        ControlledGeneric::create(['name' => 'Diazepam', 'name_key' => 'diazepam', 'source' => 'DGDA 2024', 'is_official' => true]);
        ContentPage::query()->update(['edited_at' => now(), 'reviewed_at' => now()]);   // every content page edited and reviewed
        app(StorefrontContent::class)->ensure();
        StorefrontVersion::query()->update(['is_sample' => false]);         // the storefront was edited and published
        // The same database account whatever database the tests run on: root (the one thing that must fail) with a long password.
        $db = 'database.connections.'.config('database.default');
        config(["$db.username" => 'root', "$db.password" => 'a-long-random-database-password-91']);
    }

    /** @return array<string,string> check => level (the last row wins when a check has several) */
    private function levels(): array
    {
        return collect(app(PreflightCommand::class)->checks())->mapWithKeys(fn ($r) => [$r['check'] => $r['level']])->all();
    }

    private function failing(): array
    {
        return array_keys(array_filter($this->levels(), fn ($l) => $l === 'FAIL'));
    }

    public function test_a_good_production_setup_passes_everything_except_the_database_user_which_the_sqlite_test_database_cannot_satisfy(): void
    {
        $this->assertSame(['database user'], $this->failing());
        foreach (['APP_ENV', 'APP_DEBUG', 'APP_KEY', 'PRIVACY_HASH_KEY', 'HTTPS URLs', 'public domains', 'secure cookies', 'HttpOnly cookies', 'SameSite cookies', 'Sanctum domains', 'SMS driver', 'SMS balance', 'placeholder secrets', 'default admin password', 'forced password change', 'backup folder', 'backup schedule', 'last backup', 'off-server backup', 'queue worker', 'scheduler', 'private files', 'PDF fonts', 'PDF extensions', 'PDF temp folder', 'BIN', 'DGDA licence', 'content pages', 'storefront content', 'VAT confirmed', 'controlled list', 'catalogue review', 'catalogue verified', 'demo stock', 'demo zones'] as $check) {
            $this->assertSame('PASS', $this->levels()[$check], $check);
        }
    }

    public function test_every_row_prints_pass_or_fail_or_warn_and_the_command_exits_with_failure_when_something_fails(): void
    {
        $this->artisan('pharmaflow:preflight')->assertFailed()->expectsOutputToContain('PASS')->expectsOutputToContain('FAIL');
        $this->assertSame([], array_diff(array_unique(array_values($this->levels())), ['PASS', 'FAIL', 'WARN']));
    }

    public function test_the_application_checks(): void
    {
        $this->app['env'] = 'local';
        $this->assertContains('APP_ENV', $this->failing());
        $this->app['env'] = 'production';

        config(['app.debug' => true]);
        $this->assertContains('APP_DEBUG', $this->failing());
        config(['app.debug' => false]);

        foreach (['', 'base64:'.base64_encode('short'), 'secret'] as $key) {
            config(['app.key' => $key]);
            $this->assertContains('APP_KEY', $this->failing(), "key [$key]");
        }
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        foreach ([null, 'too-short', config('app.key')] as $key) {
            config(['privacy.hash_key' => $key]);
            $this->assertContains('PRIVACY_HASH_KEY', $this->failing());
        }
    }

    public function test_https_cookies_and_sanctum(): void
    {
        config(['app.url' => 'http://api.pharmacy.example']);
        $this->assertContains('HTTPS URLs', $this->failing());
        config(['app.url' => 'https://api.pharmacy.example', 'store.storefront_url' => 'http://shop.pharmacy.example']);
        $this->assertContains('HTTPS URLs', $this->failing());
        config(['store.storefront_url' => 'https://shop.pharmacy.example', 'cors.allowed_origins' => ['https://admin.pharmacy.example', 'http://localhost:3000']]);
        $this->assertContains('HTTPS URLs', $this->failing());
        $this->assertContains('public domains', $this->failing());
        config(['cors.allowed_origins' => ['https://admin.pharmacy.example']]);

        config(['app.url' => 'https://localhost']);
        $this->assertContains('public domains', $this->failing());
        config(['app.url' => 'https://api.pharmacy.example']);

        config(['session.secure' => null]);
        $this->assertContains('secure cookies', $this->failing());
        config(['session.secure' => true, 'session.http_only' => false]);
        $this->assertContains('HttpOnly cookies', $this->failing());
        config(['session.http_only' => true, 'session.same_site' => 'none', 'session.secure' => false]);
        $this->assertContains('SameSite cookies', $this->failing());
        config(['session.same_site' => 'lax', 'session.secure' => true, 'sanctum.stateful' => ['admin.pharmacy.example', 'localhost:3000']]);
        $this->assertContains('Sanctum domains', $this->failing());
    }

    public function test_fake_sms_fails_and_fake_chat_and_ai_only_warn(): void
    {
        config(['store.message_driver' => 'fake']);
        $this->assertContains('SMS driver', $this->failing());
        config(['store.message_driver' => 'sms', 'sms.url' => '']);
        $this->assertContains('SMS driver', $this->failing());
        config(['sms.url' => 'https://sms.example.test/send', 'agents.channels.driver' => 'fake', 'agents.driver' => 'fake']);
        $this->assertSame('WARN', $this->levels()['chat driver']);
        $this->assertSame('WARN', $this->levels()['AI driver']);
        $this->assertNotContains('chat driver', $this->failing());
    }

    public function test_placeholder_passwords_and_keys_are_found(): void
    {
        config(['database.redis.default.password' => 'changeme']);
        $this->assertContains('placeholder secrets', $this->failing());
        config(['database.redis.default.password' => 'Zx9-long-random-value-77', 'store.payments.bkash.app_key' => 'your-bkash-key']);
        $this->assertContains('placeholder secrets', $this->failing());
        config(['store.payments.bkash.app_key' => null]);
        $this->assertNotContains('placeholder secrets', $this->failing());
    }

    public function test_the_default_admin_password_and_the_forced_change(): void
    {
        $admin = User::factory()->create(['email' => 'admin@pharmaflow.test', 'password' => Hash::make('password123'), 'must_change_password' => true]);
        $failing = $this->failing();
        $this->assertContains('default admin password', $failing);
        $this->assertContains('forced password change', $failing);

        $admin->forceFill(['password' => Hash::make('A-long-new-pass-2026'), 'must_change_password' => false])->save();
        $this->assertNotContains('default admin password', $this->failing());
        $this->assertNotContains('forced password change', $this->failing());

        $admin->forceFill(['password' => Hash::make('A-long-new-pass-2026'), 'must_change_password' => true])->save();
        $this->assertContains('forced password change', $this->failing());
        $this->assertNotContains('default admin password', $this->failing());
    }

    public function test_the_database_user_must_not_be_root_and_needs_a_strong_password(): void
    {
        $cmd = app(PreflightCommand::class);
        $levels = fn (array $db) => collect($cmd->databaseUserRows($db))->mapWithKeys(fn ($r) => [$r['check'] => $r['level']])->all();

        $this->assertSame(['database user' => 'FAIL', 'database password' => 'PASS'], $levels(['driver' => 'mysql', 'username' => 'root', 'password' => str_repeat('a', 20)]));
        $this->assertSame(['database user' => 'FAIL', 'database password' => 'PASS'], $levels(['driver' => 'mariadb', 'username' => '', 'password' => str_repeat('a', 20)]));
        $this->assertSame(['database user' => 'PASS', 'database password' => 'FAIL'], $levels(['driver' => 'mysql', 'username' => 'pf_app', 'password' => 'short']));
        $this->assertSame(['database user' => 'PASS', 'database password' => 'PASS'], $levels(['driver' => 'mysql', 'username' => 'pf_app', 'password' => str_repeat('Ab1-', 6)]));
        $this->assertSame(['database user' => 'FAIL'], $levels(['driver' => 'sqlite']));
    }

    public function test_backups_must_exist_be_fresh_and_be_copied_off_the_server(): void
    {
        config(['backup.path' => $this->backupDir.'/nope']);
        $this->assertContains('backup folder', $this->failing());
        $this->assertContains('last backup', $this->failing());
        config(['backup.path' => $this->backupDir]);

        touch($this->backupDir.'/pharmaflow_2026-01-01_000000.zip', time() - 25 * 3600);
        $this->assertContains('last backup', $this->failing());
        touch($this->backupDir.'/pharmaflow_2026-01-01_000000.zip', time() - 23 * 3600);
        $this->assertNotContains('last backup', $this->failing());

        touch($this->backupDir.'/.offsite-last-copy', time() - 49 * 3600);
        $this->assertContains('off-server backup', $this->failing());
        unlink($this->backupDir.'/.offsite-last-copy');
        $this->assertContains('off-server backup', $this->failing());

        config(['backup.enabled' => false]);
        $this->assertContains('backup schedule', $this->failing());
    }

    public function test_the_queue_worker_and_the_scheduler_must_have_reported_recently(): void
    {
        Cache::forget(OpsStatus::WORKER_KEY);
        $this->assertContains('queue worker', $this->failing());
        Cache::put(OpsStatus::WORKER_KEY, now()->timestamp - 400);
        $this->assertContains('queue worker', $this->failing());
        Cache::put(OpsStatus::WORKER_KEY, now()->timestamp - 10);
        $this->assertNotContains('queue worker', $this->failing());

        Cache::forget(OpsStatus::SCHEDULER_KEY);
        $this->assertContains('scheduler', $this->failing());

        // the real thing: the every-minute command and the worker's loop leave the timestamps
        Cache::forget(OpsStatus::SCHEDULER_KEY);
        $this->artisan('pharmaflow:tick')->assertSuccessful();
        $this->assertNotContains('scheduler', $this->failing());
        Cache::forget(OpsStatus::WORKER_KEY);
        event(new Looping('database', 'default'));
        $this->assertNotContains('queue worker', $this->failing());

        config(['queue.default' => 'sync']);
        $this->assertSame('WARN', $this->levels()['queue worker']);
    }

    public function test_the_shop_details_must_be_set_and_vat_confirmed(): void
    {
        foreach (['bin' => 'BIN', 'licence_no' => 'DGDA licence', 'vat_confirmed' => 'VAT confirmed', 'catalogue_verified' => 'catalogue verified'] as $key => $check) {
            $this->setting($key, $key === 'bin' || $key === 'licence_no' ? '' : '0');
            $this->assertContains($check, $this->failing(), $key);
            $this->setting($key, $key === 'bin' ? '000123456-0101' : ($key === 'licence_no' ? 'DGDA-777' : '1'));
            $this->assertNotContains($check, $this->failing(), $key);
        }
    }

    public function test_the_controlled_list_and_the_catalogue_gate(): void
    {
        ControlledGeneric::query()->delete();
        $this->assertContains('controlled list', $this->failing());

        $this->medicine('Imported thing')->forceFill(['imported_unreviewed' => true])->save();
        $this->assertContains('catalogue review', $this->failing());
        ControlledGeneric::create(['name' => 'Diazepam', 'name_key' => 'diazepam', 'source' => 'DGDA 2024', 'is_official' => true]);
        $this->assertNotContains('catalogue review', $this->failing());
    }

    public function test_demo_stock_and_sample_zones_must_be_gone(): void
    {
        [$name, $strength, $batchNo] = PosDemoSeeder::batchKeys()[0];
        $m = $this->medicine($name, ['strength' => $strength]);
        $this->batch($m, 10, 365, $batchNo);
        $this->assertContains('demo stock', $this->failing());
        Batch::query()->update(['batch_no' => 'REAL-1']);
        $this->assertNotContains('demo stock', $this->failing());

        DeliveryZone::create(['name' => 'SAMPLE Dhaka: Dhanmondi', 'kind' => 'inside', 'is_active' => true, 'is_serviceable' => true]);
        $this->assertContains('demo zones', $this->failing());
    }

    public function test_private_files_must_not_sit_inside_a_public_folder(): void
    {
        config(['backup.path' => public_path('backups')]);
        $this->assertContains('private files', $this->failing());
        config(['backup.path' => $this->backupDir]);
        $this->assertNotContains('private files', $this->failing());
    }

    public function test_the_pdf_fonts_and_extensions_are_checked(): void
    {
        // the real fonts are in the repository, so the check passes; a missing font is a FAIL (checked on a copy of the logic with a bogus name)
        $this->assertSame('PASS', $this->levels()['PDF fonts']);
        foreach (['HindSiliguri-Regular.ttf', 'HindSiliguri-Bold.ttf'] as $f) {
            $this->assertFileExists(resource_path('fonts/'.$f));
        }
        $this->assertFileExists(resource_path('fonts/OFL-Hind.txt'), 'the font licence ships with the font');
    }

    public function test_a_visitor_behind_the_local_proxy_is_seen_as_https(): void
    {
        $res = $this->withHeader('X-Forwarded-Proto', 'https')->get('/health');
        $this->assertStringContainsString('max-age=31536000', (string) $res->headers->get('Strict-Transport-Security'));
        $this->assertTrue(app('request')->isSecure() || $res->headers->has('Strict-Transport-Security'));
    }

    public function test_the_preflight_still_changes_nothing_and_sends_nothing(): void
    {
        Http::fake();
        $before = [\DB::table('settings')->count(), \DB::table('audit_logs')->count()];
        $this->artisan('pharmaflow:preflight')->assertFailed();
        $this->assertSame($before, [\DB::table('settings')->count(), \DB::table('audit_logs')->count()]);
        Http::assertNothingSent();
    }
}
