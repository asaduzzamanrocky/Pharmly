<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ControlledGeneric;
use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\MedicineRequest;
use App\Services\ControlledList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class ControlledListTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function csv(string $content, string $name = 'list.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function admin()
    {
        return $this->asStaff($this->staff('Admin'));
    }

    // ---- the list: starts empty, Admin only, audited ----

    public function test_the_list_is_empty_until_a_medicine_is_marked_controlled_and_nothing_is_official(): void
    {
        $this->assertSame(0, ControlledGeneric::count());
        $s = $this->admin()->getJson('/api/controlled-generics/status')->assertOk();
        $s->assertJsonPath('official_loaded', false)->assertJsonPath('entries', 0)->assertJsonPath('warning', 'Controlled list not loaded from an official source');

        $generic = Generic::create(['name' => 'Diazepam']);
        $this->medicine('Seduxen', ['is_controlled' => true, 'requires_prescription' => true, 'generic_id' => $generic->id]);

        $e = ControlledGeneric::firstOrFail();
        $this->assertSame('Diazepam', $e->name);
        $this->assertFalse($e->is_official);
        $this->assertSame($generic->id, $e->generic_id);
        $this->assertSame('Generic of a medicine marked controlled', $e->source);
        $this->assertSame(1, AuditLog::where('action', 'controlled_list.auto_added')->count());
        $this->medicine('Other', ['is_controlled' => true, 'requires_prescription' => true, 'generic_id' => $generic->id]);
        $this->assertSame(1, ControlledGeneric::count());   // one entry per generic
    }

    public function test_only_an_admin_can_read_or_change_the_list(): void
    {
        $e = ControlledGeneric::create(['name' => 'X', 'name_key' => 'x', 'source' => 's']);
        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->staff($role);
            $this->asStaff($u)->getJson('/api/controlled-generics')->assertForbidden();
            $this->asStaff($u)->getJson('/api/controlled-generics/status')->assertForbidden();
            $this->asStaff($u)->postJson('/api/controlled-generics', ['name' => 'Tramadol'])->assertForbidden();
            $this->asStaff($u)->deleteJson("/api/controlled-generics/{$e->id}")->assertForbidden();
            $this->asStaff($u)->post('/api/controlled-generics/import', ['file' => $this->csv("name\nA\n")], ['Accept' => 'application/json'])->assertForbidden();
        }
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/controlled-generics')->assertUnauthorized();
        $this->assertSame(1, ControlledGeneric::count());
    }

    public function test_adding_and_removing_by_hand_is_audited_and_names_are_unique_ignoring_case_and_punctuation(): void
    {
        $admin = $this->staff('Admin');
        $class = DrugClass::create(['name' => 'Sedative']);
        $this->asStaff($admin)->postJson('/api/controlled-generics', ['name' => 'Diazepam', 'drug_class_id' => $class->id, 'source' => 'owner note'])
            ->assertCreated()->assertJsonPath('is_official', false)->assertJsonPath('drug_class.name', 'Sedative');
        $this->asStaff($admin)->postJson('/api/controlled-generics', ['name' => ' DIAZEPAM! '])->assertUnprocessable();
        $this->asStaff($admin)->postJson('/api/controlled-generics', ['name' => '   '])->assertUnprocessable();
        $this->asStaff($admin)->getJson('/api/controlled-generics?search=diaz')->assertOk()->assertJsonPath('total', 1);

        $id = ControlledGeneric::first()->id;
        $this->asStaff($admin)->deleteJson("/api/controlled-generics/$id")->assertOk();
        $this->assertSame(0, ControlledGeneric::count());

        $rows = AuditLog::whereIn('action', ['controlled_list.added', 'controlled_list.removed'])->orderBy('id')->get();
        $this->assertSame(['controlled_list.added', 'controlled_list.removed'], $rows->pluck('action')->all());
        $this->assertSame($admin->id, $rows[0]->user_id);
        $this->assertSame('Diazepam', $rows[1]->meta['name']);
    }

    // ---- CSV import with preview ----

    public function test_a_csv_preview_changes_nothing_and_reports_new_duplicates_and_errors(): void
    {
        ControlledGeneric::create(['name' => 'Diazepam', 'name_key' => 'diazepam', 'source' => 'by hand']);
        DrugClass::create(['name' => 'Opioid']);
        $csv = "generic,drug_class\nDiazepam,\nTramadol,Opioid\n tramadol ,\nMorphine,Unknown class\n,\n";

        $r = $this->admin()->post('/api/controlled-generics/import', ['file' => $this->csv($csv), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $r->assertJsonPath('new', 2)->assertJsonPath('already_on_list', 1)->assertJsonPath('duplicates_in_file', 1)->assertJsonPath('unknown_drug_class', 1)
            ->assertJsonPath('error_count', 0)->assertJsonPath('applied', false);
        $this->assertEqualsCanonicalizing(['Tramadol', 'Morphine'], $r->json('examples'));
        $this->assertSame(1, ControlledGeneric::count());
        $this->assertSame(0, AuditLog::where('action', 'controlled_list.imported')->count());
    }

    public function test_applying_a_csv_adds_the_names_in_one_audit_entry_and_a_header_is_optional(): void
    {
        $this->admin()->post('/api/controlled-generics/import', ['file' => $this->csv("Tramadol\nMorphine\n"), 'source_label' => 'my own list'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('applied', true)->assertJsonPath('new', 2);

        $this->assertSame(2, ControlledGeneric::count());
        $this->assertFalse(ControlledGeneric::first()->is_official);                      // not marked official
        $this->assertSame('my own list', ControlledGeneric::first()->source);
        $this->assertSame(1, AuditLog::where('action', 'controlled_list.imported')->count());
        $this->admin()->getJson('/api/controlled-generics/status')->assertJsonPath('official_loaded', false);
    }

    public function test_an_official_import_needs_a_source_label_turns_the_warning_off_and_upgrades_existing_names(): void
    {
        ControlledGeneric::create(['name' => 'Diazepam', 'name_key' => 'diazepam', 'source' => 'by hand']);
        $csv = "name\nDiazepam\nTramadol\n";

        $this->admin()->post('/api/controlled-generics/import', ['file' => $this->csv($csv), 'official' => 1], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('source_label');
        $this->assertSame(1, ControlledGeneric::count());

        $this->admin()->post('/api/controlled-generics/import', ['file' => $this->csv($csv), 'official' => 1, 'preview' => 1, 'source_label' => 'DGDA list 2024'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('will_be_marked_official', 1);
        $this->admin()->getJson('/api/controlled-generics/status')->assertJsonPath('official_loaded', false);   // a preview is not an import

        $this->admin()->post('/api/controlled-generics/import', ['file' => $this->csv($csv), 'official' => 1, 'source_label' => 'DGDA list 2024'], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, ControlledGeneric::where('is_official', true)->count());
        $this->assertSame('DGDA list 2024', ControlledGeneric::where('name_key', 'diazepam')->value('source'));
        $s = $this->admin()->getJson('/api/controlled-generics/status')->assertOk();
        $s->assertJsonPath('official_loaded', true)->assertJsonPath('warning', null);

        // removing every official entry brings the warning back
        foreach (ControlledGeneric::all() as $e) {
            $this->admin()->deleteJson("/api/controlled-generics/{$e->id}")->assertOk();
        }
        $this->admin()->getJson('/api/controlled-generics/status')->assertJsonPath('official_loaded', false);
    }

    public function test_the_dashboard_warning_is_for_the_admin_and_goes_when_an_official_list_is_loaded(): void
    {
        $d = $this->admin()->getJson('/api/dashboard')->assertOk();
        $d->assertJsonPath('controlled_list.official_loaded', false)->assertJsonPath('controlled_list.warning', 'Controlled list not loaded from an official source');
        $this->assertNull($this->asStaff($this->staff('Manager'))->getJson('/api/dashboard')->json('controlled_list'));
        $this->assertNull($this->asStaff($this->staff('Pharmacist'))->getJson('/api/dashboard')->json('controlled_list'));

        $this->admin()->post('/api/controlled-generics/import', ['file' => $this->csv("name\nTramadol\n"), 'official' => 1, 'source_label' => 'DGDA 2024'], ['Accept' => 'application/json'])->assertOk();
        $this->admin()->getJson('/api/dashboard')->assertJsonPath('controlled_list.warning', null);
    }

    // ---- every controlled check uses the list together with the flag ----

    private function listed(string $name): void
    {
        $this->admin()->postJson('/api/controlled-generics', ['name' => $name])->assertCreated();
    }

    public function test_a_medicine_whose_generic_is_on_the_list_is_hidden_blocked_and_never_orderable_even_with_the_flag_off(): void
    {
        $generic = Generic::create(['name' => 'Tramadol']);
        $brand = $this->medicine('Tramal', ['generic_id' => $generic->id, 'is_controlled' => false]);       // flag off
        $plain = $this->medicine('Napa', ['generic_name' => 'Paracetamol']);
        $this->batch($brand, 100);
        $this->batch($plain, 100);
        [$token] = $this->registerCustomer();

        $names = fn () => collect($this->getJson('/api/store/products')->json('data'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Tramal', 'Napa'], $names());   // before: listed (the list is empty)

        $this->listed('tramadol');
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->assertSame(['Napa'], $names());                              // after: hidden
        $p = $this->getJson("/api/store/products/{$brand->id}")->assertOk()->json();
        $this->assertTrue($p['store_only']);
        $this->assertFalse($p['can_order_online']);
        $this->assertNull($p['price_per_unit']);

        $this->as($token)->postJson('/api/store/orders', $this->checkout($brand))->assertUnprocessable()->assertJsonValidationErrors('items.0.medicine_id');
        $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $brand->id])->assertUnprocessable();
    }

    public function test_a_medicine_with_only_a_typed_generic_name_is_caught_too(): void
    {
        $m = $this->medicine('Typed', ['generic_name' => 'Morphine']);
        $this->batch($m, 10);
        $this->listed('Morphine');
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->assertSame([], $this->getJson('/api/store/products?search=Typed')->json('data'));
        $this->assertTrue(app(ControlledList::class)->isControlledMedicine($m->fresh()));
    }

    public function test_typed_request_names_are_matched_ignoring_case_punctuation_and_small_spelling_slips_against_generic_and_brand_names(): void
    {
        $generic = Generic::create(['name' => 'Diazepam']);
        $this->medicine('Seduxen', ['is_controlled' => true, 'requires_prescription' => true, 'generic_id' => $generic->id]);
        $this->listed('Tramadol Hydrochloride');
        [$token] = $this->registerCustomer();
        $this->medicine('Napa');                                                                         // unrelated names stay requestable

        foreach (['DIAZEPAM', ' diazepam!! ', 'Diazepan', 'diazepam 5mg tablet', 'seduxen', 'Seduxin', 'tramadol hydrochloride', 'Tramadol-Hydrochloride', 'tramadol hydrochlorid'] as $typed) {
            Cache::flush();   // the hourly request limit has its own test
            $this->as($token)->postJson('/api/store/requests', ['name' => $typed])->assertUnprocessable();
        }
        $this->assertSame(0, MedicineRequest::count());

        // a brand of a listed generic is controlled as well (flag off on the brand)
        $this->medicine('Tramal', ['generic_name' => 'Tramadol Hydrochloride']);
        Cache::flush();
        $this->as($token)->postJson('/api/store/requests', ['name' => 'tramal'])->assertUnprocessable();

        foreach (['Rare Syrup X', 'Paracetamol', 'Dia Care Vitamin'] as $ok) {
            Cache::flush();
            $this->as($token)->postJson('/api/store/requests', ['name' => $ok])->assertCreated();
        }
    }

    public function test_bulk_sell_online_skips_a_medicine_with_a_listed_generic_and_never_switches_it_on(): void
    {
        $cat = $this->category('Pain');
        $brand = $this->medicine('Tramal', ['generic_name' => 'Tramadol', 'category_id' => $cat->id, 'is_online' => false]);
        $plain = $this->medicine('Napa', ['category_id' => $cat->id, 'is_online' => false]);
        $this->listed('Tramadol');

        $this->admin()->postJson('/api/medicines/bulk-online', ['action' => 'on', 'category_id' => $cat->id, 'preview' => true])->assertOk()
            ->assertJsonPath('will_change', 1)->assertJsonPath('skipped.controlled', 1);
        $this->admin()->postJson('/api/medicines/bulk-online', ['action' => 'on', 'category_id' => $cat->id, 'expected_count' => 1])->assertOk()->assertJsonPath('changed', 1);

        $this->assertFalse($brand->fresh()->is_online);
        $this->assertTrue($plain->fresh()->is_online);
    }

    public function test_the_list_can_be_matched_by_the_flag_alone_when_it_is_empty(): void
    {
        $c = $this->medicine('Flagged', ['is_controlled' => true, 'requires_prescription' => true]);   // no generic: nothing to list
        $this->assertTrue(app(ControlledList::class)->isControlledMedicine($c));
        $this->assertFalse(app(ControlledList::class)->isControlledMedicine($this->medicine('Plain')));
        $this->assertNull(app(ControlledList::class)->matchText('anything'));
    }
}
