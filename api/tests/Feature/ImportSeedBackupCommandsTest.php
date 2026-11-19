<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Supplier;
use App\Models\User;
use App\Services\MedicineImporter;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** medicine:import, medicine:seed-bulk, backup:run and pos:demo safety. */
class ImportSeedBackupCommandsTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pf_'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function csv(string $body, string $name = 'm.csv'): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.$name;
        file_put_contents($path, $body);

        return $path;
    }

    private const HEAD = "name,generic,drug_class,strength,dosage_form,manufacturer,category,unit,mrp,selling_price,tax_rate,units_per_strip,strips_per_box,requires_prescription,is_controlled,barcode\n";

    private function sample(): string
    {
        return $this->csv(file_get_contents(base_path('database/import-samples/medicines-sample.csv')));
    }

    // ---- medicine:import ----

    public function test_import_creates_then_reports_unchanged_then_updates_only_the_changed_row(): void
    {
        $file = $this->sample();
        $this->artisan('medicine:import', ['file' => $file])->assertSuccessful();                      // no --apply: a dry run
        $this->assertSame(0, Medicine::count());
        $this->artisan('medicine:import', ['file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertSame(4, Medicine::count());
        $this->artisan('medicine:import', ['file' => $file, '--apply' => true])->assertSuccessful()->expectsOutputToContain('unchanged');
        $this->assertSame(4, Medicine::count());

        file_put_contents($file, str_replace('Napa,Paracetamol,Analgesic,500 mg,Tablet,Beximco Pharmaceuticals,Pain relief,Tablet,1.20,1.20', 'Napa,Paracetamol,Analgesic,500 mg,Tablet,Beximco Pharmaceuticals,Pain relief,Tablet,1.20,1.50', file_get_contents($file)));
        $updatedAt = Medicine::where('name', 'Seclo')->value('updated_at');
        $this->artisan('medicine:import', ['file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertEquals('1.50', Medicine::where('name', 'Napa')->value('selling_price'));
        $this->assertEquals($updatedAt, Medicine::where('name', 'Seclo')->value('updated_at'));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('medicine:import', ['file' => $this->sample(), '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Medicine::count());
        $this->assertSame(0, DB::table('brands')->count());
        $this->assertSame(0, DB::table('generics')->count());
    }

    public function test_the_match_key_ignores_case_and_spaces_but_not_the_manufacturer(): void
    {
        $importer = app(MedicineImporter::class);
        $file = $this->csv(self::HEAD
            ."Napa,Paracetamol,Analgesic,500 mg,Tablet,Beximco,Pain,Tablet,1,1,0,10,10,no,no,\n"
            ."  napa ,Paracetamol,Analgesic,500  MG,tablet,BEXIMCO,Pain,Tablet,1,1,0,10,10,no,no,\n"
            ."Napa,Paracetamol,Analgesic,500 mg,Tablet,Another Maker,Pain,Tablet,1,1,0,10,10,no,no,\n");
        $r = $importer->import($file);
        $this->assertSame(2, Medicine::count());
        $this->assertSame(2, $r['created']);
    }

    public function test_bad_rows_are_skipped_with_line_numbers_and_never_stop_the_rest(): void
    {
        $file = $this->csv(self::HEAD
            ."Good,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,0,10,10,no,no,\n"
            .",Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,0,10,10,no,no,\n"
            ."NoPrice,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,abc,1,0,10,10,no,no,\n"
            ."Negative,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,-1,1,0,10,10,no,no,\n"
            ."BigTax,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,150,10,10,no,no,\n"
            ."Pack,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,0,2.5,10,no,no,\n"
            ."Good,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,0,10,10,no,no,\n"
            ."Another,Gen,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,0,10,10,no,no,\n");
        $r = app(MedicineImporter::class)->import($file);
        $this->assertSame(2, $r['created']);
        $this->assertSame(6, $r['skipped']);   // missing name, 3 bad numbers, bad pack size, duplicate in file
        $lines = collect($r['reasons'])->flatMap(fn ($x) => $x['examples'])->sort()->values()->all();
        $this->assertSame([3, 4, 5, 6, 7, 8], $lines);
        $this->assertSame(['Another', 'Good'], Medicine::orderBy('name')->pluck('name')->all());
    }

    public function test_controlled_forces_prescription_and_imports_are_offline_with_the_default_reorder_level(): void
    {
        $this->setting('default_reorder_level', '25');
        app(MedicineImporter::class)->import($this->csv(self::HEAD."Calmex,Dia,Cls,5 mg,Tablet,Maker,Cat,Tablet,1,1,0,10,10,no,yes,\n"));
        $m = Medicine::firstOrFail();
        $this->assertTrue((bool) $m->is_controlled);
        $this->assertTrue((bool) $m->requires_prescription);
        $this->assertFalse((bool) $m->is_online);
        $this->assertSame(25, (int) $m->reorder_level);
    }

    public function test_a_missing_required_column_fails_clearly_and_bom_crlf_and_quotes_work(): void
    {
        $this->artisan('medicine:import', ['file' => $this->csv("name,strength\nNapa,500 mg\n")])->assertFailed();
        $file = $this->csv("\xEF\xBB\xBF".str_replace("\n", "\r\n", self::HEAD).'"Napa, Forte",Para,Cls,500 mg,Tablet,Maker,Cat,Tablet,1,1,0,10,10,no,no,'."\r\n");
        app(MedicineImporter::class)->import($file);
        $this->assertSame('Napa, Forte', Medicine::value('name'));
    }

    public function test_a_mapping_file_reads_other_header_names_and_brands_are_reused(): void
    {
        $map = $this->csv(json_encode(['name' => 'Brand', 'strength' => 'Str', 'dosage_form' => 'Form', 'manufacturer' => 'Company']), 'map.json');
        $file = $this->csv("Brand,Str,Form,Company\nAlpha,5 mg,Tablet,Same Co\nBeta,5 mg,Tablet,Same Co\n");
        $this->artisan('medicine:import', ['file' => $file, '--map' => $map, '--apply' => true])->assertFailed();   // no price column: a price must be mapped
        $file = $this->csv('Brand,Str,Form,Company,Cost
Alpha,5 mg,Tablet,Same Co,2.5
Beta,5 mg,Tablet,Same Co,3
');
        $map = $this->csv(json_encode(['name' => 'Brand', 'strength' => 'Str', 'dosage_form' => 'Form', 'manufacturer' => 'Company', 'mrp' => 'Cost']), 'map2.json');
        $this->artisan('medicine:import', ['file' => $file, '--map' => $map, '--apply' => true])->assertSuccessful();
        $this->assertSame(2, Medicine::count());
        $this->assertSame(1, DB::table('brands')->count(), 'the same manufacturer is created once');
    }

    // ---- medicine:seed-bulk ----

    public function test_seed_bulk_makes_medicines_is_repeatable_and_has_no_controlled_ones(): void
    {
        $this->artisan('medicine:seed-bulk', ['count' => 300, '--stock' => 20, '--online' => 50])->assertSuccessful();
        $this->assertSame(300, Medicine::count());
        $this->assertSame(0, Medicine::where('is_controlled', true)->count());
        $this->assertGreaterThan(0, Batch::count());
        $this->assertLessThan(150, Batch::count());
        $this->assertGreaterThan(0, Medicine::where('is_online', true)->count());
        $this->assertSame(Batch::count(), DB::table('stock_movements')->where('type', 'purchase')->count());
        $this->artisan('medicine:seed-bulk', ['count' => 300, '--stock' => 20, '--online' => 50])->assertSuccessful();
        $this->assertSame(300, Medicine::count(), 'same seed and options, no duplicates');
    }

    public function test_seed_bulk_refuses_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('medicine:seed-bulk', ['count' => 5])->assertFailed();
        $this->app['env'] = 'testing';
        $this->assertSame(0, Medicine::count());
    }

    // ---- pos:demo ----

    public function test_pos_demo_fresh_refuses_when_a_supplier_return_refers_to_a_demo_batch(): void
    {
        $this->seed(PosDemoSeeder::class);
        Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $u = User::factory()->create();
        $u->assignRole('Manager');
        $this->actingAs($u);
        $supplier = Supplier::create(['name' => 'Demo Supplier']);
        $batch = Batch::where('batch_no', 'NAPA-24A')->firstOrFail();
        $this->postJson('/api/supplier-returns', ['supplier_id' => $supplier->id, 'batch_id' => $batch->id, 'purchase_unit' => 'unit', 'quantity' => 1, 'reason' => 'Damaged'])->assertCreated();
        $before = Batch::count();
        $this->artisan('pos:demo', ['--fresh' => true])->assertFailed();
        $this->assertSame($before, Batch::count());
    }
}
