<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\User;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

class CustomersDoctorsApiTest extends TestCase
{
    use OpensShifts;
    use RefreshDatabase;

    private function actingAsRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);
        if ($role !== 'Delivery') {
            $this->openShiftFor($user);
        }
        $this->actingAs($user);

        return $user;
    }

    // ---- access ----

    public function test_endpoints_need_login(): void
    {
        $this->getJson('/api/customers')->assertUnauthorized();
        $this->getJson('/api/doctors')->assertUnauthorized();
    }

    public function test_delivery_role_cannot_use_them(): void
    {
        $this->actingAsRole('Delivery');

        $this->getJson('/api/customers')->assertForbidden();
        $this->getJson('/api/doctors')->assertForbidden();
    }

    public function test_cashier_can_find_and_add_customers_but_not_delete_or_manage_doctors(): void
    {
        $this->actingAsRole('Cashier');
        $customer = Customer::create(['name' => 'Existing', 'phone' => '01711111111']);

        $this->getJson('/api/customers')->assertOk();
        $this->postJson('/api/customers', ['name' => 'Walk in', 'phone' => '01722222222'])->assertCreated();
        $this->putJson("/api/customers/{$customer->id}", ['address' => 'Mirpur'])->assertOk();
        $this->deleteJson("/api/customers/{$customer->id}")->assertForbidden();

        $this->getJson('/api/doctors')->assertOk();
        $this->postJson('/api/doctors', ['name' => 'Dr X', 'registration_no' => 'A-1'])->assertForbidden();
    }

    public function test_pharmacist_manages_doctors_and_manager_deletes(): void
    {
        $this->actingAsRole('Pharmacist');
        $id = $this->postJson('/api/doctors', [
            'name' => 'Dr. Rahman', 'registration_no' => 'A-12345', 'phone' => '01733333333', 'speciality' => 'Medicine',
        ])->assertCreated()->json('id');
        $this->putJson("/api/doctors/{$id}", ['speciality' => 'Cardiology'])->assertOk()->assertJsonPath('speciality', 'Cardiology');
        $this->deleteJson("/api/doctors/{$id}")->assertForbidden();

        $this->actingAsRole('Manager');
        $this->deleteJson("/api/doctors/{$id}")->assertOk();
        $this->assertDatabaseMissing('doctors', ['id' => $id]);
    }

    // ---- customer validation ----

    public function test_customer_name_and_phone_are_required(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/customers', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone']);
        $this->postJson('/api/customers', ['name' => 'A', 'phone' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/customers', ['name' => 'A', 'phone' => '123'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_customer_phone_is_unique_even_when_written_differently(): void
    {
        $this->actingAsRole('Admin');
        $this->postJson('/api/customers', ['name' => 'First', 'phone' => '01712345678', 'address' => 'Dhanmondi'])
            ->assertCreated()->assertJsonPath('phone', '01712345678');

        foreach (['01712345678', '017-1234 5678', '+8801712345678', '8801712345678', '(+880) 1712-345678'] as $same) {
            $this->postJson('/api/customers', ['name' => 'Second', 'phone' => $same])
                ->assertUnprocessable()->assertJsonValidationErrors('phone');
        }

        $this->assertSame(1, Customer::count());
    }

    public function test_phone_is_stored_in_one_form(): void
    {
        $this->actingAsRole('Admin');

        $this->postJson('/api/customers', ['name' => 'Intl', 'phone' => '+880 1812-345678'])
            ->assertCreated()->assertJsonPath('phone', '01812345678');
        $this->postJson('/api/customers', ['name' => 'Foreign', 'phone' => '+44 20 7946 0958'])
            ->assertCreated()->assertJsonPath('phone', '+442079460958');
    }

    public function test_updating_a_customer_keeps_their_own_phone_but_not_another_ones(): void
    {
        $this->actingAsRole('Admin');
        $a = Customer::create(['name' => 'A', 'phone' => '01711111111']);
        Customer::create(['name' => 'B', 'phone' => '01722222222']);

        $this->putJson("/api/customers/{$a->id}", ['name' => 'A2', 'phone' => '+8801711111111'])->assertOk()->assertJsonPath('name', 'A2');
        $this->putJson("/api/customers/{$a->id}", ['phone' => '01722222222'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    // ---- search ----

    public function test_customers_can_be_searched_by_phone_fragment_or_name(): void
    {
        $this->actingAsRole('Cashier');
        Customer::create(['name' => 'Karim Uddin', 'phone' => '01712345678']);
        Customer::create(['name' => 'Salma Begum', 'phone' => '01898765432']);

        $names = fn (string $q) => array_column($this->getJson('/api/customers?search='.urlencode($q))->json('data'), 'name');

        $this->assertSame(['Karim Uddin'], $names('345678'));
        $this->assertSame(['Karim Uddin'], $names('017 1234'));
        $this->assertSame(['Salma Begum'], $names('salma'));
        $this->assertSame([], $names('01999'));
    }

    // ---- doctors ----

    public function test_doctor_validation_and_unique_registration_number(): void
    {
        $this->actingAsRole('Admin');
        Doctor::create(['name' => 'Dr A', 'registration_no' => 'BMDC-1']);

        $this->postJson('/api/doctors', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'registration_no']);
        $this->postJson('/api/doctors', ['name' => 'Dr B', 'registration_no' => ' BMDC-1 '])
            ->assertUnprocessable()->assertJsonValidationErrors('registration_no');
        $this->postJson('/api/doctors', ['name' => 'Dr B', 'registration_no' => 'BMDC-2', 'phone' => 'xx'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_doctors_can_be_searched(): void
    {
        $this->actingAsRole('Pharmacist');
        Doctor::create(['name' => 'Dr. Rahman', 'registration_no' => 'A-100', 'speciality' => 'Cardiology']);
        Doctor::create(['name' => 'Dr. Akter', 'registration_no' => 'B-200', 'speciality' => 'Paediatrics']);

        $this->assertSame(['Dr. Rahman'], array_column($this->getJson('/api/doctors?search=cardio')->json('data'), 'name'));
        $this->assertSame(['Dr. Akter'], array_column($this->getJson('/api/doctors?search=B-200')->json('data'), 'name'));
    }

    // ---- customers on a sale ----

    public function test_a_sale_stores_its_customer(): void
    {
        $this->seed(PosDemoSeeder::class);
        $this->actingAsRole('Cashier');
        $customer = Customer::create(['name' => 'Karim', 'phone' => '01712345678']);
        $napa = Medicine::where('name', 'Napa')->firstOrFail();

        $response = $this->postJson('/api/pos/sales', [
            'items' => [['medicine_id' => $napa->id, 'sale_unit' => 'strip', 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20]],
            'customer_id' => $customer->id,
        ])->assertCreated()->assertJsonPath('customer.name', 'Karim')->assertJsonPath('customer.phone', '01712345678');

        $this->assertDatabaseHas('sales', ['id' => $response->json('id'), 'customer_id' => $customer->id]);
    }

    public function test_the_customer_is_optional_but_must_exist(): void
    {
        $this->seed(PosDemoSeeder::class);
        $this->actingAsRole('Cashier');
        $napa = Medicine::where('name', 'Napa')->firstOrFail();
        $sale = fn (array $extra = []) => $this->postJson('/api/pos/sales', array_merge([
            'items' => [['medicine_id' => $napa->id, 'sale_unit' => 'unit', 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 5]],
        ], $extra));

        $sale()->assertCreated()->assertJsonPath('customer', null);
        $sale(['customer_id' => 9999])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    }

    public function test_a_customer_with_sales_cannot_be_deleted(): void
    {
        $this->seed(PosDemoSeeder::class);
        $this->actingAsRole('Manager');
        $customer = Customer::create(['name' => 'Karim', 'phone' => '01712345678']);
        $napa = Medicine::where('name', 'Napa')->firstOrFail();
        $this->postJson('/api/pos/sales', [
            'items' => [['medicine_id' => $napa->id, 'sale_unit' => 'unit', 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 5]],
            'customer_id' => $customer->id,
        ])->assertCreated();

        $this->deleteJson("/api/customers/{$customer->id}")->assertUnprocessable();
        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
        $this->getJson("/api/customers/{$customer->id}")->assertJsonPath('sales_count', 1);

        $unused = Customer::create(['name' => 'New', 'phone' => '01799999999']);
        $this->deleteJson("/api/customers/{$unused->id}")->assertOk();
    }
}
