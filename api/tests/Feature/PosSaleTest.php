<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PosSaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PosDemoSeeder::class);
    }

    private function actingAsRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function med(string $name): Medicine
    {
        return Medicine::where('name', $name)->firstOrFail();
    }

    private function sale(array $items, array $extra = [])
    {
        return $this->postJson('/api/pos/sales', array_merge([
            'items' => $items,
            'payment_method' => 'cash',
            'amount_paid' => '1000',
        ], $extra));
    }

    private function stockOf(string $name): int
    {
        return (int) Batch::where('medicine_id', $this->med($name)->id)->sum('qty_available');
    }

    public function test_sale_requires_login_and_a_selling_role(): void
    {
        $napa = $this->med('Napa');
        $this->postJson('/api/pos/sales', [])->assertUnauthorized();

        $this->actingAsRole('Delivery');
        $this->sale([['medicine_id' => $napa->id, 'sale_unit' => 'unit', 'quantity' => 1]])->assertForbidden();
    }

    public function test_sell_loose_tablets(): void
    {
        $user = $this->actingAsRole('Cashier');
        $napa = $this->med('Napa');

        $response = $this->sale([['medicine_id' => $napa->id, 'sale_unit' => 'unit', 'quantity' => 3]])
            ->assertCreated();

        $response->assertJsonPath('subtotal', '3.60')
            ->assertJsonPath('total', '3.60')
            ->assertJsonPath('change_given', '996.40');
        $this->assertSame(540 - 3, $this->stockOf('Napa'));

        $this->assertDatabaseHas('stock_movements', [
            'medicine_id' => $napa->id,
            'type' => StockMovement::SALE,
            'quantity' => -3,
            'user_id' => $user->id,
        ]);
    }

    public function test_sell_a_full_strip(): void
    {
        $this->actingAsRole('Cashier');
        $napa = $this->med('Napa');

        $this->sale([['medicine_id' => $napa->id, 'sale_unit' => 'strip', 'quantity' => 2]])
            ->assertCreated()
            ->assertJsonPath('total', '24.00');

        $this->assertSame(540 - 20, $this->stockOf('Napa'));
    }

    public function test_sell_a_full_box_takes_from_earliest_expiry_first_across_batches(): void
    {
        $this->actingAsRole('Cashier');
        $napa = $this->med('Napa');

        $response = $this->sale([['medicine_id' => $napa->id, 'sale_unit' => 'box', 'quantity' => 1]])
            ->assertCreated()
            ->assertJsonPath('total', '120.00');

        // The box is 100 tablets: all 40 of the earliest batch, then 60 of the next.
        $items = $response->json('items');
        $this->assertCount(2, $items);
        $this->assertSame([40, 60], array_column($items, 'base_qty'));
        $this->assertSame(['box', 'box'], array_column($items, 'sale_unit'));

        $this->assertSame(0, Batch::where('batch_no', 'NAPA-24A')->value('qty_available'));
        $this->assertSame(440, Batch::where('batch_no', 'NAPA-24B')->value('qty_available'));
    }

    public function test_mixed_cart_and_discount(): void
    {
        $this->actingAsRole('Pharmacist');

        $this->sale([
            ['medicine_id' => $this->med('Napa')->id, 'sale_unit' => 'strip', 'quantity' => 1],
            ['medicine_id' => $this->med('Seclo')->id, 'sale_unit' => 'unit', 'quantity' => 4],
        ], ['discount' => '2.00'])
            ->assertCreated()
            ->assertJsonPath('subtotal', '32.00')   // 12.00 + 4 x 5.00
            ->assertJsonPath('discount', '2.00')
            ->assertJsonPath('total', '30.00');
    }

    public function test_tax_is_added_per_line(): void
    {
        $this->actingAsRole('Cashier');
        $medicine = Medicine::create([
            'name' => 'Taxed Syrup', 'dosage_form' => 'Syrup', 'strength' => '100 ml',
            'unit_id' => Unit::first()->id, 'selling_price' => '10.00', 'mrp' => '12.00',
            'tax_rate' => '5.00', 'is_active' => true,
        ]);
        app(\App\Services\StockService::class)->receive($medicine, [
            'batch_no' => 'TS-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 20,
        ]);

        $this->sale([['medicine_id' => $medicine->id, 'sale_unit' => 'unit', 'quantity' => 2]])
            ->assertCreated()
            ->assertJsonPath('subtotal', '20.00')
            ->assertJsonPath('tax_total', '1.00')
            ->assertJsonPath('total', '21.00');
    }

    public function test_cannot_sell_by_a_pack_the_medicine_does_not_have(): void
    {
        $this->actingAsRole('Cashier');
        $medicine = Medicine::create([
            'name' => 'Single Bottle', 'dosage_form' => 'Syrup', 'strength' => '100 ml',
            'unit_id' => Unit::first()->id, 'selling_price' => '50.00', 'mrp' => '55.00',
            'tax_rate' => '0', 'is_active' => true,
        ]);
        app(\App\Services\StockService::class)->receive($medicine, [
            'batch_no' => 'SB-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 10,
        ]);

        $this->sale([['medicine_id' => $medicine->id, 'sale_unit' => 'strip', 'quantity' => 1]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.sale_unit');
    }

    public function test_expired_stock_is_never_sold(): void
    {
        $this->actingAsRole('Cashier');
        $before = $this->stockOf('Reset');

        $this->sale([['medicine_id' => $this->med('Reset')->id, 'sale_unit' => 'unit', 'quantity' => 1]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->assertSame($before, $this->stockOf('Reset'));
    }

    public function test_cannot_sell_more_than_is_in_stock_and_nothing_is_saved(): void
    {
        $this->actingAsRole('Cashier');
        $napa = $this->med('Napa');
        $seclo = $this->med('Seclo');

        // First line is fine, second needs more than exists: the whole sale is rolled back.
        $this->sale([
            ['medicine_id' => $napa->id, 'sale_unit' => 'unit', 'quantity' => 5],
            ['medicine_id' => $seclo->id, 'sale_unit' => 'box', 'quantity' => 999],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.1.quantity');

        $this->assertSame(540, $this->stockOf('Napa'));
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertSame(0, StockMovement::where('type', 'sale')->count());
    }

    public function test_out_of_stock_medicine_cannot_be_sold(): void
    {
        $this->actingAsRole('Cashier');

        $this->sale([['medicine_id' => $this->med('Ace')->id, 'sale_unit' => 'unit', 'quantity' => 1]])
            ->assertUnprocessable();
    }

    public function test_underpayment_is_rejected_and_stock_is_untouched(): void
    {
        $this->actingAsRole('Cashier');

        $this->sale([['medicine_id' => $this->med('Napa')->id, 'sale_unit' => 'box', 'quantity' => 1]], ['amount_paid' => '50'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount_paid');

        $this->assertSame(540, $this->stockOf('Napa'));
    }

    public function test_discount_cannot_exceed_the_bill(): void
    {
        $this->actingAsRole('Cashier');

        $this->sale([['medicine_id' => $this->med('Napa')->id, 'sale_unit' => 'unit', 'quantity' => 1]], ['discount' => '500'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('discount');
    }

    public function test_prescription_medicine_needs_a_pharmacist_and_confirmation(): void
    {
        $moxacil = $this->med('Moxacil');
        $line = ['medicine_id' => $moxacil->id, 'sale_unit' => 'unit', 'quantity' => 8];

        // Cashiers cannot sell it, even when "confirmed".
        $this->actingAsRole('Cashier');
        $this->sale([$line + ['pharmacist_confirmed' => true]])->assertUnprocessable();

        // A pharmacist must also confirm the prescription.
        $this->actingAsRole('Pharmacist');
        $this->sale([$line])->assertUnprocessable()->assertJsonValidationErrors('items.0.pharmacist_confirmed');

        $this->sale([$line + ['pharmacist_confirmed' => true]])->assertCreated();
        $this->assertSame(400 - 8, $this->stockOf('Moxacil'));
    }

    public function test_receiving_a_batch_writes_a_purchase_movement(): void
    {
        $this->actingAsRole('Pharmacist');
        $ace = $this->med('Ace');

        $this->postJson('/api/batches', [
            'medicine_id' => $ace->id,
            'batch_no' => 'ACE-NEW',
            'expiry_date' => now()->addYear()->toDateString(),
            'purchase_price' => '0.90',
            'qty' => 500,
        ])->assertCreated();

        $this->assertSame(500, $this->stockOf('Ace'));
        $this->assertDatabaseHas('stock_movements', ['medicine_id' => $ace->id, 'type' => 'purchase', 'quantity' => 500]);
    }

    public function test_cannot_receive_a_batch_that_is_already_expired(): void
    {
        $this->actingAsRole('Pharmacist');

        $this->postJson('/api/batches', [
            'medicine_id' => $this->med('Ace')->id,
            'batch_no' => 'ACE-OLD',
            'expiry_date' => now()->subDay()->toDateString(),
            'qty' => 10,
        ])->assertUnprocessable()->assertJsonValidationErrors('expiry_date');
    }

    public function test_cashier_cannot_receive_stock(): void
    {
        $this->actingAsRole('Cashier');

        $this->postJson('/api/batches', [
            'medicine_id' => $this->med('Ace')->id,
            'batch_no' => 'X',
            'expiry_date' => now()->addYear()->toDateString(),
            'qty' => 10,
        ])->assertForbidden();
    }
}
