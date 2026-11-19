<?php

namespace Tests\Feature;

use App\Models\ControlledDrugRegister;
use App\Models\ControlledGeneric;
use App\Models\Doctor;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\ControlledList;
use App\Services\StockService;
use App\Services\Store\RefillReminderService;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

/** A brand of a listed generic is controlled at the counter, online and in refills even when its own flag is off. */
class ControlledAtCounterTest extends TestCase
{
    use MakesStoreData;
    use OpensShifts;
    use RefreshDatabase;

    private Medicine $brand;

    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PosDemoSeeder::class);

        $generic = Generic::create(['name' => 'Tramadol']);
        // The brand's own controlled flag is OFF; only its generic is on the list.
        $this->brand = Medicine::create([
            'name' => 'Tramal', 'generic_id' => $generic->id, 'dosage_form' => 'Capsule', 'strength' => '50 mg',
            'unit_id' => Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab'])->id, 'units_per_strip' => 10, 'strips_per_box' => 3,
            'selling_price' => '5.00', 'mrp' => '5.50', 'tax_rate' => 0, 'is_controlled' => false, 'is_active' => true, 'is_online' => true,
        ]);
        app(StockService::class)->receive($this->brand, ['batch_no' => 'TR-1', 'expiry_date' => now()->addDays(200)->toDateString(), 'qty' => 100]);
        $this->doctor = Doctor::create(['name' => 'Dr. Rahman', 'registration_no' => 'A-12345', 'speciality' => 'General']);
        ControlledGeneric::create(['name' => 'Tramadol', 'name_key' => 'tramadol', 'generic_id' => $generic->id, 'source' => 'test']);
    }

    private function as(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->openShiftFor($user);
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        $this->actingAs($user, 'web');

        return $user;
    }

    private function sell(array $line, array $extra = [])
    {
        return $this->postJson('/api/pos/sales', array_merge(['items' => [$line], 'payments' => [['method' => 'cash', 'amount' => 1000]]], $extra));
    }

    private function line(bool $confirmed = true): array
    {
        return ['medicine_id' => $this->brand->id, 'sale_unit' => 'strip', 'quantity' => 1, 'pharmacist_confirmed' => $confirmed];
    }

    private function details(): array
    {
        return ['controlled' => ['patient_name' => 'Karim Uddin', 'patient_phone' => '+8801712345678', 'doctor_id' => $this->doctor->id]];
    }

    public function test_the_pos_search_shows_the_brand_as_controlled_and_gives_no_substitutes(): void
    {
        $this->as('Pharmacist');
        $row = collect($this->getJson('/api/pos/search?q=Tramal')->assertOk()->json('data') ?? $this->getJson('/api/pos/search?q=Tramal')->json())->firstWhere('name', 'Tramal');
        $this->assertTrue($row['is_controlled']);

        $alt = $this->getJson("/api/pos/medicines/{$this->brand->id}/alternatives")->assertOk()->json();
        $this->assertTrue($alt['blocked']);
    }

    public function test_the_counter_sale_needs_a_pharmacist_the_confirmation_and_the_patient_and_doctor(): void
    {
        $this->as('Cashier');
        $this->sell($this->line())->assertUnprocessable()->assertJsonValidationErrors('items.0.medicine_id');   // a cashier cannot sell it

        $this->as('Pharmacist');
        $this->sell($this->line(confirmed: false))->assertUnprocessable()->assertJsonValidationErrors('items.0.pharmacist_confirmed');
        $this->sell($this->line())->assertUnprocessable()->assertJsonValidationErrors(['controlled.patient_name', 'controlled.patient_phone', 'controlled.doctor_id']);
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, ControlledDrugRegister::count());
    }

    public function test_a_confirmed_sale_writes_a_register_entry_for_the_brand(): void
    {
        $pharmacist = $this->as('Pharmacist');
        $this->sell($this->line(), $this->details())->assertCreated();

        $row = ControlledDrugRegister::firstOrFail();
        $this->assertSame($this->brand->id, $row->medicine_id);
        $this->assertSame(10, (int) $row->quantity);
        $this->assertSame('Karim Uddin', $row->patient_name);
        $this->assertSame('Dr. Rahman', $row->doctor_name);
        $this->assertSame($pharmacist->id, (int) $row->pharmacist_id);
    }

    public function test_removing_the_generic_from_the_list_returns_the_brand_to_normal_selling(): void
    {
        ControlledGeneric::query()->delete();
        $this->as('Cashier');
        $this->sell($this->line(confirmed: false))->assertCreated();
        $this->assertSame(0, ControlledDrugRegister::count());
    }

    public function test_online_it_is_hidden_blocked_and_refused_in_refills_and_chat(): void
    {
        [$token, $account] = $this->registerCustomer();

        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->assertSame([], $this->getJson('/api/store/products?search=Tramal')->json('data'));
        $this->assertTrue($this->getJson("/api/store/products/{$this->brand->id}")->json('store_only'));

        $this->as_token($token)->postJson('/api/store/orders', $this->checkout($this->brand))->assertUnprocessable();

        // refills: switching reminders on is fine, but a controlled brand cannot be added
        $this->as_token($token)->putJson('/api/store/reminders/consent', ['opt_in' => true])->assertOk();
        $this->as_token($token)->postJson('/api/store/reminders', ['medicine_id' => $this->brand->id, 'interval_days' => 30])->assertUnprocessable();

        // an existing reminder (made before the list had the generic) is never sent
        ControlledGeneric::query()->delete();
        $this->as_token($token)->postJson('/api/store/reminders', ['medicine_id' => $this->brand->id, 'interval_days' => 30])->assertCreated();
        DB::table('refill_reminders')->update(['next_due_date' => now()->subDay()->toDateString()]);
        $generic = Generic::where('name', 'Tramadol')->first();
        ControlledGeneric::create(['name' => 'Tramadol', 'name_key' => 'tramadol', 'generic_id' => $generic->id, 'source' => 'test']);
        $this->assertSame(0, app(RefillReminderService::class)->sendDue());

        $this->assertTrue(app(ControlledList::class)->isControlledMedicine($this->brand->fresh()));   // the chat agent uses the same check
    }

    private function as_token(string $token): static
    {
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }
}
