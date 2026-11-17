<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Medicine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CatalogListingTest extends TestCase
{
    use RefreshDatabase;

    protected function signIn(string $role = 'Admin'): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    protected function medicine(array $attributes = []): Medicine
    {
        $unit = Unit::query()->firstOrCreate(['name' => 'Tablet', 'abbreviation' => 'tab']);

        return Medicine::query()->create(array_merge([
            'name' => 'Napa',
            'generic_name' => 'Paracetamol',
            'dosage_form' => 'Tablet',
            'strength' => '500 mg',
            'unit_id' => $unit->id,
            'mrp' => 1.20,
            'selling_price' => 1.20,
            'tax_rate' => 0,
        ], $attributes));
    }

    public function test_medicines_can_be_searched_by_brand_generic_or_barcode(): void
    {
        $this->signIn();
        $this->medicine(['name' => 'Napa', 'generic_name' => 'Paracetamol', 'barcode' => '111']);
        $this->medicine(['name' => 'Seclo', 'generic_name' => 'Omeprazole', 'barcode' => '222']);

        $this->getJson('/api/medicines?search=napa')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Napa');

        $this->getJson('/api/medicines?search=omepra')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Seclo');

        $this->getJson('/api/medicines?search=222')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Seclo');
    }

    public function test_medicines_can_be_filtered_and_paginated(): void
    {
        $this->signIn();
        $brand = Brand::query()->create(['name' => 'Square']);
        $this->medicine(['name' => 'Ace', 'brand_id' => $brand->id]);
        $this->medicine(['name' => 'Napa']);
        $this->medicine(['name' => 'Seclo', 'requires_prescription' => true]);

        $this->getJson('/api/medicines?brand_id='.$brand->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ace');

        $this->getJson('/api/medicines?requires_prescription=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Seclo');

        $this->getJson('/api/medicines?per_page=2')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('total', 3)->assertJsonPath('last_page', 2);
    }

    public function test_all_flag_returns_plain_sorted_list_for_dropdowns(): void
    {
        $this->signIn('Cashier');
        Brand::query()->create(['name' => 'Square']);
        Brand::query()->create(['name' => 'Beximco']);

        $this->getJson('/api/brands?all=1')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Beximco')
            ->assertJsonPath('1.name', 'Square');
    }

    public function test_duplicate_barcode_is_rejected_but_same_record_can_keep_it(): void
    {
        $this->signIn();
        $existing = $this->medicine(['barcode' => '999']);

        $this->postJson('/api/medicines', [
            'name' => 'Copy', 'dosage_form' => 'Tablet', 'strength' => '500 mg',
            'unit_id' => $existing->unit_id, 'barcode' => '999',
            'mrp' => 1, 'selling_price' => 1, 'tax_rate' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('barcode');

        $this->putJson('/api/medicines/'.$existing->id, ['barcode' => '999', 'name' => 'Napa Extra'])
            ->assertOk()->assertJsonPath('name', 'Napa Extra');
    }

    public function test_guests_cannot_list_catalogue(): void
    {
        $this->getJson('/api/medicines')->assertUnauthorized();
        $this->getJson('/api/brands?all=1')->assertUnauthorized();
    }
}
