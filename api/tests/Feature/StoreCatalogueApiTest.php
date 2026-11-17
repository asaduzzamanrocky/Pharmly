<?php

namespace Tests\Feature;

use App\Models\Generic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class StoreCatalogueApiTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    public function test_only_online_active_uncontrolled_in_stock_medicines_are_listed(): void
    {
        $shown = $this->medicine('Napa');
        $this->batch($shown, 500);

        $hidden = [
            'Not online' => $this->medicine('NotOnline', ['is_online' => false]),
            'Inactive' => $this->medicine('Inactive', ['is_active' => false]),
            'Controlled' => $this->medicine('Diazepam', ['is_controlled' => true, 'requires_prescription' => true]),
            'No stock' => $this->medicine('NoStock'),
            'Only expired stock' => $this->medicine('ExpiredOnly'),
        ];
        foreach (['Not online', 'Inactive', 'Controlled'] as $k) {
            $this->batch($hidden[$k], 100);
        }
        $this->batch($hidden['Only expired stock'], 100, -1);

        $names = collect($this->getJson('/api/store/products')->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['Napa'], $names);
    }

    public function test_hidden_products_cannot_be_opened_by_id_either(): void
    {
        $controlled = $this->medicine('Diazepam', ['is_controlled' => true]);
        $this->batch($controlled, 100);
        $offline = $this->medicine('NotOnline', ['is_online' => false]);
        $this->batch($offline, 100);

        $this->getJson("/api/store/products/{$controlled->id}")->assertNotFound();
        $this->getJson("/api/store/products/{$offline->id}")->assertNotFound();
        $this->getJson('/api/store/products/99999')->assertNotFound();
    }

    public function test_search_and_category_filter(): void
    {
        $pain = $this->category('Pain');
        $gut = $this->category('Stomach');
        $a = $this->medicine('Napa', ['generic_name' => 'Paracetamol', 'category_id' => $pain->id]);
        $b = $this->medicine('Seclo', ['generic_name' => 'Omeprazole', 'category_id' => $gut->id]);
        $this->batch($a, 100);
        $this->batch($b, 100);

        $names = fn (string $q) => collect($this->getJson("/api/store/products?$q")->json('data'))->pluck('name')->all();

        $this->assertSame(['Napa'], $names('search=napa'));
        $this->assertSame(['Napa'], $names('search=paracetamol'));
        $this->assertSame(['Seclo'], $names("category_id={$gut->id}"));
        $this->assertSame([], $names('search=zzz'));
        $this->assertSame(['Napa', 'Seclo'], $names(''));
    }

    public function test_a_parent_category_includes_its_children(): void
    {
        $parent = $this->category('Medicines');
        $child = $this->category('Painkillers', $parent->id);
        $m = $this->medicine('Napa', ['category_id' => $child->id]);
        $this->batch($m, 100);

        $this->assertCount(1, $this->getJson("/api/store/products?category_id={$parent->id}")->json('data'));
        $cats = $this->getJson('/api/store/categories')->assertOk()->json();
        $this->assertSame([['id' => $parent->id, 'name' => 'Medicines', 'product_count' => 1]], $cats);
    }

    public function test_product_detail_shows_prices_per_tablet_strip_and_box_and_caps_stock(): void
    {
        $m = $this->medicine('Napa', ['selling_price' => '1.50', 'tax_rate' => 5]);
        $this->batch($m, 5000);

        $p = $this->getJson("/api/store/products/{$m->id}")->assertOk()->json();

        $this->assertSame('1.50', $p['price_per_unit']);
        $this->assertSame(['unit', 'strip', 'box'], array_column($p['packs'], 'unit'));
        $this->assertSame(['1.50', '15.00', '150.00'], array_column($p['packs'], 'price'));
        $this->assertSame([100, 100, 50], array_column($p['packs'], 'max_qty'));   // tablets capped at 100, 5000/100 = 50 boxes
        $this->assertTrue($p['in_stock']);
        $this->assertTrue($p['can_order_online']);
        $this->assertArrayNotHasKey('alternatives', $p);
        $this->assertArrayNotHasKey('stock_qty', $p);
    }

    public function test_out_of_stock_product_offers_level_one_alternatives_only(): void
    {
        $generic = Generic::create(['name' => 'Paracetamol']);
        $out = $this->medicine('Napa', ['generic_id' => $generic->id]);                       // no stock
        $same = $this->medicine('Ace', ['generic_id' => $generic->id]);                       // level 1
        $otherStrength = $this->medicine('Ace 1g', ['generic_id' => $generic->id, 'strength' => '1 g']); // level 2
        $noStock = $this->medicine('Fast', ['generic_id' => $generic->id]);
        $offline = $this->medicine('Hidden', ['generic_id' => $generic->id, 'is_online' => false]);
        foreach ([$same, $otherStrength, $offline] as $m) {
            $this->batch($m, 100);
        }

        $p = $this->getJson("/api/store/products/{$out->id}")->assertOk()->json();

        $this->assertFalse($p['in_stock']);
        $this->assertFalse($p['can_order_online']);
        $this->assertSame(['Ace'], array_column($p['alternatives'], 'name'));
        $this->assertNull($p['alternatives_note']);
    }

    public function test_prescription_product_alternatives_carry_the_pharmacist_note(): void
    {
        $generic = Generic::create(['name' => 'Amoxicillin']);
        $out = $this->medicine('Moxacil', ['generic_id' => $generic->id, 'requires_prescription' => true]);
        $alt = $this->medicine('Amoxil', ['generic_id' => $generic->id, 'requires_prescription' => true]);
        $this->batch($alt, 100);

        $p = $this->getJson("/api/store/products/{$out->id}")->assertOk()->json();

        $this->assertSame(['Amoxil'], array_column($p['alternatives'], 'name'));
        $this->assertStringContainsString('pharmacist will confirm', $p['alternatives_note']);
    }

    public function test_prescription_medicines_are_labelled_and_not_orderable_until_the_owner_allows_it(): void
    {
        $rx = $this->medicine('Amoxil', ['requires_prescription' => true]);
        $this->batch($rx, 100);

        $off = $this->getJson("/api/store/products/{$rx->id}")->json();
        $this->assertTrue($off['requires_prescription']);
        $this->assertFalse($off['can_order_online']);

        $this->setting('online_rx_enabled', '1');
        $this->assertTrue($this->getJson("/api/store/products/{$rx->id}")->json('can_order_online'));
    }

    public function test_store_settings_expose_the_licence_for_the_footer(): void
    {
        $this->setting('licence_no', 'DGDA-2026-0042');
        $this->setting('shop_name', 'Rahman Pharmacy');

        $this->getJson('/api/store/settings')->assertOk()
            ->assertJsonPath('licence_no', 'DGDA-2026-0042')
            ->assertJsonPath('shop_name', 'Rahman Pharmacy')
            ->assertJsonPath('online_rx_enabled', false)
            ->assertJsonMissingPath('bin');
    }

    public function test_home_returns_featured_products_and_categories(): void
    {
        $cat = $this->category('Pain');
        $m = $this->medicine('Napa', ['category_id' => $cat->id]);
        $this->batch($m, 100);

        $this->getJson('/api/store/home')->assertOk()
            ->assertJsonPath('featured.0.name', 'Napa')
            ->assertJsonPath('categories.0.name', 'Pain');
    }
}
