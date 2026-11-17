<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    protected function actingAsAdmin(): User
    {
        return $this->createUserWithRole('Admin', 'catalog-admin@example.com');
    }

    protected function createUserWithRole(string $roleName, string $email): User
    {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

        $user = User::factory()->create([
            'name' => $roleName,
            'email' => $email,
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    public function test_admin_can_manage_medicine_catalog(): void
    {
        $admin = $this->actingAsAdmin();
        $this->actingAs($admin);

        $brand = Brand::query()->create([
            'name' => 'Square Pharma',
            'country_of_origin' => 'Bangladesh',
        ]);

        $category = Category::query()->create([
            'name' => 'Pain Relief',
        ]);

        $unit = Unit::query()->create([
            'name' => 'Tablet',
            'abbreviation' => 'tab',
        ]);

        $response = $this->postJson('/api/brands', [
            'name' => 'New Brand',
            'country_of_origin' => 'BD',
        ]);

        $response->assertCreated();

        $this->postJson('/api/units', [
            'name' => 'Capsule',
            'abbreviation' => 'cap',
        ])->assertCreated();

        $this->postJson('/api/categories', [
            'name' => 'Fever',
            'parent_id' => $category->id,
        ])->assertCreated();

        $medicineResponse = $this->postJson('/api/medicines', [
            'name' => 'Paracetamol 500 mg',
            'generic_name' => 'Acetaminophen',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'dosage_form' => 'Tablet',
            'strength' => '500 mg',
            'unit_id' => $unit->id,
            'barcode' => 'PARA500',
            'requires_prescription' => false,
            'is_controlled' => false,
            'mrp' => 3.5,
            'selling_price' => 2.8,
            'tax_rate' => 5,
            'reorder_level' => 20,
            'is_online' => true,
            'is_active' => true,
        ]);

        $medicineResponse->assertCreated();

        $this->getJson('/api/medicines')->assertOk()->assertJsonPath('data.0.name', 'Paracetamol 500 mg');
        $this->getJson('/api/brands')->assertOk();
        $this->getJson('/api/categories')->assertOk();
        $this->getJson('/api/units')->assertOk();
    }

    public function test_cashier_cannot_create_or_delete_catalog_items(): void
    {
        $cashier = $this->createUserWithRole('Cashier', 'cashier@example.com');
        $this->actingAs($cashier);

        $brand = Brand::query()->create([
            'name' => 'Existing Brand',
            'country_of_origin' => 'Bangladesh',
        ]);

        $this->postJson('/api/brands', [
            'name' => 'Unauthorized Brand',
        ])->assertForbidden();

        $this->deleteJson('/api/brands/'.$brand->id)->assertForbidden();

        $this->assertDatabaseHas('brands', ['id' => $brand->id]);
    }

    public function test_pharmacist_cannot_manage_users(): void
    {
        $pharmacist = $this->createUserWithRole('Pharmacist', 'pharmacist@example.com');
        $managedUser = User::factory()->create();

        $this->assertFalse(Gate::forUser($pharmacist)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($pharmacist)->allows('view', $managedUser));
        $this->assertFalse(Gate::forUser($pharmacist)->allows('create', User::class));
        $this->assertFalse(Gate::forUser($pharmacist)->allows('update', $managedUser));
        $this->assertFalse(Gate::forUser($pharmacist)->allows('delete', $managedUser));
    }

    public function test_medicine_validation_errors_are_returned(): void
    {
        $admin = $this->actingAsAdmin();
        $this->actingAs($admin);

        $this->postJson('/api/medicines', [
            'name' => '',
            'dosage_form' => 'Tablet',
            'strength' => '500 mg',
            'unit_id' => 999999,
            'mrp' => -1,
            'selling_price' => 2,
            'tax_rate' => 0,
            'reorder_level' => -1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'unit_id', 'mrp', 'reorder_level']);
    }

    public function test_medicine_prescription_controlled_and_reorder_fields_are_stored(): void
    {
        $admin = $this->actingAsAdmin();
        $this->actingAs($admin);

        $unit = Unit::query()->create([
            'name' => 'Tablet',
            'abbreviation' => 'tab',
        ]);

        $this->postJson('/api/medicines', [
            'name' => 'Controlled Prescription Medicine',
            'dosage_form' => 'Tablet',
            'strength' => '10 mg',
            'unit_id' => $unit->id,
            'requires_prescription' => true,
            'is_controlled' => true,
            'mrp' => '50.00',
            'selling_price' => '45.00',
            'tax_rate' => '0.00',
            'reorder_level' => 12,
            'is_online' => false,
        ])->assertCreated()
            ->assertJsonPath('requires_prescription', true)
            ->assertJsonPath('is_controlled', true)
            ->assertJsonPath('reorder_level', 12);

        $this->assertDatabaseHas('medicines', [
            'name' => 'Controlled Prescription Medicine',
            'requires_prescription' => true,
            'is_controlled' => true,
            'reorder_level' => 12,
        ]);
    }
}
