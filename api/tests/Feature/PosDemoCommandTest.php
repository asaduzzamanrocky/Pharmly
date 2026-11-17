<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleService;
use App\Services\StockService;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PosDemoCommandTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        Role::firstOrCreate(['name' => 'Cashier', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Cashier');

        return $user;
    }

    private function sell(Medicine $m, int $qty): Sale
    {
        return app(SaleService::class)->create($this->cashier(), [
            'items' => [['medicine_id' => $m->id, 'sale_unit' => 'unit', 'quantity' => $qty]],
            'payment_method' => 'cash',
            'amount_paid' => 1000,
        ]);
    }

    private function realMedicine(): Medicine
    {
        $m = Medicine::create([
            'name' => 'Real Syrup', 'dosage_form' => 'Syrup', 'strength' => '100 ml',
            'unit_id' => Unit::firstOrCreate(['name' => 'Bottle'], ['abbreviation' => 'btl'])->id,
            'selling_price' => '50.00', 'mrp' => '55.00', 'tax_rate' => '0', 'is_active' => true,
        ]);
        app(StockService::class)->receive($m, [
            'batch_no' => 'REAL-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 30,
        ]);

        return $m;
    }

    public function test_demo_command_seeds_stock_and_is_repeatable(): void
    {
        $this->artisan('pos:demo')->assertSuccessful();
        $count = Batch::count();

        $this->artisan('pos:demo')->assertSuccessful();

        $this->assertGreaterThan(0, $count);
        $this->assertSame($count, Batch::count());
    }

    public function test_fresh_restores_demo_stock_after_demo_sales(): void
    {
        $this->artisan('pos:demo')->assertSuccessful();
        $napa = Medicine::where('name', 'Napa')->firstOrFail();
        $this->sell($napa, 25);
        $this->assertSame(515, (int) Batch::where('medicine_id', $napa->id)->sum('qty_available'));

        $this->artisan('pos:demo', ['--fresh' => true])->assertSuccessful();

        $this->assertSame(540, (int) Batch::where('medicine_id', $napa->id)->sum('qty_available'));
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, StockMovement::where('type', 'sale')->count());
    }

    public function test_fresh_never_touches_real_data(): void
    {
        $this->artisan('pos:demo')->assertSuccessful();
        $real = $this->realMedicine();
        $this->sell($real, 4);

        // Real stock received on a demo medicine (different batch number) is also kept.
        $napa = Medicine::where('name', 'Napa')->firstOrFail();
        app(StockService::class)->receive($napa, [
            'batch_no' => 'REAL-NAPA', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 77,
        ]);
        $this->sell($napa, 1); // earliest-expiry demo batch, so this is a demo sale

        $this->artisan('pos:demo', ['--fresh' => true])->assertSuccessful();

        $this->assertSame(26, Batch::where('batch_no', 'REAL-1')->value('qty_available'));
        $this->assertSame(77, Batch::where('batch_no', 'REAL-NAPA')->value('qty_available'));
        $this->assertSame(1, Sale::count()); // the real sale survives, the demo sale is gone
        $this->assertSame(40, Batch::where('batch_no', 'NAPA-24A')->value('qty_available'));
    }

    public function test_fresh_stops_without_deleting_when_a_sale_mixes_demo_and_real_stock(): void
    {
        $this->artisan('pos:demo')->assertSuccessful();
        $real = $this->realMedicine();
        $napa = Medicine::where('name', 'Napa')->firstOrFail();

        app(SaleService::class)->create($this->cashier(), [
            'items' => [
                ['medicine_id' => $real->id, 'sale_unit' => 'unit', 'quantity' => 1],
                ['medicine_id' => $napa->id, 'sale_unit' => 'unit', 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            'amount_paid' => 500,
        ]);
        $before = [Batch::count(), Sale::count(), StockMovement::count()];

        $this->artisan('pos:demo', ['--fresh' => true])->assertFailed();

        $this->assertSame($before, [Batch::count(), Sale::count(), StockMovement::count()]);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('pos:demo', ['--fresh' => true])->assertFailed();

        $this->assertSame(0, Batch::count());
    }
}
