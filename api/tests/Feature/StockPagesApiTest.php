<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockPagesApiTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function medicine(string $name, array $extra = []): Medicine
    {
        return Medicine::create(array_merge([
            'name' => $name, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
            'unit_id' => Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab'])->id,
            'units_per_strip' => 10, 'strips_per_box' => 10, 'selling_price' => '2.00', 'mrp' => '2.50',
            'tax_rate' => 0, 'reorder_level' => 100, 'is_active' => true,
        ], $extra));
    }

    /** A batch expiring $days from the shop's today (negative = already expired). */
    private function batch(Medicine $m, int $days, int $qty, ?string $no = null, string $price = '1.00'): Batch
    {
        return app(StockService::class)->receive($m, [
            'batch_no' => $no ?? 'B'.uniqid(),
            'expiry_date' => Carbon::parse(Batch::today())->addDays($days)->toDateString(),
            'purchase_price' => $price,
            'qty' => $qty,
        ]);
    }

    // ---- access ----

    public function test_stock_endpoints_need_login_and_a_stock_role(): void
    {
        foreach (['/api/batches', '/api/stock', '/api/expiry/summary', '/api/expiry?window=30'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        $this->actingAsRole('Delivery');
        foreach (['/api/batches', '/api/stock', '/api/expiry/summary', '/api/expiry?window=30'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_a_cashier_can_view_stock(): void
    {
        $this->actingAsRole('Cashier');

        foreach (['/api/batches', '/api/stock', '/api/expiry/summary', '/api/expiry?window=30'] as $url) {
            $this->getJson($url)->assertOk();
        }
    }

    // ---- batches ----

    public function test_batch_list_shows_status_days_and_the_medicine_pack_sizes(): void
    {
        $this->actingAsRole('Pharmacist');
        $napa = $this->medicine('Napa');
        $this->batch($napa, 40, 540, 'ACTIVE-1');
        $this->batch($napa, -3, 25, 'EXPIRED-1');
        $empty = $this->batch($napa, 90, 10, 'EMPTY-1');
        $empty->update(['qty_available' => 0]);

        $rows = collect($this->getJson('/api/batches?per_page=50')->assertOk()->json('data'))->keyBy('batch_no');

        $this->assertSame('active', $rows['ACTIVE-1']['status']);
        $this->assertSame(40, $rows['ACTIVE-1']['days_to_expiry']);
        $this->assertSame('expired', $rows['EXPIRED-1']['status']);
        $this->assertSame(-3, $rows['EXPIRED-1']['days_to_expiry']);
        $this->assertSame('depleted', $rows['EMPTY-1']['status']);
        $this->assertSame(10, $rows['ACTIVE-1']['medicine']['units_per_strip']);
        $this->assertSame('Tablet', $rows['ACTIVE-1']['medicine']['unit']['name']);
        // First expiry first.
        $this->assertSame(['EXPIRED-1', 'ACTIVE-1', 'EMPTY-1'], array_column($this->getJson('/api/batches')->json('data'), 'batch_no'));
    }

    public function test_batch_list_filters_and_search(): void
    {
        $this->actingAsRole('Pharmacist');
        $napa = $this->medicine('Napa');
        $seclo = $this->medicine('Seclo', ['generic_name' => 'Omeprazole']);
        $this->batch($napa, 40, 100, 'N-1');
        $this->batch($napa, -3, 100, 'N-OLD');
        $this->batch($seclo, 40, 100, 'S-1');

        $this->assertSame(['N-OLD'], array_column($this->getJson('/api/batches?status=expired')->json('data'), 'batch_no'));
        $this->assertEqualsCanonicalizing(['N-1', 'S-1'], array_column($this->getJson('/api/batches?status=active')->json('data'), 'batch_no'));
        $this->assertSame(['S-1'], array_column($this->getJson('/api/batches?search=omepra')->json('data'), 'batch_no'));
        $this->assertSame(['N-1'], array_column($this->getJson('/api/batches?search=N-1')->json('data'), 'batch_no'));
        $this->assertCount(2, $this->getJson("/api/batches?medicine_id={$napa->id}")->json('data'));
        $this->getJson('/api/batches?status=bogus')->assertUnprocessable();
    }

    // ---- stock levels ----

    public function test_stock_levels_are_worked_out_from_unexpired_batches(): void
    {
        $this->actingAsRole('Cashier');
        $napa = $this->medicine('Napa', ['reorder_level' => 100]);
        $this->batch($napa, 40, 40, 'A', '1.00');
        $this->batch($napa, 200, 500, 'B', '2.00');
        $this->batch($napa, -5, 77, 'OLD', '1.00');   // expired: not stock, but reported separately

        $row = collect($this->getJson('/api/stock')->assertOk()->json('data'))->firstWhere('name', 'Napa');

        $this->assertSame(540, $row['stock_qty']);
        $this->assertSame(77, $row['expired_qty']);
        $this->assertSame(Carbon::parse(Batch::today())->addDays(40)->toDateString(), $row['next_expiry']);
        $this->assertSame('1040.00', $row['stock_value']);  // 40 x 1.00 + 500 x 2.00, expired excluded
        $this->assertSame('in', $row['status']);
        $this->assertSame(10, $row['strips_per_box']);
    }

    public function test_stock_status_and_summary(): void
    {
        $this->actingAsRole('Cashier');
        $in = $this->medicine('In stock', ['reorder_level' => 10]);
        $low = $this->medicine('Low stock', ['reorder_level' => 50]);
        $this->medicine('Out of stock');
        $inactive = $this->medicine('Inactive', ['is_active' => false]);
        $this->batch($in, 100, 500);
        $this->batch($low, 100, 20);
        $this->batch($inactive, 100, 999);

        $status = fn (string $q) => array_column($this->getJson('/api/stock?'.$q)->json('data'), 'name');
        $this->assertSame(['In stock'], $status('status=in'));
        $this->assertSame(['Low stock'], $status('status=low'));
        $this->assertSame(['Out of stock'], $status('status=out'));
        $this->assertSame(['Low stock'], $status('search=low'));

        $summary = $this->getJson('/api/stock')->json('summary');
        $this->assertSame(['total' => 3, 'in' => 1, 'low' => 1, 'out' => 1, 'stock_value' => '520.00'], $summary);
    }

    // ---- expiry ----

    public function test_expiry_windows_are_cumulative_and_count_only_batches_with_stock(): void
    {
        $this->actingAsRole('Manager');
        $m = $this->medicine('Napa');
        $this->batch($m, -1, 10, 'expired');      // yesterday: expired
        $this->batch($m, 0, 10, 'today');         // last valid day: not expired, inside 7
        $this->batch($m, 7, 10, 'd7');
        $this->batch($m, 8, 10, 'd8');
        $this->batch($m, 30, 10, 'd30');
        $this->batch($m, 31, 10, 'd31');
        $this->batch($m, 60, 10, 'd60');
        $this->batch($m, 90, 10, 'd90');
        $this->batch($m, 91, 10, 'd91');           // outside every window
        $this->batch($m, -10, 10, 'old-empty')->update(['qty_available' => 0]);

        $names = fn (string $w) => array_column($this->getJson("/api/expiry?window={$w}&per_page=50")->json('data'), 'batch_no');

        $this->assertSame(['expired'], $names('expired'));
        $this->assertSame(['today', 'd7'], $names('7'));
        $this->assertSame(['today', 'd7', 'd8', 'd30'], $names('30'));
        $this->assertSame(['today', 'd7', 'd8', 'd30', 'd31', 'd60'], $names('60'));
        $this->assertSame(['today', 'd7', 'd8', 'd30', 'd31', 'd60', 'd90'], $names('90'));

        $summary = $this->getJson('/api/expiry/summary')->assertOk()->json();
        $this->assertSame(1, $summary['expired']['batches']);
        $this->assertSame(2, $summary['within_7']['batches']);
        $this->assertSame(4, $summary['within_30']['batches']);
        $this->assertSame(6, $summary['within_60']['batches']);
        $this->assertSame(7, $summary['within_90']['batches']);
        $this->assertSame(70, $summary['within_90']['qty']);
        $this->assertSame('70.00', $summary['within_90']['value']);
    }

    public function test_expiry_needs_a_valid_window_and_supports_search(): void
    {
        $this->actingAsRole('Manager');
        $napa = $this->medicine('Napa');
        $seclo = $this->medicine('Seclo');
        $this->batch($napa, 5, 10, 'NAPA-1');
        $this->batch($seclo, 5, 10, 'SEC-1');

        $this->getJson('/api/expiry')->assertUnprocessable()->assertJsonValidationErrors('window');
        $this->getJson('/api/expiry?window=15')->assertUnprocessable()->assertJsonValidationErrors('window');
        $this->assertSame(['SEC-1'], array_column($this->getJson('/api/expiry?window=30&search=seclo')->json('data'), 'batch_no'));
    }

    // ---- the shop's day is Dhaka's, not UTC's ----

    public function test_a_batch_expires_at_midnight_dhaka_time_not_utc(): void
    {
        $this->actingAsRole('Manager');
        $m = $this->medicine('Napa');
        $batch = app(StockService::class)->receive($m, [
            'batch_no' => 'EDGE', 'expiry_date' => '2026-11-18', 'qty' => 10,
        ]);

        // 20:00 UTC on the 18th is 02:00 on the 19th in Dhaka: the batch expired six hours ago.
        Carbon::setTestNow(Carbon::parse('2026-11-18 20:00:00', 'UTC'));
        $this->assertSame('2026-11-19', Batch::today());
        $this->assertSame('expired', $batch->fresh()->status);
        $this->assertSame(0, Batch::sellable()->count());
        $this->assertNotNull($this->getJson('/api/expiry?window=expired')->json('data.0'));

        // 10:00 UTC on the 18th is 16:00 in Dhaka: still its last valid day.
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'UTC'));
        $this->assertSame('active', $batch->fresh()->status);
        $this->assertSame(1, Batch::sellable()->count());
        $this->assertSame(0, $batch->fresh()->days_to_expiry);

        Carbon::setTestNow();
    }

    // ---- write-off ----

    public function test_a_manager_can_write_off_an_expired_batch(): void
    {
        $user = $this->actingAsRole('Manager');
        $batch = $this->batch($this->medicine('Napa'), -2, 25, 'OLD');

        $this->postJson("/api/batches/{$batch->id}/write-off", ['reason' => 'Disposed with the pharmacy waste'])
            ->assertOk()->assertJsonPath('qty_available', 0)->assertJsonPath('status', 'depleted');

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id, 'type' => StockMovement::EXPIRY_WRITE_OFF, 'quantity' => -25,
            'user_id' => $user->id, 'reason' => 'Disposed with the pharmacy waste',
        ]);

        // Nothing is left to write off a second time.
        $this->postJson("/api/batches/{$batch->id}/write-off")->assertUnprocessable();
        $this->assertSame(1, StockMovement::where('type', StockMovement::EXPIRY_WRITE_OFF)->count());
    }

    public function test_only_an_expired_batch_can_be_written_off(): void
    {
        $this->actingAsRole('Manager');
        $fresh = $this->batch($this->medicine('Napa'), 30, 25, 'FRESH');

        $this->postJson("/api/batches/{$fresh->id}/write-off")->assertUnprocessable();

        $this->assertSame(25, $fresh->fresh()->qty_available);
    }

    public function test_pharmacist_and_cashier_cannot_write_off(): void
    {
        $batch = $this->batch($this->medicine('Napa'), -2, 25, 'OLD');

        foreach (['Pharmacist', 'Cashier'] as $role) {
            $this->actingAsRole($role);
            $this->postJson("/api/batches/{$batch->id}/write-off")->assertForbidden();
        }

        $this->assertSame(25, $batch->fresh()->qty_available);
    }
}
