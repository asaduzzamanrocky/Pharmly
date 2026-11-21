<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Generic;
use App\Models\Medicine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class StoreCatalogueApiTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    public function test_the_whole_active_uncontrolled_catalogue_is_listed_with_its_stock_status_in_stock_first(): void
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

        $rows = collect($this->getJson('/api/store/products')->assertOk()->json('data'));

        // inactive and controlled never; everything else is listed, in stock first
        $this->assertSame('Napa', $rows[0]['name']);
        $this->assertEqualsCanonicalizing(['Napa', 'NotOnline', 'NoStock', 'ExpiredOnly'], $rows->pluck('name')->all());
        $by = $rows->keyBy('name');
        $this->assertSame('in_stock', $by['Napa']['stock_status']);
        $this->assertTrue($by['Napa']['can_order_online']);
        $this->assertSame('out_of_stock', $by['NoStock']['stock_status']);
        $this->assertSame('out_of_stock', $by['ExpiredOnly']['stock_status']);   // expired batches never count
        $this->assertFalse($by['NoStock']['can_order_online']);
        $this->assertTrue($by['NoStock']['can_request']);
        $this->assertSame('in_stock', $by['NotOnline']['stock_status']);           // in the shop...
        $this->assertFalse($by['NotOnline']['can_order_online']);                  // ...but not sold online
        $this->assertFalse($by['NotOnline']['sold_online']);
    }

    public function test_low_stock_and_the_stock_and_other_filters(): void
    {
        $generic = Generic::create(['name' => 'Paracetamol']);
        $brand = Brand::create(['name' => 'Square']);
        $low = $this->medicine('LowOne', ['reorder_level' => 10, 'generic_id' => $generic->id, 'brand_id' => $brand->id]);
        $this->batch($low, 5);
        $ok = $this->medicine('PlentyOne', ['reorder_level' => 10]);
        $this->batch($ok, 500);
        $this->medicine('GoneOne', ['generic_id' => $generic->id]);

        $by = collect($this->getJson('/api/store/products')->json('data'))->keyBy('name');
        $this->assertSame('low_stock', $by['LowOne']['stock_status']);
        $this->assertSame('in_stock', $by['PlentyOne']['stock_status']);

        $names = fn (string $q) => collect($this->getJson("/api/store/products?$q")->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['LowOne', 'PlentyOne'], $names('stock=in'));
        $this->assertSame(['GoneOne'], $names('stock=out'));
        $this->assertSame(['GoneOne', 'LowOne'], $names('generic_id='.$generic->id));
        $this->assertSame(['LowOne'], $names('brand_id='.$brand->id));
        $this->assertSame(['Square'], array_column($this->getJson('/api/store/brands?q=squ')->assertOk()->json(), 'name'));
        $this->assertSame(['Paracetamol'], array_column($this->getJson('/api/store/generics?q=para')->assertOk()->json(), 'name'));
    }

    public function test_a_controlled_medicine_is_never_listed_orderable_or_requestable(): void
    {
        $c = $this->medicine('Diazepam', ['is_controlled' => true, 'requires_prescription' => true, 'selling_price' => '9.00']);
        $this->batch($c, 100);

        $this->assertSame([], $this->getJson('/api/store/products?search=diazepam')->assertOk()->json('data'));
        $p = $this->getJson("/api/store/products/{$c->id}")->assertOk()->json();
        $this->assertTrue($p['store_only']);
        $this->assertFalse($p['can_order_online']);
        $this->assertFalse($p['can_request']);
        $this->assertFalse($p['in_stock']);          // never reveals the shop's stock of a controlled medicine
        $this->assertNull($p['price_per_unit']);
        $this->assertSame([], $p['packs']);
        $this->assertArrayNotHasKey('alternatives', $p);
    }

    public function test_inactive_and_unknown_products_cannot_be_opened_by_id(): void
    {
        $inactive = $this->medicine('Gone', ['is_active' => false]);
        $this->batch($inactive, 100);

        $this->getJson("/api/store/products/{$inactive->id}")->assertNotFound();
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

    public function test_out_of_stock_product_offers_level_one_and_two_alternatives_only_when_they_can_be_bought(): void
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
        $this->assertSame(['Ace', 'Ace 1g'], array_column($p['alternatives'], 'name'));
        $this->assertSame([1, 2], array_column($p['alternatives'], 'alt_level'));   // level 2 is flagged; level 3 and offline / no-stock ones never appear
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

    public function test_a_customer_cannot_page_deeper_than_100_pages_and_is_told_to_use_search(): void
    {
        $this->artisan('medicine:seed-bulk', ['count' => 1300, '--online' => 100, '--stock' => 100])->assertSuccessful();

        $first = $this->getJson('/api/store/products?per_page=12')->assertOk();
        $this->assertGreaterThan(100, $first->json('last_page'));
        $first->assertJsonPath('max_page', 100)->assertJsonPath('limited', true);

        $this->getJson('/api/store/products?per_page=12&page=100')->assertOk()->assertJsonPath('current_page', 100);
        $this->getJson('/api/store/products?per_page=12&page=101')->assertUnprocessable()->assertJsonValidationErrors('page')
            ->assertJsonPath('errors.page.0', fn ($m) => str_contains($m, 'Use search to find your medicine'));
        $this->getJson('/api/store/products?page=0')->assertUnprocessable();

        // search still finds a medicine that is far beyond page 100 of the plain list
        $deep = Medicine::orderByDesc('name')->first();
        $found = collect($this->getJson('/api/store/products?search='.urlencode($deep->name))->json('data'))->pluck('name');
        $this->assertTrue($found->contains($deep->name));
    }

    public function test_a_small_catalogue_is_not_marked_as_limited(): void
    {
        $this->batch($this->medicine('Napa'), 10);

        $this->getJson('/api/store/products')->assertOk()->assertJsonPath('limited', false)->assertJsonPath('max_page', 100);
    }

    public function test_form_price_range_and_sort_filters(): void
    {
        $a = $this->medicine('Alpha', ['dosage_form' => 'Tablet', 'selling_price' => 5]);
        $b = $this->medicine('Bravo', ['dosage_form' => 'Syrup', 'selling_price' => 50]);
        $c = $this->medicine('Charlie', ['dosage_form' => 'Tablet', 'selling_price' => 20]);
        foreach ([$a, $b, $c] as $m) {
            $this->batch($m, 100);
        }

        $names = fn (string $qs) => collect($this->getJson('/api/store/products?'.$qs)->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['Alpha', 'Charlie'], $names('form=Tablet'));
        $this->assertSame(['Bravo', 'Charlie'], $names('price_min=10'));
        $this->assertSame(['Alpha'], $names('price_max=10'));
        $this->assertSame(['Bravo', 'Charlie', 'Alpha'], $names('sort=price_desc'));
        $this->assertSame(['Alpha', 'Charlie', 'Bravo'], $names('sort=price_asc'));
        $this->getJson('/api/store/products?sort=bogus')->assertStatus(422);
    }
}
