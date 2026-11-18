<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\ControlledDrugRegister;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

class ControlledRegisterTest extends TestCase
{
    use OpensShifts;
    use RefreshDatabase;

    private Medicine $diazepam;

    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PosDemoSeeder::class);

        // A controlled medicine, 10 per strip, with two batches so one sale can span both.
        $this->diazepam = Medicine::create([
            'name' => 'Diazepam', 'dosage_form' => 'Tablet', 'strength' => '5 mg',
            'unit_id' => Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab'])->id,
            'units_per_strip' => 10, 'strips_per_box' => 3, 'selling_price' => '3.00', 'mrp' => '3.50',
            'tax_rate' => 0, 'is_controlled' => true, 'is_active' => true,
        ]);
        $stock = app(StockService::class);
        $stock->receive($this->diazepam, ['batch_no' => 'DZ-1', 'expiry_date' => now()->addDays(30)->toDateString(), 'qty' => 15]);
        $stock->receive($this->diazepam, ['batch_no' => 'DZ-2', 'expiry_date' => now()->addDays(300)->toDateString(), 'qty' => 100]);

        $this->doctor = Doctor::create(['name' => 'Dr. Rahman', 'registration_no' => 'A-12345', 'speciality' => 'Psychiatry']);
    }

    private function actingAsRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create(['name' => $role.' User']);
        $user->assignRole($role);
        if ($role !== 'Delivery') {
            $this->openShiftFor($user);
        }
        $this->actingAs($user);

        return $user;
    }

    private function details(array $override = []): array
    {
        return array_merge(['patient_name' => 'Karim Uddin', 'patient_phone' => '+8801712345678', 'doctor_id' => $this->doctor->id], $override);
    }

    private function sell(array $items, array $extra = [])
    {
        return $this->postJson('/api/pos/sales', array_merge([
            'items' => $items,
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ], $extra));
    }

    private function controlledLine(int $qty = 1, string $unit = 'strip', bool $confirmed = true): array
    {
        return ['medicine_id' => $this->diazepam->id, 'sale_unit' => $unit, 'quantity' => $qty, 'pharmacist_confirmed' => $confirmed];
    }

    private function napaLine(): array
    {
        return ['medicine_id' => Medicine::where('name', 'Napa')->value('id'), 'sale_unit' => 'unit', 'quantity' => 1];
    }

    private function stockOfDiazepam(): int
    {
        return (int) Batch::where('medicine_id', $this->diazepam->id)->sum('qty_available');
    }

    // ---- what a controlled sale needs ----

    public function test_a_controlled_sale_needs_patient_and_doctor(): void
    {
        $this->actingAsRole('Pharmacist');

        $this->sell([$this->controlledLine()])->assertUnprocessable()
            ->assertJsonValidationErrors(['controlled.patient_name', 'controlled.patient_phone', 'controlled.doctor_id']);

        foreach (['patient_name', 'patient_phone', 'doctor_id'] as $missing) {
            $details = $this->details();
            unset($details[$missing]);
            $this->sell([$this->controlledLine()], ['controlled' => $details])
                ->assertUnprocessable()->assertJsonValidationErrors("controlled.$missing");
        }

        $this->sell([$this->controlledLine()], ['controlled' => $this->details(['patient_name' => '   '])])
            ->assertUnprocessable()->assertJsonValidationErrors('controlled.patient_name');
        $this->sell([$this->controlledLine()], ['controlled' => $this->details(['doctor_id' => 9999])])
            ->assertUnprocessable()->assertJsonValidationErrors('controlled.doctor_id');
        $this->sell([$this->controlledLine()], ['controlled' => $this->details(['patient_phone' => 'abc'])])
            ->assertUnprocessable()->assertJsonValidationErrors('controlled.patient_phone');

        // Nothing was sold or recorded by any of the refused attempts.
        $this->assertSame(115, $this->stockOfDiazepam());
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('controlled_drug_register', 0);
    }

    public function test_the_pharmacist_confirmation_is_still_required(): void
    {
        $this->actingAsRole('Pharmacist');

        $this->sell([$this->controlledLine(confirmed: false)], ['controlled' => $this->details()])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.pharmacist_confirmed');

        $this->assertDatabaseCount('controlled_drug_register', 0);
    }

    public function test_a_cashier_cannot_sell_a_controlled_medicine(): void
    {
        $this->actingAsRole('Cashier');

        $this->sell([$this->controlledLine()], ['controlled' => $this->details()])->assertUnprocessable();

        $this->assertSame(115, $this->stockOfDiazepam());
        $this->assertDatabaseCount('controlled_drug_register', 0);
    }

    // ---- what gets written ----

    public function test_a_controlled_sale_writes_the_register_row_with_copies_of_the_details(): void
    {
        $pharmacist = $this->actingAsRole('Pharmacist');

        $response = $this->sell([$this->controlledLine(1, 'strip')], ['controlled' => $this->details()])->assertCreated();

        $row = ControlledDrugRegister::firstOrFail();
        $this->assertSame($response->json('id'), $row->sale_id);
        $this->assertSame($this->diazepam->id, $row->medicine_id);
        $this->assertSame(10, $row->quantity);
        $this->assertSame('Karim Uddin', $row->patient_name);
        $this->assertSame('01712345678', $row->patient_phone);       // stored in the normal form
        $this->assertSame($this->doctor->id, $row->doctor_id);
        $this->assertSame('Dr. Rahman', $row->doctor_name);
        $this->assertSame('A-12345', $row->doctor_registration_no);
        $this->assertSame($pharmacist->id, $row->pharmacist_id);
        $this->assertNotNull($row->dispensed_at);
        $this->assertSame('DZ-1', $row->batch->batch_no);              // earliest expiry first
    }

    public function test_one_register_row_is_written_for_each_batch_used(): void
    {
        $this->actingAsRole('Pharmacist');

        // 2 strips = 20 tablets: 15 from DZ-1, then 5 from DZ-2.
        $this->sell([$this->controlledLine(2, 'strip')], ['controlled' => $this->details()])->assertCreated();

        $rows = ControlledDrugRegister::with('batch')->orderBy('id')->get();
        $this->assertSame(['DZ-1', 'DZ-2'], $rows->map(fn ($r) => $r->batch->batch_no)->all());
        $this->assertSame([15, 5], $rows->pluck('quantity')->all());
        $this->assertCount(2, $rows->pluck('sale_item_id')->unique());
    }

    public function test_only_the_controlled_lines_of_a_mixed_cart_are_registered(): void
    {
        $this->actingAsRole('Pharmacist');

        $this->sell([$this->napaLine(), $this->controlledLine(1, 'unit')], ['controlled' => $this->details()])->assertCreated();

        $this->assertSame(1, ControlledDrugRegister::count());
        $this->assertSame($this->diazepam->id, ControlledDrugRegister::first()->medicine_id);
    }

    public function test_a_normal_sale_does_not_need_or_write_register_data(): void
    {
        $this->actingAsRole('Cashier');

        // Patient details sent with a cart that has nothing controlled are simply not used.
        $this->sell([$this->napaLine()], ['controlled' => $this->details()])->assertCreated();

        $this->assertDatabaseCount('controlled_drug_register', 0);
    }

    public function test_a_failed_sale_leaves_no_register_row(): void
    {
        $this->actingAsRole('Pharmacist');

        // The controlled line passes, then the payment is short: the whole sale is rolled back.
        $this->sell([$this->controlledLine(1, 'strip')], [
            'controlled' => $this->details(),
            'payments' => [['method' => 'cash', 'amount' => 1]],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('controlled_drug_register', 0);
        $this->assertSame(115, $this->stockOfDiazepam());
    }

    public function test_the_entry_keeps_the_doctor_as_he_was_when_the_doctor_is_edited_later(): void
    {
        $this->actingAsRole('Pharmacist');
        $this->sell([$this->controlledLine()], ['controlled' => $this->details()])->assertCreated();

        $this->putJson("/api/doctors/{$this->doctor->id}", ['name' => 'Dr. Someone Else', 'registration_no' => 'Z-99999'])->assertOk();

        $row = ControlledDrugRegister::firstOrFail();
        $this->assertSame('Dr. Rahman', $row->doctor_name);
        $this->assertSame('A-12345', $row->doctor_registration_no);
    }

    public function test_a_doctor_in_the_register_cannot_be_deleted(): void
    {
        $this->actingAsRole('Pharmacist');
        $this->sell([$this->controlledLine()], ['controlled' => $this->details()])->assertCreated();

        $this->actingAsRole('Manager');
        $this->deleteJson("/api/doctors/{$this->doctor->id}")->assertUnprocessable();
        $this->assertDatabaseHas('doctors', ['id' => $this->doctor->id]);
    }

    // ---- append-only ----

    private function oneEntry(): ControlledDrugRegister
    {
        $this->actingAsRole('Pharmacist');
        $this->sell([$this->controlledLine()], ['controlled' => $this->details()])->assertCreated();

        return ControlledDrugRegister::firstOrFail();
    }

    public function test_the_model_refuses_updates_and_deletes(): void
    {
        $entry = $this->oneEntry();

        foreach ([
            fn () => $entry->update(['patient_name' => 'Someone else']),
            fn () => tap($entry, fn ($e) => $e->quantity = 1)->save(),
            fn () => $entry->delete(),
            fn () => $entry->forceDelete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The register accepted a change.');
            } catch (LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame('Karim Uddin', $entry->fresh()->patient_name);
        $this->assertSame(10, $entry->fresh()->quantity);
    }

    public function test_mass_updates_and_deletes_through_the_model_are_refused(): void
    {
        $this->oneEntry();
        $id = ControlledDrugRegister::value('id');

        foreach ([
            fn () => ControlledDrugRegister::query()->update(['quantity' => 0]),
            fn () => ControlledDrugRegister::where('id', '>', 0)->delete(),
            fn () => ControlledDrugRegister::query()->increment('quantity'),
            fn () => ControlledDrugRegister::destroy($id),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The register accepted a mass change.');
            } catch (LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame(1, ControlledDrugRegister::count());
        $this->assertSame(10, ControlledDrugRegister::first()->quantity);
    }

    public function test_the_database_refuses_raw_updates_and_deletes(): void
    {
        $this->oneEntry();

        foreach ([
            fn () => DB::table('controlled_drug_register')->update(['patient_name' => 'Edited']),
            fn () => DB::table('controlled_drug_register')->delete(),
            fn () => DB::statement('UPDATE controlled_drug_register SET quantity = 999'),
            fn () => DB::statement('DELETE FROM controlled_drug_register'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The database accepted a raw change.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame(1, DB::table('controlled_drug_register')->count());
        $this->assertSame('Karim Uddin', DB::table('controlled_drug_register')->value('patient_name'));
    }

    public function test_a_sale_in_the_register_cannot_be_deleted(): void
    {
        $entry = $this->oneEntry();

        $this->expectException(QueryException::class);
        DB::table('sales')->where('id', $entry->sale_id)->delete();
    }

    // ---- the read-only list ----

    public function test_the_register_list_needs_a_pharmacy_role(): void
    {
        $this->getJson('/api/controlled-register')->assertUnauthorized();

        foreach (['Cashier', 'Delivery'] as $role) {
            $this->actingAsRole($role);
            $this->getJson('/api/controlled-register')->assertForbidden();
        }

        foreach (['Pharmacist', 'Manager', 'Admin'] as $role) {
            $this->actingAsRole($role);
            $this->getJson('/api/controlled-register')->assertOk();
        }
    }

    public function test_the_list_shows_the_entry_newest_first(): void
    {
        $this->oneEntry();
        $this->sell([$this->controlledLine(1, 'unit')], ['controlled' => $this->details(['patient_name' => 'Second Patient'])])->assertCreated();

        $rows = $this->getJson('/api/controlled-register')->assertOk()->json('data');

        $this->assertSame(['Second Patient', 'Karim Uddin'], array_column($rows, 'patient_name'));
        $first = $rows[1];
        $this->assertSame('Diazepam', $first['medicine']['name']);
        $this->assertSame('DZ-1', $first['batch_no']);
        $this->assertSame(10, $first['quantity']);
        $this->assertSame('01712345678', $first['patient_phone']);
        $this->assertSame('Dr. Rahman', $first['doctor_name']);
        $this->assertSame('A-12345', $first['doctor_registration_no']);
        $this->assertStringStartsWith('INV-', $first['invoice_no']);
        $this->assertSame('Pharmacist User', $first['pharmacist']);
    }

    public function test_the_list_can_be_filtered_by_dhaka_dates_and_searched(): void
    {
        $this->actingAsRole('Pharmacist');

        // 16:00 on the 18th in Dhaka (10:00 UTC).
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'UTC'));
        $this->sell([$this->controlledLine()], ['controlled' => $this->details()])->assertCreated();

        // 02:30 on the 19th in Dhaka, which is still the 18th in UTC (20:30 UTC).
        Carbon::setTestNow(Carbon::parse('2026-11-18 20:30:00', 'UTC'));
        $this->sell([$this->controlledLine(1, 'unit')], ['controlled' => $this->details(['patient_name' => 'Late Night', 'patient_phone' => '01899999999'])])->assertCreated();
        Carbon::setTestNow();

        $names = fn (string $q) => array_column($this->getJson('/api/controlled-register?'.$q)->json('data'), 'patient_name');

        // The late sale belongs to the 19th in Dhaka, even though it was the 18th in UTC.
        $this->assertSame(['Late Night'], $names('from=2026-11-19&to=2026-11-19'));
        $this->assertSame(['Karim Uddin'], $names('from=2026-11-18&to=2026-11-18'));
        $this->assertSame(['Late Night', 'Karim Uddin'], $names('from=2026-11-18&to=2026-11-19'));
        $this->assertSame([], $names('from=2026-11-20'));
        $this->assertSame(['Karim Uddin'], $names('to=2026-11-18'));

        $this->assertSame(['Late Night'], $names('search=01899'));
        $this->assertSame(['Late Night'], $names('search=late'));
        $this->assertSame(['Late Night', 'Karim Uddin'], $names('search=A-12345'));
        $this->assertSame(['Late Night', 'Karim Uddin'], $names('search=diazepam'));
        $this->assertSame([], $names('search=nobody'));
    }

    public function test_the_list_validates_its_dates(): void
    {
        $this->actingAsRole('Manager');

        $this->getJson('/api/controlled-register?from=19-11-2026')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson('/api/controlled-register?from=2026-11-19&to=2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    // ---- demo reset must not touch it ----

    public function test_demo_reset_stops_when_the_register_refers_to_demo_stock(): void
    {
        $this->oneEntry();
        // Make the controlled medicine's batches "demo" by selling a demo batch in a controlled sale.
        Medicine::where('name', 'Napa')->update(['is_controlled' => true]);
        $this->sell([$this->napaLine() + ['pharmacist_confirmed' => true]], ['controlled' => $this->details()])->assertCreated();
        $before = [Batch::count(), ControlledDrugRegister::count()];

        $this->artisan('pos:demo', ['--fresh' => true])->assertFailed();

        $this->assertSame($before, [Batch::count(), ControlledDrugRegister::count()]);
    }
}
