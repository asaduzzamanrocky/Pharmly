<?php

namespace Tests\Feature;

use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GenericsApiTest extends TestCase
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

    // ---- authentication and roles ----

    public function test_endpoints_require_login(): void
    {
        $this->getJson('/api/generics')->assertUnauthorized();
        $this->getJson('/api/drug-classes')->assertUnauthorized();
        $this->postJson('/api/generics', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_delivery_role_cannot_see_them(): void
    {
        $this->actingAsRole('Delivery');

        $this->getJson('/api/generics')->assertForbidden();
        $this->getJson('/api/drug-classes')->assertForbidden();
    }

    public function test_cashier_can_view_but_not_change(): void
    {
        $this->actingAsRole('Cashier');
        $class = DrugClass::create(['name' => 'Antibiotic']);
        $generic = Generic::create(['name' => 'Amoxicillin']);

        $this->getJson('/api/generics')->assertOk();
        $this->getJson("/api/generics/{$generic->id}")->assertOk();
        $this->getJson('/api/drug-classes')->assertOk();

        $this->postJson('/api/generics', ['name' => 'New'])->assertForbidden();
        $this->putJson("/api/generics/{$generic->id}", ['drug_class_id' => $class->id])->assertForbidden();
        $this->deleteJson("/api/generics/{$generic->id}")->assertForbidden();
        $this->postJson('/api/drug-classes', ['name' => 'New'])->assertForbidden();
    }

    public function test_pharmacist_can_create_and_update_but_not_delete(): void
    {
        $this->actingAsRole('Pharmacist');
        $class = DrugClass::create(['name' => 'Antibiotic']);

        $id = $this->postJson('/api/generics', ['name' => 'Amoxicillin'])->assertCreated()->json('id');
        $this->putJson("/api/generics/{$id}", ['drug_class_id' => $class->id])->assertOk();
        $this->postJson('/api/drug-classes', ['name' => 'Analgesic'])->assertCreated();

        $this->deleteJson("/api/generics/{$id}")->assertForbidden();
        $this->deleteJson("/api/drug-classes/{$class->id}")->assertForbidden();
    }

    public function test_manager_can_delete_unused_records(): void
    {
        $this->actingAsRole('Manager');
        $generic = Generic::create(['name' => 'Unused']);
        $class = DrugClass::create(['name' => 'Unused class']);

        $this->deleteJson("/api/generics/{$generic->id}")->assertOk();
        $this->deleteJson("/api/drug-classes/{$class->id}")->assertOk();

        $this->assertDatabaseMissing('generics', ['id' => $generic->id]);
        $this->assertDatabaseMissing('drug_classes', ['id' => $class->id]);
    }

    // ---- assigning a drug class ----

    public function test_a_drug_class_can_be_assigned_changed_and_cleared(): void
    {
        $this->actingAsRole('Admin');
        $analgesic = DrugClass::create(['name' => 'Analgesic']);
        $ppi = DrugClass::create(['name' => 'PPI']);

        $id = $this->postJson('/api/generics', ['name' => 'Paracetamol', 'drug_class_id' => $analgesic->id])
            ->assertCreated()
            ->assertJsonPath('drug_class.name', 'Analgesic')
            ->json('id');

        $this->putJson("/api/generics/{$id}", ['drug_class_id' => $ppi->id])
            ->assertOk()->assertJsonPath('drug_class.name', 'PPI');

        $this->putJson("/api/generics/{$id}", ['drug_class_id' => null])
            ->assertOk()->assertJsonPath('drug_class_id', null);
    }

    public function test_assigning_a_class_turns_on_level_3_alternatives(): void
    {
        $this->actingAsRole('Admin');
        $unit = Unit::create(['name' => 'Tablet', 'abbreviation' => 'tab']);
        $make = fn (string $name, Generic $g) => Medicine::create([
            'name' => $name, 'generic_id' => $g->id, 'generic_name' => $g->name, 'dosage_form' => 'Tablet',
            'strength' => '10 mg', 'unit_id' => $unit->id, 'selling_price' => '1', 'mrp' => '1', 'tax_rate' => 0,
        ]);
        $para = Generic::create(['name' => 'Paracetamol']);
        $ibu = Generic::create(['name' => 'Ibuprofen']);
        $out = $make('Out of stock one', $para);
        $other = $make('Other one', $ibu);
        app(StockService::class)->receive($other, [
            'batch_no' => 'B1', 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 10,
        ]);

        $level3 = fn () => $this->getJson("/api/pos/medicines/{$out->id}/alternatives")->json('levels.2.items');
        $this->assertSame([], $level3());

        $class = DrugClass::create(['name' => 'Analgesic']);
        $this->putJson("/api/generics/{$para->id}", ['drug_class_id' => $class->id])->assertOk();
        $this->putJson("/api/generics/{$ibu->id}", ['drug_class_id' => $class->id])->assertOk();

        $this->assertSame(['Other one'], array_column($level3(), 'name'));
    }

    // ---- validation ----

    public function test_generic_validation(): void
    {
        $this->actingAsRole('Admin');
        Generic::create(['name' => 'Paracetamol']);

        $this->postJson('/api/generics', [])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/generics', ['name' => 'Paracetamol'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/generics', ['name' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/generics', ['name' => 'Ok', 'drug_class_id' => 999])
            ->assertUnprocessable()->assertJsonValidationErrors('drug_class_id');
    }

    public function test_drug_class_validation(): void
    {
        $this->actingAsRole('Admin');
        DrugClass::create(['name' => 'Antibiotic']);

        $this->postJson('/api/drug-classes', [])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/drug-classes', ['name' => 'Antibiotic'])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_saving_with_its_own_name_is_not_a_duplicate(): void
    {
        $this->actingAsRole('Admin');
        $generic = Generic::create(['name' => 'Paracetamol']);
        $class = DrugClass::create(['name' => 'Analgesic']);
        Generic::create(['name' => 'Ibuprofen']);

        $this->putJson("/api/generics/{$generic->id}", ['name' => 'Paracetamol', 'drug_class_id' => $class->id])->assertOk();
        $this->putJson("/api/generics/{$generic->id}", ['name' => 'Ibuprofen'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson("/api/drug-classes/{$class->id}", ['name' => 'Analgesic'])->assertOk();
    }

    // ---- listing ----

    public function test_list_search_filter_and_counts(): void
    {
        $this->actingAsRole('Admin');
        $class = DrugClass::create(['name' => 'Analgesic']);
        $para = Generic::create(['name' => 'Paracetamol', 'drug_class_id' => $class->id]);
        Generic::create(['name' => 'Ibuprofen', 'drug_class_id' => $class->id]);
        Generic::create(['name' => 'Omeprazole']);
        $unit = Unit::create(['name' => 'Tablet', 'abbreviation' => 'tab']);
        Medicine::create([
            'name' => 'Napa', 'generic_id' => $para->id, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
            'unit_id' => $unit->id, 'selling_price' => '1', 'mrp' => '1', 'tax_rate' => 0,
        ]);

        $this->getJson('/api/generics?search=para')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Paracetamol')
            ->assertJsonPath('data.0.drug_class.name', 'Analgesic')
            ->assertJsonPath('data.0.medicines_count', 1);

        $this->getJson("/api/generics?drug_class_id={$class->id}")->assertJsonPath('total', 2);
        $this->getJson('/api/generics?unassigned=1')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Omeprazole');
        $this->assertCount(3, $this->getJson('/api/generics?all=1')->json());

        $this->getJson('/api/drug-classes')->assertOk()->assertJsonPath('data.0.generics_count', 2);
    }

    // ---- delete guard ----

    public function test_a_generic_used_by_medicines_cannot_be_deleted(): void
    {
        $this->actingAsRole('Admin');
        $generic = Generic::create(['name' => 'Paracetamol']);
        $unit = Unit::create(['name' => 'Tablet', 'abbreviation' => 'tab']);
        $medicine = Medicine::create([
            'name' => 'Napa', 'generic_id' => $generic->id, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
            'unit_id' => $unit->id, 'selling_price' => '1', 'mrp' => '1', 'tax_rate' => 0,
        ]);

        $this->deleteJson("/api/generics/{$generic->id}")->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, '1 medicine'));

        $this->assertDatabaseHas('generics', ['id' => $generic->id]);
        $this->assertSame($generic->id, $medicine->fresh()->generic_id);
    }

    public function test_a_drug_class_used_by_generics_cannot_be_deleted(): void
    {
        $this->actingAsRole('Admin');
        $class = DrugClass::create(['name' => 'Analgesic']);
        $generic = Generic::create(['name' => 'Paracetamol', 'drug_class_id' => $class->id]);

        $this->deleteJson("/api/drug-classes/{$class->id}")->assertUnprocessable();

        $this->assertDatabaseHas('drug_classes', ['id' => $class->id]);
        $this->assertSame($class->id, $generic->fresh()->drug_class_id);
    }
}
