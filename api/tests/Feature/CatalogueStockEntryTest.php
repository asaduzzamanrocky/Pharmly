<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Brand;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Parts 1 and 2: stock entry starts from the catalogue, suggested prices, the MRP cap, batch prices and the POS default list. */
class CatalogueStockEntryTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function receive(Medicine $m, array $extra = [], ?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Manager'))->postJson('/api/batches', array_merge([
            'medicine_id' => $m->id, 'batch_no' => 'B'.uniqid(), 'expiry_date' => now()->addYear()->toDateString(), 'purchase_price' => 1.0, 'qty' => 100,
        ], $extra));
    }

    // ---- search ----

    public function test_the_catalogue_search_finds_unstocked_medicines_by_brand_generic_strength_manufacturer_barcode_and_typo_with_everything_a_stock_line_needs(): void
    {
        $maker = Brand::create(['name' => 'Beximco Pharma']);
        $g = Generic::create(['name' => 'Paracetamol']);
        $m = $this->medicine('Napa Cat', ['generic_id' => $g->id, 'generic_name' => 'Paracetamol', 'brand_id' => $maker->id, 'barcode' => '8901234500001', 'mrp' => '1.20', 'selling_price' => '1.20']);
        $staff = $this->staff('Pharmacist');
        foreach (['Napa Cat', 'paracetamol', '500 mg', 'beximco', '8901234500001', 'napa  cat'] as $q) {
            $names = collect($this->asStaff($staff)->getJson('/api/catalogue/search?q='.urlencode($q))->assertOk()->json('data'))->pluck('name')->all();
            $this->assertContains('Napa Cat', $names, $q);
        }
        $this->assertContains('Napa Cat', collect($this->asStaff($staff)->getJson('/api/catalogue/search?q=paracetmol')->json('data'))->pluck('name')->all());   // a typing mistake

        $row = $this->asStaff($staff)->getJson('/api/catalogue/search?q=Napa Cat')->json('data.0');
        $this->assertSame('Beximco Pharma', $row['manufacturer']);
        $this->assertSame(['unit' => 1, 'strip' => 10, 'box' => 100], $row['pack_sizes']);
        $this->assertSame(0, $row['stock_qty']);
        $this->assertFalse($row['needs_pack_confirmation']);
        $this->assertFalse($row['is_controlled']);
    }

    public function test_only_staff_who_can_receive_stock_may_search_the_catalogue_this_way(): void
    {
        $this->getJson('/api/catalogue/search?q=a')->assertUnauthorized();
        foreach (['Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/catalogue/search?q=napa')->assertForbidden();
        }
        foreach (['Admin', 'Manager', 'Pharmacist'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/catalogue/search?q=napa')->assertOk();
        }
    }

    // ---- suggested price ----

    public function test_the_suggested_price_per_tablet_strip_and_box_equals_the_catalogue_price_converted_and_never_exceeds_the_mrp(): void
    {
        $m = $this->medicine('Napa Price', ['mrp' => '1.20', 'selling_price' => '1.20', 'units_per_strip' => 10, 'strips_per_box' => 10]);
        $s = $this->asStaff($this->staff('Manager'))->getJson('/api/catalogue/search?q=Napa Price')->json('data.0.suggested');
        $this->assertSame('1.20', $s['unit']);
        $this->assertSame('12.00', $s['strip']);
        $this->assertSame('120.00', $s['box']);

        // a selling price above the MRP in the catalogue is never suggested
        $m->update(['selling_price' => '9.00']);
        $this->assertSame('1.20', $this->asStaff($this->staff('Manager'))->getJson('/api/catalogue/search?q=Napa Price')->json('data.0.suggested.unit'));
        // a lower selling price is the suggestion
        $m->update(['selling_price' => '1.00']);
        $this->assertSame('10.00', $this->asStaff($this->staff('Manager'))->getJson('/api/catalogue/search?q=Napa Price')->json('data.0.suggested.strip'));
    }

    public function test_rounding_to_whole_taka_applies_to_strip_and_box_only_and_is_an_admin_setting(): void
    {
        $this->medicine('Napa Round', ['mrp' => '1.23', 'selling_price' => '1.23']);
        $manager = $this->staff('Manager');
        $s = $this->asStaff($manager)->getJson('/api/catalogue/search?q=Napa Round')->json('data.0.suggested');
        $this->assertSame('12.30', $s['strip']);
        $admin = $this->staff('Admin');
        $vat = $this->asStaff($admin)->getJson('/api/settings/business')->json('vat_rate');
        $this->asStaff($manager)->putJson('/api/settings/business', ['vat_rate' => $vat, 'round_prices_to_taka' => true])->assertForbidden();
        $this->asStaff($admin)->putJson('/api/settings/business', ['vat_rate' => $vat, 'round_prices_to_taka' => true])->assertOk();
        $s = $this->asStaff($manager)->getJson('/api/catalogue/search?q=Napa Round')->json('data.0.suggested');
        $this->assertSame('1.23', $s['unit']);          // the tablet price is never rounded
        $this->assertSame('12.00', $s['strip']);
        $this->assertSame('123.00', $s['box']);
        $this->assertTrue($s['rounded']);
        $this->assertNotNull(AuditLog::where('action', 'settings.changed')->first());
    }

    // ---- batch prices, the MRP cap, audit ----

    public function test_a_batch_keeps_its_own_mrp_and_selling_price_and_defaults_to_the_catalogue_price(): void
    {
        $m = $this->medicine('Napa Batch', ['mrp' => '2.50', 'selling_price' => '2.00']);
        $b = $this->receive($m)->assertCreated();
        $this->assertSame('2.50', Batch::find($b->json('id'))->mrp);
        $this->assertSame('2.00', Batch::find($b->json('id'))->selling_price);
        $b2 = $this->receive($m, ['selling_price' => 2.2])->assertCreated();
        $this->assertSame('2.20', Batch::find($b2->json('id'))->selling_price);
        $this->assertSame('2.00', $m->fresh()->selling_price, 'the medicine price does not change unless asked');
    }

    public function test_a_price_above_the_catalogue_mrp_needs_a_manager_or_admin_and_a_reason_and_is_audited_while_the_cap_is_on(): void
    {
        $m = $this->medicine('Napa Cap', ['mrp' => '2.50', 'selling_price' => '2.00']);
        $pharmacist = $this->staff('Pharmacist');
        $this->receive($m, ['selling_price' => 3.0], $pharmacist)->assertUnprocessable()->assertJsonValidationErrors('selling_price');
        $this->receive($m, ['selling_price' => 3.0])->assertUnprocessable()->assertJsonValidationErrors('price_override_reason');
        $this->receive($m, ['selling_price' => 3.0, 'price_override_reason' => 'x'])->assertUnprocessable();
        $this->assertSame(0, Batch::count());
        $this->receive($m, ['selling_price' => 2.5, 'price_override_reason' => ''], $pharmacist)->assertCreated();       // exactly the MRP is fine
        $ok = $this->receive($m, ['selling_price' => 3.0, 'price_override_reason' => 'Supplier price rose'])->assertCreated();
        $this->assertSame('3.00', Batch::find($ok->json('id'))->selling_price);
        $log = AuditLog::where('action', 'price.above_mrp')->firstOrFail();
        $this->assertSame('Supplier price rose', $log->meta['reason']);
        $this->assertSame('3.00', $log->meta['selling_price']);

        // the Admin switches the cap off: no override needed
        $admin = $this->staff('Admin');
        $vat = $this->asStaff($admin)->getJson('/api/settings/business')->json('vat_rate');
        $this->asStaff($admin)->putJson('/api/settings/business', ['vat_rate' => $vat, 'enforce_mrp_cap' => false])->assertOk();
        $this->receive($m, ['selling_price' => 4.0], $pharmacist)->assertCreated();
    }

    public function test_the_cap_setting_is_on_by_default(): void
    {
        $this->assertSame('1', $this->asStaff($this->staff('Admin'))->getJson('/api/settings/business')->json('enforce_mrp_cap'));
    }

    public function test_making_a_received_price_the_current_selling_price_is_manager_or_admin_only_audited_and_never_touches_past_sales(): void
    {
        $m = $this->medicine('Napa Change', ['mrp' => '2.50', 'selling_price' => '2.00']);
        $this->receive($m, ['selling_price' => 2.2, 'set_current_price' => true], $this->staff('Pharmacist'))->assertUnprocessable()->assertJsonValidationErrors('set_current_price');
        $this->assertSame('2.00', $m->fresh()->selling_price);
        $this->receive($m, ['selling_price' => 2.2, 'set_current_price' => true])->assertCreated();
        $this->assertSame('2.20', $m->fresh()->selling_price);
        $log = AuditLog::where('action', 'medicine.price_changed')->firstOrFail();
        $this->assertSame('2.00', $log->meta['changes']['selling_price']['old']);
        $this->assertSame('2.20', $log->meta['changes']['selling_price']['new']);
    }

    public function test_goods_received_lines_carry_the_selling_price_with_the_same_rules_and_the_last_purchase_price_is_offered_per_supplier(): void
    {
        $m = $this->medicine('Napa Grn', ['mrp' => '2.50', 'selling_price' => '2.00']);
        $a = Supplier::create(['name' => 'Supplier A', 'is_active' => true]);
        $b = Supplier::create(['name' => 'Supplier B', 'is_active' => true]);
        $line = fn (array $x = []) => array_merge(['medicine_id' => $m->id, 'batch_no' => 'G'.uniqid(), 'expiry_date' => now()->addYear()->toDateString(), 'purchase_unit' => 'strip', 'quantity' => 2, 'pack_cost' => 12], $x);
        $post = fn (Supplier $s, array $l, ?object $as = null) => $this->asStaff($as ?? $this->staff('Manager'))->postJson('/api/goods-receipts', ['supplier_id' => $s->id, 'received_date' => now()->toDateString(), 'items' => [$l]]);

        $post($a, $line(['selling_price' => 3.0]))->assertUnprocessable()->assertJsonValidationErrors('items.0.price_override_reason');
        $post($a, $line(['selling_price' => 2.4]))->assertCreated();
        $this->assertSame('2.40', Batch::latest('id')->first()->selling_price);
        $post($b, $line(['pack_cost' => 20]))->assertCreated();

        $mgr = $this->staff('Manager');
        $this->assertSame('1.20', $this->asStaff($mgr)->getJson("/api/catalogue/search?q=Napa Grn&supplier_id={$a->id}")->json('data.0.last_purchase_price'));   // 12 per strip of 10
        $this->assertSame('2.00', $this->asStaff($mgr)->getJson("/api/catalogue/search?q=Napa Grn&supplier_id={$b->id}")->json('data.0.last_purchase_price'));
    }

    // ---- add a new medicine ----

    public function test_a_new_medicine_is_checked_against_the_catalogue_first_then_saved_audited_and_safe(): void
    {
        $this->medicine('Seclo', ['strength' => '20 mg']);
        $pharmacist = $this->staff('Pharmacist');
        $body = ['name' => 'Seclo', 'strength' => '20 mg', 'dosage_form' => 'Capsule', 'generic_name' => 'Omeprazole', 'manufacturer' => 'Square Pharma', 'units_per_strip' => 10, 'strips_per_box' => 3, 'mrp' => 7];

        $res = $this->asStaff($pharmacist)->postJson('/api/catalogue/medicines', $body)->assertStatus(409);
        $this->assertSame('Seclo', $res->json('matches.0.name'));
        $this->assertSame(1, Medicine::count());

        $made = $this->asStaff($pharmacist)->postJson('/api/catalogue/medicines', $body + ['confirm_not_duplicate' => true])->assertCreated();
        $m = Medicine::find($made->json('id'));
        $this->assertFalse($m->is_online);
        $this->assertFalse($m->is_controlled);
        $this->assertSame('7.00', $m->mrp);
        $this->assertSame('7.00', $m->selling_price);
        $this->assertSame(3, (int) $m->strips_per_box);
        $this->assertSame('Omeprazole', $m->generic->name);
        $this->assertSame('Square Pharma', $m->brand->name);
        $log = AuditLog::where('action', 'medicine.created')->firstOrFail();
        $this->assertSame($pharmacist->id, $log->user_id);

        // a different medicine has no duplicate warning; a generic that exists is reused, not created twice
        $this->asStaff($pharmacist)->postJson('/api/catalogue/medicines', ['name' => 'Zyx Unique', 'strength' => '5 mg', 'dosage_form' => 'Tablet', 'generic_name' => 'omeprazole', 'mrp' => 3])->assertCreated();
        $this->assertSame(1, Generic::whereRaw('LOWER(name) = ?', ['omeprazole'])->count());
        $this->asStaff($this->staff('Cashier'))->postJson('/api/catalogue/medicines', $body + ['confirm_not_duplicate' => true])->assertForbidden();
        $this->asStaff($pharmacist)->postJson('/api/catalogue/medicines', ['name' => 'x'])->assertUnprocessable();
    }

    // ---- POS default list ----

    public function test_the_pos_default_list_shows_only_stocked_medicines_and_never_the_whole_catalogue(): void
    {
        $sold = $this->medicine('Often Sold');
        $other = $this->medicine('Stocked Only');
        $this->medicine('Catalogue Only');
        $this->batch($sold, 100);
        $this->batch($other, 100);
        $cashier = $this->staff('Cashier');
        $names = collect($this->asStaff($cashier)->getJson('/api/pos/suggested')->assertOk()->json('data'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Often Sold', 'Stocked Only'], $names);
        $this->assertNotContains('Catalogue Only', $names);
    }

    public function test_the_pos_search_still_shows_an_unstocked_match_once_as_out_of_stock_and_not_addable(): void
    {
        $this->medicine('Napa Pos');
        $rows = $this->asStaff($this->staff('Cashier'))->getJson('/api/pos/search?q=Napa Pos')->json('data');
        $this->assertCount(1, $rows);
        $this->assertFalse($rows[0]['in_stock']);
        $this->assertSame(0, collect($rows[0]['sale_units'])->max('max_qty'));
    }
}
