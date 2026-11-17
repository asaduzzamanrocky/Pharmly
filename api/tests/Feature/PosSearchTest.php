<?php

namespace Tests\Feature;

use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PosSearchTest extends TestCase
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

    private function search(string $q): array
    {
        return $this->getJson('/api/pos/search?q='.urlencode($q))->assertOk()->json('data');
    }

    public function test_search_requires_login(): void
    {
        $this->getJson('/api/pos/search?q=napa')->assertUnauthorized();
    }

    public function test_delivery_role_cannot_use_pos_search(): void
    {
        $this->actingAsRole('Delivery');

        $this->getJson('/api/pos/search?q=napa')->assertForbidden();
    }

    public function test_in_stock_result_offers_tablet_strip_and_box_with_prices(): void
    {
        $this->actingAsRole('Cashier');

        $napa = collect($this->search('napa'))->firstWhere('name', 'Napa');

        $this->assertTrue($napa['in_stock']);
        $this->assertSame(40 + 500, $napa['stock_qty']);

        $units = collect($napa['sale_units'])->keyBy('key');
        $this->assertSame(['unit', 'strip', 'box'], $units->keys()->all());
        $this->assertSame('1.20', $units['unit']['price']);
        $this->assertSame('12.00', $units['strip']['price']);
        $this->assertSame('120.00', $units['box']['price']);
        $this->assertSame(5, $units['box']['max_qty']);   // 540 tablets = 5 full boxes
        $this->assertSame(54, $units['strip']['max_qty']);
        $this->assertSame('Tablet', $units['unit']['label']);
    }

    public function test_batches_are_listed_earliest_expiry_first(): void
    {
        $this->actingAsRole('Cashier');

        $napa = collect($this->search('napa'))->firstWhere('name', 'Napa');

        $this->assertSame(['NAPA-24A', 'NAPA-24B'], array_column($napa['batches'], 'batch_no'));
    }

    public function test_in_stock_medicines_come_before_out_of_stock_ones(): void
    {
        $this->actingAsRole('Cashier');

        $results = $this->search('paracetamol');

        $flags = array_column($results, 'in_stock');
        $this->assertContains(false, $flags);
        $this->assertSame($flags, collect($flags)->sortByDesc(fn ($f) => $f)->values()->all());
        $this->assertSame('Ace', collect($results)->firstWhere('name', 'Ace')['name']);
    }

    public function test_expired_stock_does_not_count(): void
    {
        $this->actingAsRole('Cashier');

        $reset = collect($this->search('reset'))->firstWhere('name', 'Reset');

        $this->assertFalse($reset['in_stock']);
        $this->assertSame(0, $reset['stock_qty']);
        $this->assertSame([], $reset['batches']);
    }

    public function test_search_finds_by_generic_name_and_by_barcode(): void
    {
        $this->actingAsRole('Cashier');
        Medicine::where('name', 'Napa')->update(['barcode' => '8901234567890']);

        $this->assertContains('Seclo', array_column($this->search('omeprazole'), 'name'));

        $byBarcode = $this->search('8901234567890');
        $this->assertCount(1, $byBarcode);
        $this->assertSame('Napa', $byBarcode[0]['name']);
    }

    public function test_search_forgives_a_typo(): void
    {
        $this->actingAsRole('Cashier');

        $this->assertContains('Paracetamol', array_column($this->search('paracetmol'), 'name'));
    }

    public function test_alternatives_for_out_of_stock_medicine_are_grouped_in_levels(): void
    {
        $this->actingAsRole('Cashier');
        $ace = Medicine::where('name', 'Ace')->firstOrFail();

        $response = $this->getJson("/api/pos/medicines/{$ace->id}/alternatives")->assertOk();

        $levels = collect($response->json('levels'))->keyBy('level');
        $names = fn (int $level) => array_column($levels[$level]['items'], 'name');

        // Same generic, same strength and form.
        $this->assertEqualsCanonicalizing(['Napa', 'Paracetamol'], $names(1));
        // Same generic, different strength.
        $this->assertSame(['Napa Extend'], $names(2));
        // Same drug class, different generic.
        $this->assertSame(['Ibuprofen'], $names(3));

        // Out-of-stock (Losectil, itself) and expired-only (Reset) never appear.
        $all = array_merge($names(1), $names(2), $names(3));
        $this->assertNotContains('Reset', $all);
        $this->assertNotContains('Ace', $all);

        foreach ($levels->flatMap(fn ($l) => $l['items']) as $item) {
            $this->assertTrue($item['in_stock']);
        }
    }

    public function test_medicine_saved_with_a_generic_name_joins_the_generic_group(): void
    {
        $this->actingAsRole('Pharmacist');
        $before = Generic::count();

        // Created like the admin form does: only a typed generic name, no generic_id.
        $id = $this->postJson('/api/medicines', [
            'name' => 'Fast', 'generic_name' => 'Paracetamol', 'dosage_form' => 'Tablet',
            'strength' => '500 mg', 'unit_id' => Unit::first()->id,
            'mrp' => '1.50', 'selling_price' => '1.20', 'tax_rate' => '0',
            'units_per_strip' => 12, 'strips_per_box' => null,
        ])->assertCreated()->assertJsonPath('units_per_strip', 12)->assertJsonPath('strips_per_box', 1)->json('id');

        $this->assertSame($before, Generic::count()); // reused, not duplicated
        $this->assertSame(
            Generic::where('name', 'Paracetamol')->value('id'),
            Medicine::find($id)->generic_id
        );

        app(StockService::class)->receive(Medicine::find($id), [
            'batch_no' => 'F-1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 50,
        ]);
        $ace = Medicine::where('name', 'Ace')->firstOrFail();
        $level1 = $this->getJson("/api/pos/medicines/{$ace->id}/alternatives")->json('levels.0.items');
        $this->assertContains('Fast', array_column($level1, 'name'));
    }

    public function test_alternatives_are_not_offered_for_controlled_medicines(): void
    {
        $this->actingAsRole('Pharmacist');
        $ace = Medicine::where('name', 'Ace')->firstOrFail();
        $ace->update(['is_controlled' => true]);

        $response = $this->getJson("/api/pos/medicines/{$ace->id}/alternatives")->assertOk();

        $this->assertTrue($response->json('blocked'));
        $this->assertSame([], $response->json('levels'));
    }

    public function test_controlled_medicines_are_not_suggested_as_alternatives(): void
    {
        $this->actingAsRole('Pharmacist');
        Medicine::where('name', 'Napa')->update(['is_controlled' => true]);
        $ace = Medicine::where('name', 'Ace')->firstOrFail();

        $level1 = $this->getJson("/api/pos/medicines/{$ace->id}/alternatives")->json('levels.0.items');

        $this->assertNotContains('Napa', array_column($level1, 'name'));
    }
}
