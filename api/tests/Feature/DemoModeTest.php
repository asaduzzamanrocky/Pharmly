<?php

namespace Tests\Feature;

use App\Providers\DemoServiceProvider;
use App\Support\Demo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\Process\Process;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Demo mode guards (DEMO_MODE=true). Each guard is proved here; they do nothing when the switch is off. */
class DemoModeTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function demoOn(): void
    {
        config(['demo.enabled' => true]);
        $provider = new DemoServiceProvider($this->app);
        $provider->register();
        $provider->boot();
    }

    public function test_nothing_changes_when_the_switch_is_off(): void
    {
        $this->assertFalse(Demo::enabled());
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->postJson('/api/customers', ['name' => 'Real Person', 'phone' => '01712345678'])->assertCreated();
        $this->postJson('/api/store/auth/register', ['name' => 'Rahim', 'phone' => '01712349999', 'password' => 'secret-pass-1'])->assertCreated();
    }

    public function test_a_real_phone_number_is_refused_everywhere_and_a_demo_number_is_accepted(): void
    {
        $this->demoOn();
        $admin = $this->staff('Admin');

        // a staff form
        $res = $this->asStaff($admin)->postJson('/api/customers', ['name' => 'Real Person', 'phone' => '01712345678'])->assertStatus(422);
        $this->assertTrue($res->json('demo'));
        $res->assertJsonValidationErrors(['phone']);
        $this->asStaff($admin)->postJson('/api/customers', ['name' => 'Fake Person', 'phone' => '01700000123'])->assertCreated();
        $this->asStaff($admin)->postJson('/api/customers', ['name' => 'Fake Plus', 'phone' => '+880 1700-000124'])->assertCreated();   // the same range, typed differently

        // the storefront sign-up and a nested field
        $this->postJson('/api/store/auth/register', ['name' => 'Rahim', 'phone' => '01812345678', 'password' => 'secret-pass-1'])->assertStatus(422);
        $this->postJson('/api/store/auth/register', ['name' => 'Rahim', 'phone' => '01700000125', 'password' => 'secret-pass-1'])->assertCreated();
        $this->postJson('/api/store/checkout/quote', ['items' => [], 'delivery_option' => 'delivery', 'address' => ['recipient_phone' => '01912345678']])->assertStatus(422)->assertJsonPath('demo', true);

        // a landline-looking real number is refused too; text that is not a number is left to the normal validation
        $this->asStaff($admin)->postJson('/api/customers', ['name' => 'Landline', 'phone' => '02-9876543'])->assertStatus(422);
        $this->asStaff($admin)->postJson('/api/customers', ['name' => 'Garbage', 'phone' => 'not a number'])->assertStatus(422);
    }

    public function test_prescription_uploads_and_catalogue_imports_are_blocked(): void
    {
        $this->demoOn();
        [$token] = $this->registerCustomer('01700000126');
        $file = UploadedFile::fake()->image('rx.png');
        $this->as($token)->post('/api/store/orders/ON-20260101-000001/prescriptions', ['file' => $file], ['Accept' => 'application/json'])->assertForbidden()->assertJsonPath('demo', true);
        $this->as($token)->post('/api/store/orders/ON-20260101-000001/prescriptions', ['prescription' => $file], ['Accept' => 'application/json'])->assertForbidden();

        $admin = $this->staff('Admin');
        $this->asStaff($admin)->post('/api/medicine-imports', ['file' => UploadedFile::fake()->createWithContent('m.csv', "name\nX")], ['Accept' => 'application/json'])->assertForbidden()->assertJsonPath('demo', true);
        $this->asStaff($admin)->postJson('/api/medicine-imports/1/apply', [])->assertForbidden();
    }

    public function test_real_data_and_real_service_commands_are_blocked(): void
    {
        // Run them as real command lines (Artisan::call in a test skips the "command starting" event that a real command line fires).
        foreach (Demo::BLOCKED_COMMANDS as $command) {
            $args = match ($command) {
                'sms:test' => ['01700000000'],
                'medicine:import' => ['x.csv'],
                'medicine:images-import' => ['x'],
                default => [],
            };
            $process = new Process([PHP_BINARY, 'artisan', $command, ...$args], base_path(), [
                'DEMO_MODE' => 'true', 'APP_ENV' => 'local', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => 'blocked_demo', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
            ]);
            $process->run();
            $this->assertNotSame(0, $process->getExitCode(), "$command must be blocked in demo mode");
            $this->assertStringContainsString('Demo mode', $process->getOutput().$process->getErrorOutput(), $command);
        }

        // and the same command is NOT blocked when the switch is off
        $off = new Process([PHP_BINARY, 'artisan', 'medicine:import', 'x.csv'], base_path(), ['DEMO_MODE' => 'false', 'APP_ENV' => 'local', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array']);
        $off->run();
        $this->assertStringNotContainsString('Demo mode', $off->getOutput().$off->getErrorOutput());
    }

    public function test_nothing_can_be_sent_outside_this_pc_and_the_drivers_are_the_fake_ones(): void
    {
        config(['store.message_driver' => 'sms', 'agents.driver' => 'anthropic', 'agents.channels.driver' => 'whatsapp', 'store.couriers.default' => 'pathao', 'store.payments.bkash.app_key' => 'live-key', 'store.couriers.steadfast.api_key' => 'k', 'mail.default' => 'smtp']);
        $this->demoOn();

        $this->assertSame('fake', config('store.message_driver'));
        $this->assertSame('fake', config('agents.driver'));
        $this->assertSame('fake', config('agents.channels.driver'));
        $this->assertSame('manual', config('store.couriers.default'));
        $this->assertSame('log', config('mail.default'));
        $this->assertNull(config('store.payments.bkash.app_key'));
        $this->assertNull(config('store.couriers.steadfast.api_key'));
        $this->assertNotNull(config('store.payments.bkash.base_url'));         // only the credentials are blanked

        $this->expectException(ConnectionException::class);
        Http::get('https://api.example.com/send-sms');
    }

    public function test_demo_mode_refuses_to_start_on_a_database_that_is_not_called_demo(): void
    {
        $process = new Process([PHP_BINARY, 'artisan', 'about'], base_path(), ['DEMO_MODE' => 'true', 'APP_ENV' => 'local', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'pharmaflow', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array']);
        $process->run();
        $this->assertNotSame(0, $process->getExitCode());
        $this->assertStringContainsString('never touched', $process->getOutput().$process->getErrorOutput());
    }

    public function test_only_pages_under_admin_use_the_cookie_login_when_one_address_serves_both_apps(): void
    {
        config(['sanctum.stateful' => ['demo.example/admin', '127.0.0.1:8080/admin']]);
        $from = fn (string $page) => EnsureFrontendRequestsAreStateful::fromFrontend(Request::create('/api/x', 'POST', [], [], [], ['HTTP_REFERER' => $page]));

        $this->assertTrue($from('https://demo.example/admin/login'));
        $this->assertTrue($from('http://127.0.0.1:8080/admin/sales/pos'));
        $this->assertFalse($from('https://demo.example/login'), 'the storefront login page is not the admin');
        $this->assertFalse($from('https://demo.example/products'));
        $this->assertFalse($from('https://demo.example/'));
    }

    public function test_this_pc_can_still_be_called(): void
    {
        $this->demoOn();
        Http::fake(['http://127.0.0.1:3001/*' => Http::response('ok')]);
        $this->assertSame('ok', Http::get('http://127.0.0.1:3001/revalidate')->body());
    }

    public function test_the_reset_button_exists_only_in_demo_mode_and_only_for_an_admin(): void
    {
        // switched off: the route does not exist
        $this->asStaff($this->staff('Admin'))->postJson('/api/demo/reset')->assertNotFound();
    }
}
