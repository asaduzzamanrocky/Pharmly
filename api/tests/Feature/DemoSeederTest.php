<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\GenericMonograph;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Providers\DemoServiceProvider;
use App\Services\Directory\DirectorySettings;
use App\Services\Storefront\StorefrontContent;
use App\Support\Demo;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** demo:seed and demo:reset: the fake pharmacy, its logins, and the refusals. */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'demo-logins-'.uniqid().'.txt';
        config(['demo.enabled' => true, 'demo.credentials_file' => $this->file]);
        $provider = new DemoServiceProvider($this->app);
        $provider->register();
        $provider->boot();
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_the_seeder_builds_a_believable_fake_pharmacy_through_the_normal_services(): void
    {
        $this->assertSame(0, Artisan::call('demo:seed'), Artisan::output());

        // shop identity: fake and labelled
        $s = Setting::pluck('value', 'key');
        $this->assertStringContainsString('DEMO', $s['shop_name']);
        $this->assertStringContainsString('DEMO', $s['licence_no']);

        // 150 to 250 invented medicines; made-up brand names; stock only through movements
        $count = Medicine::count();
        $this->assertGreaterThanOrEqual(150, $count);
        $this->assertLessThanOrEqual(250, $count);
        $this->assertSame(Batch::count() > 0, true);
        foreach (Batch::all() as $batch) {
            // every unit in stock is explained by movements (they are signed: receipts positive, sales and write-offs negative)
            $this->assertSame((int) StockMovement::where('batch_id', $batch->id)->sum('quantity'), (int) $batch->qty_available, "batch {$batch->id}");
        }
        $this->assertSame(0, Medicine::whereNull('generic_id')->count());
        $this->assertGreaterThan(0, Batch::where('expiry_date', '<', now()->addDays(60)->toDateString())->where('expiry_date', '>=', now()->toDateString())->count(), 'some batches are near expiry');
        $this->assertGreaterThan(0, Batch::where('expiry_date', '<', now()->toDateString())->count(), 'an expired batch to write off');
        $this->assertGreaterThan(5, Medicine::whereDoesntHave('batches')->count(), 'some medicines have no stock');

        // people, sales, orders in every status
        $this->assertSame(30, Customer::count());
        $this->assertGreaterThanOrEqual(20, Sale::count());
        $this->assertSame(1, CashShift::where('status', 'open')->count(), 'the cashier has an open shift so the POS works at once');
        $statuses = Order::pluck('status')->unique()->sort()->values()->all();
        foreach (['cancelled', 'confirmed', 'delivered', 'packed', 'pending', 'shipped'] as $st) {
            $this->assertContains($st, $statuses, "an order is $st");
        }
        $this->assertGreaterThanOrEqual(35, Order::count());
        foreach (Customer::pluck('phone') as $phone) {
            $this->assertMatchesRegularExpression('/^01[3-9]00000\d{3}$/', $phone, 'fake demo numbers only');
        }

        // zones on, monographs reviewed, directory on, storefront published and not sample, pages reviewed
        $this->assertSame('1', $s['delivery_zones_enabled']);
        $this->assertGreaterThanOrEqual(10, GenericMonograph::where('status', 'reviewed')->count());
        $this->assertStringContainsString('DEMO TEXT', json_encode(GenericMonograph::first()->sections));
        $dir = app(DirectorySettings::class);
        $this->assertTrue($dir->enabled());
        $this->assertFalse($dir->verified());
        $this->assertFalse(app(StorefrontContent::class)->isSample());

        // a user for each role, generated passwords written to the (untracked) file and never the weak default
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->assertSame(1, User::role($role)->count(), $role);
        }
        $this->assertNull(User::where('email', 'admin@pharmaflow.test')->first());
        $text = file_get_contents($this->file);
        $this->assertStringContainsString('admin@demo.test', $text);
        $this->assertStringNotContainsString('password123', $text);
        preg_match('/^admin@demo\.test\s+(\S+)/m', $text, $m);
        $this->assertGreaterThanOrEqual(12, strlen($m[1]));
        $this->postJson('/api/auth/login', ['email' => 'admin@demo.test', 'password' => $m[1]])->assertOk();
    }

    public function test_seeding_again_does_nothing_and_a_reset_rebuilds_with_the_same_logins(): void
    {
        $this->assertSame(0, Artisan::call('demo:seed'));
        $medicines = Medicine::count();
        $before = file_get_contents($this->file);

        $this->assertSame(0, Artisan::call('demo:seed'));                        // idempotent
        $this->assertStringContainsString('already seeded', Artisan::output());
        $this->assertSame($medicines, Medicine::count());

        Customer::create(['name' => 'Typed by the client', 'phone' => '01700000999']);
        $this->assertSame(0, Artisan::call('demo:reset'), Artisan::output());
        $this->assertNull(Customer::where('phone', '01700000999')->first(), 'the reset wipes what the client typed');
        $this->assertSame($medicines, Medicine::count());
        $this->assertSame(30, Customer::count());
        $this->assertSame($before, file_get_contents($this->file), 'the logins stay the same after a reset');
    }

    public function test_the_demo_commands_refuse_outside_demo_mode_and_on_a_database_that_is_not_called_demo(): void
    {
        config(['demo.enabled' => false]);
        $this->assertSame(1, Artisan::call('demo:seed'));
        $this->assertSame(1, Artisan::call('demo:reset'));

        config(['demo.enabled' => true, 'database.connections.'.config('database.default').'.database' => 'pharmaflow']);
        $this->assertSame(1, Artisan::call('demo:reset'));
        $this->assertStringContainsString('_demo', Artisan::output());
        $this->assertSame(1, Artisan::call('demo:seed'));

        $seeder = new DemoSeeder;
        $this->expectException(\RuntimeException::class);
        $seeder->run();
    }

    public function test_uploads_are_wiped_only_in_the_demos_own_storage_folder(): void
    {
        $this->assertFalse(Demo::storageIsDemo(), 'api/storage of the development shop is never the demo storage');
        $dir = storage_path('app/private/demo-reset-probe');
        @mkdir($dir, 0777, true);
        file_put_contents($dir.'/keep.txt', 'x');
        Artisan::call('demo:seed');
        Artisan::call('demo:reset');
        $this->assertFileExists($dir.'/keep.txt', 'the reset must not delete anything in the development storage folder');
        @unlink($dir.'/keep.txt');
        @rmdir($dir);
    }
}
