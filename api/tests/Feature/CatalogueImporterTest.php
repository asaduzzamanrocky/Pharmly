<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\AuditLog;
use App\Models\ControlledGeneric;
use App\Models\Medicine;
use App\Models\MedicineImport;
use App\Services\Import\CatalogueImporter;
use App\Services\Import\RowReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class CatalogueImporterTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private const HEAD = "brand id,brand name,type,slug,dosage form,generic,strength,manufacturer,package container,Package Size\n";

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pfi_'.uniqid();
        mkdir($this->dir);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** @param list<string> $rows CSV lines without the header */
    private function file(array $rows, string $name = 'm.csv'): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.$name;
        file_put_contents($path, self::HEAD.implode("\n", $rows)."\n");

        return $path;
    }

    private function import(string $path, bool $apply = false): array
    {
        $info = RowReader::inspect($path, 'csv');
        $map = app(CatalogueImporter::class)->suggestMapping($info['columns']);

        return app(CatalogueImporter::class)->run($path, 'csv', $map, ['dry_run' => ! $apply, 'errors_file' => $this->dir.'/errors.csv', 'review_file' => $this->dir.'/review.csv']);
    }

    private function sample(): array
    {
        return [
            '1,A-Cold,allopathic,a-cold,Syrup,Bromhexine,4 mg/5 ml,ACME Ltd.,100 ml bottle: ৳ 40.12,',
            "2,Napa,allopathic,napa,Tablet,Paracetamol,500 mg,Beximco,\"Unit Price: ৳ 1.20,(10's pack: ৳ 12.00),\",\"(10's pack: ৳ 12.00)\"",
            "3,Seclo,allopathic,seclo,Capsule,Omeprazole,20 mg,Square,\"Unit Price: ৳ 5.00,(10's pack: ৳ 50.00),(30's pack: ৳ 150.00),\",\"(10's pack: ৳ 50.00),(30's pack: ৳ 150.00)\"",
            '4,Herbacure,herbal,herbacure,Syrup,,100 ml,Herb Co,200 ml bottle: ৳ 90.00,',
        ];
    }

    // ---- dry run ----

    public function test_a_dry_run_reports_everything_and_changes_nothing(): void
    {
        $tables = ['medicines', 'generics', 'brands', 'categories', 'units', 'batches', 'stock_movements', 'medicine_imports', 'audit_logs'];
        $before = array_map(fn ($t) => DB::table($t)->count(), $tables);

        $r = $this->import($this->file($this->sample()));

        $this->assertSame(4, $r['rows_read']);
        $this->assertSame(4, $r['would_create']);
        $this->assertSame(0, $r['would_update']);
        $this->assertFalse($r['applied']);
        $this->assertFalse($r['creates_stock']);
        $this->assertSame(3, $r['new_generics']);                       // Bromhexine, Paracetamol, Omeprazole
        $this->assertSame(4, $r['new_manufacturers']);
        $this->assertSame($before, array_map(fn ($t) => DB::table($t)->count(), $tables), 'a dry run must not change any table');
        $this->assertFileExists($this->dir.'/errors.csv');              // only the report files are written
    }

    // ---- create, pack and price conversion, type kept ----

    public function test_apply_creates_the_catalogue_with_pack_conversion_and_the_file_type_and_id_kept(): void
    {
        $r = $this->import($this->file($this->sample()), apply: true);

        $this->assertSame(4, $r['created']);
        $napa = Medicine::where('name', 'Napa')->firstOrFail();
        $this->assertSame(10, $napa->units_per_strip);                   // the 10's pack is the strip
        $this->assertSame(1, $napa->strips_per_box);
        $this->assertSame('1.20', $napa->selling_price);                // price per tablet
        $this->assertSame('1.20', $napa->mrp);
        $seclo = Medicine::where('name', 'Seclo')->firstOrFail();
        $this->assertSame([10, 3], [$seclo->units_per_strip, $seclo->strips_per_box]);   // packs of 10 and 30: 10 per strip, 3 strips per box
        $this->assertSame('5.00', $seclo->selling_price);
        $bottle = Medicine::where('name', 'A-Cold')->firstOrFail();
        $this->assertSame([1, 1], [$bottle->units_per_strip, $bottle->strips_per_box]);
        $this->assertSame('40.12', $bottle->selling_price);              // the price of the bottle
        $this->assertSame('Bottle', DB::table('units')->where('id', $bottle->unit_id)->value('name'));
        $this->assertSame('Tablet', DB::table('units')->where('id', $napa->unit_id)->value('name'));

        $this->assertSame('allopathic', $napa->import_type);             // the file's type is kept, never used as the category
        $this->assertSame('2', $napa->import_ref);
        $this->assertNull($napa->category_id);
        $this->assertSame('herbal', Medicine::where('name', 'Herbacure')->value('import_type'));
        $this->assertNull(Medicine::where('name', 'Herbacure')->value('generic_id'));

        foreach (Medicine::all() as $m) {
            $this->assertFalse((bool) $m->is_online, 'imported medicines are never switched on for online sale');
            $this->assertTrue((bool) $m->is_active);
            $this->assertTrue((bool) $m->imported_unreviewed);
        }
        $this->assertSame('ACME Ltd.', DB::table('brands')->where('id', $bottle->brand_id)->value('name'));
    }

    public function test_the_import_creates_no_stock_no_batches_and_no_movements(): void
    {
        $this->import($this->file($this->sample()), apply: true);

        $this->assertSame(0, DB::table('batches')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(0, DB::table('sales')->count());
    }

    // ---- update and unchanged ----

    public function test_running_again_is_unchanged_and_a_changed_price_updates_only_that_row(): void
    {
        $rows = $this->sample();
        $path = $this->file($rows);
        $this->import($path, apply: true);
        $before = Medicine::where('name', 'Seclo')->value('updated_at');

        $again = $this->import($path, apply: true);
        $this->assertSame(0, $again['created']);
        $this->assertSame(0, $again['updated']);
        $this->assertSame(4, Medicine::count());

        $rows[1] = str_replace('1.20', '1.50', $rows[1]);
        $dry = $this->import($this->file($rows, 'm2.csv'));
        $this->assertSame([0, 1, 3], [$dry['would_create'], $dry['would_update'], $dry['unchanged']]);
        $up = $this->import($this->file($rows, 'm2.csv'), apply: true);
        $this->assertSame(1, $up['updated']);
        $this->assertSame('1.50', Medicine::where('name', 'Napa')->value('selling_price'));
        $this->assertEquals($before, Medicine::where('name', 'Seclo')->value('updated_at'));
    }

    public function test_a_hand_made_medicine_is_matched_and_its_online_and_stock_settings_are_kept(): void
    {
        $manual = $this->medicine('Napa', ['strength' => '500 mg', 'dosage_form' => 'Tablet', 'is_online' => true, 'reorder_level' => 77]);
        $manual->update(['brand_id' => DB::table('brands')->insertGetId(['name' => 'Beximco', 'created_at' => now(), 'updated_at' => now()])]);
        $this->batch($manual, 50);

        $r = $this->import($this->file($this->sample()), apply: true);

        $this->assertSame(3, $r['created']);
        $this->assertSame(1, $r['updated']);                              // Napa was matched, not duplicated
        $this->assertSame(1, Medicine::where('name', 'Napa')->count());
        $fresh = $manual->fresh();
        $this->assertTrue((bool) $fresh->is_online);                      // the owner's online choice is not touched
        $this->assertSame(77, (int) $fresh->reorder_level);
        $this->assertSame('1.20', $fresh->selling_price);
        $this->assertSame(50, (int) DB::table('batches')->where('medicine_id', $manual->id)->sum('qty_available'));   // stock untouched
    }

    // ---- duplicates ----

    public function test_duplicates_are_skipped_and_different_packs_of_the_same_brand_stay_separate(): void
    {
        $rows = [
            '1,Glarine,allopathic,g,SC Injection,Insulin Glargine,100 IU/ml,Ac,3 ml vial: ৳ 600.00,',
            '2,Glarine,allopathic,g,SC Injection,Insulin Glargine,100 IU/ml,Ac,3 ml vial: ৳ 600.00,',                  // identical: duplicate
            '3,Glarine,allopathic,g,SC Injection,Insulin Glargine,100 IU/ml,Ac,3 ml vial: ৳ 650.00,',                  // same pack, other price: conflict
            "4,Glarine,allopathic,g,SC Injection,Insulin Glargine,100 IU/ml,Ac,\"3 ml biopen: ৳ 950.00,(5's pack: ৳ 4,750.00),\",",   // a different pack: kept
        ];
        $r = $this->import($this->file($rows), apply: true);

        $this->assertSame(2, $r['created']);
        $this->assertSame(2, $r['skipped']);
        $this->assertSame(1, $r['errors']['duplicate_in_file']['count']);
        $this->assertSame(1, $r['errors']['same_pack_other_price']['count']);
        $this->assertSame(['600.00', '950.00'], Medicine::orderBy('id')->pluck('selling_price')->all());
        $errors = file_get_contents($this->dir.'/errors.csv');
        $this->assertStringContainsString('Same medicine, pack and price as line 2', $errors);
        $this->assertStringContainsString('another price', $errors);
    }

    // ---- split rows ----

    public function test_a_row_with_several_containers_becomes_one_medicine_per_container_and_is_listed(): void
    {
        $rows = [
            '1,Apelin,allopathic,a,Syrup,Cetirizine,,Maker,"100 ml bottle: ৳ 60.00,450 ml bottle: ৳ 200.00",',
            "2,Mixpack,allopathic,m,Tablet,Vit,,Maker,\"Unit Price: ৳ 6.00,(30's pack: ৳ 180.00),,Unit Price: ৳ 7.00,(50's pack: ৳ 350.00),\",",
            '3,Same,allopathic,s,Syrup,X,,Maker,"100 ml bottle: ৳ 10.00,100 ml bottle: ৳ 20.00",',                     // cannot be told apart: not safe to split
            "4,Packs,allopathic,p,Tablet,Y,,Maker,\"Unit Price: ৳ 5.00,(30's pack: ৳ 150.00),,Unit Price: ৳ 5.00,(50's pack: ৳ 250.00),\",",   // same unit price: ONE medicine
        ];
        $r = $this->import($this->file($rows), apply: true);

        $this->assertEqualsCanonicalizing(['Apelin (100 ml bottle)', 'Apelin (450 ml bottle)', 'Mixpack (30\'s pack)', 'Mixpack (50\'s pack)', 'Packs'], Medicine::pluck('name')->all());
        $this->assertSame('60.00', Medicine::where('name', 'Apelin (100 ml bottle)')->value('selling_price'));
        $this->assertSame('200.00', Medicine::where('name', 'Apelin (450 ml bottle)')->value('selling_price'));
        $this->assertSame(1, $r['errors']['price_unclear']['count']);                        // "Same": kept out, in the errors file
        $this->assertSame(2, $r['review']['split_row']);
        $review = file_get_contents($this->dir.'/review.csv');
        $this->assertStringContainsString('Apelin (100 ml bottle) 60.00', $review);
        $this->assertStringContainsString("Mixpack (30's pack) 6.00", $review);
        $this->assertSame(1, $r['review']['pack_gap']);                                       // "Packs": sizes 30 and 50 do not fit a strip and box

        // the split medicines are re-matched on a second run (no duplicates)
        $again = $this->import($this->file($rows), apply: true);
        $this->assertSame(0, $again['created']);
        $this->assertSame(5, Medicine::count());
    }

    public function test_the_pack_size_column_that_repeats_the_packs_of_the_price_text_does_not_corrupt_a_split_row(): void
    {
        $rows = ["1,Caldolin,allopathic,c,Tablet,Calcium,500 mg,Maker,\"Unit Price: ৳ 5.67,(30's pack: ৳ 170.00),,Unit Price: ৳ 5.00,(20's pack: ৳ 100.00),\",\"(30's pack: ৳ 170.00),(20's pack: ৳ 100.00)\""];
        $this->import($this->file($rows), apply: true);

        $a = Medicine::where('name', "Caldolin (30's pack)")->firstOrFail();
        $b = Medicine::where('name', "Caldolin (20's pack)")->firstOrFail();
        $this->assertSame([30, 1, '5.67'], [$a->units_per_strip, $a->strips_per_box, $a->selling_price]);
        $this->assertSame([20, 1, '5.00'], [$b->units_per_strip, $b->strips_per_box, $b->selling_price]);   // not 1 and 1 with a pack-gap
    }

    // ---- price limits ----

    public function test_prices_zero_missing_and_over_the_limit_are_skipped_and_high_ones_are_listed_for_review(): void
    {
        $rows = [
            '1,Zero,allopathic,z,Tablet,A,5 mg,M,Unit Price: ৳ 0.00,',
            '2,NoPrice,allopathic,n,Capsule,B,2 billion,M,Price Unavailable,',
            '3,Big,allopathic,b,IV Infusion,C,1 mg,M,10 ml vial: ৳ 999999.00,',
            '4,TooBig,allopathic,t,IV Infusion,D,1 mg,M,10 ml vial: ৳ 1000000.00,',
            '5,Mid,allopathic,mm,IV Infusion,E,1 mg,M,"10 ml vial: ৳ 50,000.00",',
            '6,Low,allopathic,l,IV Infusion,F,1 mg,M,"10 ml vial: ৳ 49,999.00",',
        ];
        $r = $this->import($this->file($rows), apply: true);

        $this->assertEqualsCanonicalizing(['Big', 'Mid', 'Low'], Medicine::pluck('name')->all());
        $this->assertSame(1, $r['errors']['zero_price']['count']);
        $this->assertSame(1, $r['errors']['no_price']['count']);
        $this->assertSame(1, $r['errors']['very_high_price']['count']);
        $this->assertSame(2, $r['review']['high_price']);                 // 999,999 and 50,000 are listed; 49,999 is not
        $review = file_get_contents($this->dir.'/review.csv');
        $this->assertStringContainsString('999,999.00', $review);
        $this->assertStringNotContainsString('49,999.00 BDT', $review);
    }

    public function test_bad_rows_never_stop_the_good_ones_and_each_is_listed_with_its_line(): void
    {
        $rows = [
            '1,,allopathic,x,Tablet,A,5 mg,M,Unit Price: ৳ 1.00,',            // no name
            '2,NoForm,allopathic,x,,A,5 mg,M,Unit Price: ৳ 1.00,',            // no form
            '3,Good,allopathic,g,Tablet,A,5 mg,M,Unit Price: ৳ 2.00,',
            '4,Odd,allopathic,o,Tablet,A,"%%%",M,Unit Price: ৳ 1.00,',          // a strength without letters or digits
        ];
        $r = $this->import($this->file($rows), apply: true);

        $this->assertSame(['Good'], Medicine::pluck('name')->all());
        $this->assertSame(3, $r['skipped']);
        $this->assertSame([2], $r['errors']['missing_name']['lines']);        // line 2 of the file (1 = header)
        $this->assertArrayHasKey('missing_form', $r['errors']);
        $this->assertArrayHasKey('strange_value', $r['errors']);
    }

    // ---- not in latest list: never delete, demo medicines excluded ----

    public function test_medicines_missing_from_the_next_file_are_flagged_never_deleted_and_hand_made_ones_are_excluded(): void
    {
        $demo = $this->medicine('Demo Hand Made');                         // made by hand: import_key is null
        $this->batch($demo, 30);
        $path = $this->file($this->sample());
        $this->import($path, apply: true);
        $stocked = Medicine::where('name', 'Napa')->firstOrFail();
        $this->batch($stocked, 20);                                         // an imported medicine that has stock

        $first = $this->import($this->file(array_slice($this->sample(), 2), 'm3.csv'), apply: true);   // the next file has only Seclo and Herbacure

        $this->assertSame(2, $first['flagged_not_in_latest_list']);        // A-Cold and Napa, nothing else
        $this->assertSame(5, Medicine::count());                            // nothing was deleted
        $this->assertTrue((bool) Medicine::where('name', 'Napa')->value('not_in_latest_list'));
        $this->assertTrue((bool) Medicine::where('name', 'A-Cold')->value('not_in_latest_list'));
        $this->assertFalse((bool) Medicine::where('name', 'Seclo')->value('not_in_latest_list'));
        $this->assertFalse((bool) $demo->fresh()->not_in_latest_list);      // the hand-made medicine is never flagged
        $this->assertSame(20, (int) DB::table('batches')->where('medicine_id', $stocked->id)->sum('qty_available'));   // its stock is intact

        // the flag clears when the medicine is back in a file
        $this->import($path, apply: true);
        $this->assertFalse((bool) Medicine::where('name', 'Napa')->value('not_in_latest_list'));
    }

    // ---- the review gate ----

    private function csvUpload(string $path): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('catalogue.csv', file_get_contents($path));
    }

    public function test_imported_medicines_are_hidden_blocked_and_unrequestable_online_until_an_official_list_is_imported_but_the_pos_still_sells(): void
    {
        $this->import($this->file($this->sample()), apply: true);
        $napa = Medicine::where('name', 'Napa')->firstOrFail();
        $napa->update(['is_online' => true]);
        $this->batch($napa, 100);
        [$token] = $this->registerCustomer();

        // hidden from the store
        $this->assertSame([], $this->getJson('/api/store/products?search=Napa')->json('data'));
        $this->getJson("/api/store/products/{$napa->id}")->assertNotFound();
        $this->assertSame([], collect($this->getJson('/api/store/categories')->json())->all());
        // cannot be ordered or requested
        $this->as($token)->postJson('/api/store/orders', $this->checkout($napa))->assertUnprocessable()->assertJsonValidationErrors('items.0.medicine_id');
        $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $napa->id])->assertUnprocessable();
        Cache::flush();
        $this->as($token)->postJson('/api/store/requests', ['name' => 'napa'])->assertUnprocessable();
        // the bulk tool will not switch it on
        $cat = $this->category('Pain');
        $other = Medicine::where('name', 'Seclo')->firstOrFail();
        $other->update(['category_id' => $cat->id]);
        $this->asStaff($this->staff('Admin'))->postJson('/api/medicines/bulk-online', ['action' => 'on', 'category_id' => $cat->id, 'preview' => true])
            ->assertOk()->assertJsonPath('will_change', 0)->assertJsonPath('skipped.under_review', 1);

        // the POS is not affected
        $pharmacist = $this->staff('Pharmacist');
        $this->asStaff($pharmacist)->getJson('/api/pos/search?q=Napa')->assertOk();
        $found = collect($this->asStaff($pharmacist)->getJson('/api/pos/search?q=Napa')->json('data') ?? $this->asStaff($pharmacist)->getJson('/api/pos/search?q=Napa')->json())->pluck('name')->all();
        $this->assertContains('Napa', $found);

        // an official list lifts the gate: the same medicine is visible and orderable again
        $csv = UploadedFile::fake()->createWithContent('list.csv', "name\nDiazepam\n");
        $this->asStaff($this->staff('Admin'))->post('/api/controlled-generics/import', ['file' => $csv, 'official' => 1, 'source_label' => 'DGDA 2024'], ['Accept' => 'application/json'])->assertOk();
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->assertSame(['Napa'], array_column($this->getJson('/api/store/products?search=Napa')->json('data'), 'name'));
    }

    public function test_the_banner_the_dashboard_and_preflight_show_the_gate_and_clear_with_an_official_list(): void
    {
        $this->assertSame('PASS', collect(app(PreflightCommand::class)->checks())->firstWhere('check', 'catalogue review')['level']);      // nothing imported: no gate
        $this->import($this->file($this->sample()), apply: true);

        $admin = $this->staff('Admin');
        $this->asStaff($admin)->getJson('/api/catalogue/review-status')->assertOk()->assertJsonPath('active', true)->assertJsonPath('held', 4);
        $this->asStaff($this->staff('Cashier'))->getJson('/api/catalogue/review-status')->assertOk()->assertJsonPath('active', true);
        $d = $this->asStaff($admin)->getJson('/api/dashboard')->assertOk();
        $d->assertJsonPath('catalogue_review.active', true);
        $this->assertStringContainsString('Catalogue under review', $d->json('catalogue_review.message'));
        $this->assertNull($this->asStaff($this->staff('Manager'))->getJson('/api/dashboard')->json('catalogue_review'));
        $this->artisan('pharmaflow:preflight')->assertFailed()->expectsOutputToContain('Catalogue under review');

        ControlledGeneric::create(['name' => 'Diazepam', 'name_key' => 'diazepam', 'source' => 'DGDA', 'is_official' => true]);
        $this->asStaff($admin)->getJson('/api/catalogue/review-status')->assertJsonPath('active', false);
        $this->assertSame('PASS', collect(app(PreflightCommand::class)->checks())->firstWhere('check', 'catalogue review')['level']);
    }

    // ---- controlled review ----

    public function test_a_generic_on_the_controlled_list_is_listed_for_review_and_can_be_resolved(): void
    {
        ControlledGeneric::create(['name' => 'Omeprazole', 'name_key' => 'omeprazole', 'source' => 'by hand']);
        $r = $this->import($this->file($this->sample()), apply: true);

        $this->assertSame(1, $r['review']['controlled_review']);
        $seclo = Medicine::where('name', 'Seclo')->firstOrFail();
        $this->assertTrue((bool) $seclo->controlled_review);
        $this->assertFalse((bool) $seclo->is_online);

        $admin = $this->staff('Admin');
        $this->asStaff($admin)->getJson('/api/medicines/controlled-review')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('data.0.name', 'Seclo');
        $this->asStaff($this->staff('Pharmacist'))->getJson('/api/medicines/controlled-review')->assertForbidden();
        $this->asStaff($admin)->postJson('/api/medicines/controlled-review', ['ids' => [$seclo->id], 'decision' => 'controlled'])->assertOk()->assertJsonPath('resolved', 1);
        $fresh = $seclo->fresh();
        $this->assertFalse((bool) $fresh->controlled_review);
        $this->assertTrue((bool) $fresh->is_controlled);
        $this->assertTrue((bool) $fresh->requires_prescription);
        $this->assertSame(1, AuditLog::where('action', 'medicine_import.controlled_review')->count());
    }

    // ---- the API: upload, mapping, dry run, apply ----

    public function test_the_import_screen_api_needs_a_dry_run_of_the_same_file_and_mapping_before_apply(): void
    {
        $admin = $this->staff('Admin');
        $up = $this->asStaff($admin)->post('/api/medicine-imports', ['file' => $this->csvUpload($this->file($this->sample()))], ['Accept' => 'application/json'])->assertCreated();
        $id = $up->json('id');
        $up->assertJsonPath('rows', 4)->assertJsonPath('file_type', 'csv')->assertJsonPath('suggested_mapping.name', 'brand name')->assertJsonPath('suggested_mapping.price_text', 'package container');
        $this->assertCount(4, $up->json('sample'));
        $map = $up->json('suggested_mapping');

        // apply before any dry run is refused
        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/apply", ['mapping' => $map])->assertStatus(409);
        $this->assertSame(0, Medicine::count());

        // a dry run changes no catalogue data
        $dry = $this->asStaff($admin)->postJson("/api/medicine-imports/$id/dry-run", ['mapping' => $map])->assertOk();
        $dry->assertJsonPath('status', 'dry_run')->assertJsonPath('report.would_create', 4)->assertJsonPath('report.applied', false);
        $this->assertSame(0, Medicine::count());

        // another mapping than the one that was dry-run is refused
        $other = $map;
        unset($other['strength']);
        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/apply", ['mapping' => $other])->assertStatus(409);
        $this->assertSame(0, Medicine::count());

        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/apply", ['mapping' => $map])->assertOk()->assertJsonPath('status', 'applied')->assertJsonPath('report.created', 4);
        $this->assertSame(4, Medicine::count());
        $this->assertSame(1, AuditLog::where('action', 'medicine_import.applied')->count());
        $this->assertSame('applied', MedicineImport::find($id)->status);
        $this->asStaff($admin)->getJson('/api/medicine-imports')->assertOk()->assertJsonPath('imports.0.status', 'applied')->assertJsonPath('review.active', true);

        // a second apply of the same upload is refused (upload it again to run it again)
        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/apply", ['mapping' => $map])->assertStatus(409);
        $this->assertSame(4, Medicine::count());
    }

    public function test_the_errors_and_review_files_can_be_downloaded_and_only_by_an_admin(): void
    {
        $admin = $this->staff('Admin');
        $rows = array_merge($this->sample(), ['9,Zero,allopathic,z,Tablet,A,5 mg,M,Unit Price: ৳ 0.00,']);
        $id = $this->asStaff($admin)->post('/api/medicine-imports', ['file' => $this->csvUpload($this->file($rows))], ['Accept' => 'application/json'])->json('id');
        $map = MedicineImport::find($id)->columns;
        $map = app(CatalogueImporter::class)->suggestMapping($map);
        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/dry-run", ['mapping' => $map])->assertOk();

        $errors = $this->asStaff($admin)->get("/api/medicine-imports/$id/file/errors")->assertOk();
        $this->assertStringContainsString('The price is zero', $errors->streamedContent());
        $this->asStaff($admin)->get("/api/medicine-imports/$id/file/review")->assertOk();
        $this->asStaff($admin)->get("/api/medicine-imports/$id/file/other")->assertNotFound();

        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->asStaff($this->staff($role));
            $u->get('/api/medicine-imports')->assertForbidden();
            $u->post('/api/medicine-imports', ['file' => $this->csvUpload($this->file($this->sample()))], ['Accept' => 'application/json'])->assertForbidden();
            $u->postJson("/api/medicine-imports/$id/dry-run", ['mapping' => $map])->assertForbidden();
            $u->postJson("/api/medicine-imports/$id/apply", ['mapping' => $map])->assertForbidden();
            $u->get("/api/medicine-imports/$id/file/errors")->assertForbidden();
        }
    }

    public function test_the_mapping_is_checked_a_price_must_be_mapped_and_other_file_types_are_refused(): void
    {
        $admin = $this->staff('Admin');
        $id = $this->asStaff($admin)->post('/api/medicine-imports', ['file' => $this->csvUpload($this->file($this->sample()))], ['Accept' => 'application/json'])->json('id');

        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/dry-run", ['mapping' => ['name' => 'no such column', 'dosage_form' => 'dosage form']])->assertUnprocessable();
        $this->asStaff($admin)->postJson("/api/medicine-imports/$id/dry-run", ['mapping' => ['name' => 'brand name', 'dosage_form' => 'dosage form']])->assertUnprocessable();   // no price
        $this->asStaff($admin)->post('/api/medicine-imports', ['file' => UploadedFile::fake()->createWithContent('x.pdf', 'hello')], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    // ---- XLSX ----

    public function test_an_xlsx_file_is_read_with_its_sheets_and_imports_like_a_csv(): void
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'m.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Medicines');
        $writer->addRow(Row::fromValues(['brand name', 'dosage form', 'strength', 'generic', 'manufacturer', 'mrp']));
        $writer->addRow(Row::fromValues(['Napa', 'Tablet', '500 mg', 'Paracetamol', 'Beximco', 1.2]));
        $writer->addRow(Row::fromValues(['Ace', 'Tablet', '500 mg', 'Paracetamol', 'Square', 1.0]));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->getCurrentSheet()->setName('Other');
        $writer->addRow(Row::fromValues(['junk']));
        $writer->close();

        $info = RowReader::inspect($path, 'xlsx');
        $this->assertSame(['Medicines', 'Other'], $info['sheets']);
        $this->assertSame(2, $info['rows']);
        $this->assertSame(['brand name', 'dosage form', 'strength', 'generic', 'manufacturer', 'mrp'], $info['columns']);

        $map = app(CatalogueImporter::class)->suggestMapping($info['columns']);
        $r = app(CatalogueImporter::class)->run($path, 'xlsx', $map, ['dry_run' => false, 'sheet' => 'Medicines']);
        $this->assertSame(2, $r['created']);
        $this->assertSame('1.20', Medicine::where('name', 'Napa')->value('selling_price'));
    }
}
