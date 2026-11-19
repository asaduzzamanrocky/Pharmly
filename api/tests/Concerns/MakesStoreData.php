<?php

namespace Tests\Concerns;

use App\Models\Batch;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\Setting;
use App\Models\StoreAccount;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Spatie\Permission\Models\Role;

/** Shared set-up for the online store tests. */
trait MakesStoreData
{
    protected function medicine(string $name, array $extra = []): Medicine
    {
        return Medicine::create(array_merge([
            'name' => $name, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
            'unit_id' => Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab'])->id,
            'units_per_strip' => 10, 'strips_per_box' => 10, 'selling_price' => '2.00', 'mrp' => '2.50',
            'tax_rate' => 0, 'reorder_level' => 20, 'is_active' => true, 'is_online' => true,
        ], $extra));
    }

    /** A batch expiring $days from the shop's today. */
    protected function batch(Medicine $m, int $qty, int $days = 365, ?string $no = null): Batch
    {
        return app(StockService::class)->receive($m, [
            'batch_no' => $no ?? 'B'.uniqid(),
            'expiry_date' => Carbon::parse(Batch::today())->addDays($days)->toDateString(),
            'purchase_price' => '1.00',
            'qty' => $qty,
        ], skipPackCheck: true);   // test helper: not a real stock path, so it does not ask the pack-size question
    }

    protected function setting(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    protected function category(string $name, ?int $parent = null): Category
    {
        return Category::create(['name' => $name, 'parent_id' => $parent]);
    }

    /** Register through the API, mark the phone verified (the OTP flow has its own tests) and return [token, StoreAccount]. */
    protected function registerCustomer(string $phone = '01712345678', string $name = 'Rahim Uddin'): array
    {
        $res = $this->postJson('/api/store/auth/register', ['name' => $name, 'phone' => $phone, 'password' => 'secret-pass-1'])->assertCreated();

        $account = StoreAccount::findOrFail($res->json('customer.id'));
        $account->markVerified();

        return [$res->json('token'), $account->fresh()];
    }

    /** Send the next request as the holder of $token. (Laravel keeps the first request's user in a test, so reset it.) */
    protected function as(string $token): static
    {
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }

    /** Send the next request as a staff member (a fresh login: no leftover user from an earlier request). */
    protected function asStaff(User $user): static
    {
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');     // an earlier customer request leaves "customer" as the default guard

        return $this->actingAs($user, 'web');
    }

    protected function staff(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    protected function address(array $extra = []): array
    {
        return array_merge([
            'recipient_name' => 'Rahim Uddin', 'recipient_phone' => '01712345678',
            'address_line' => 'House 5, Road 3', 'area' => 'Mirpur', 'city' => 'Dhaka',
        ], $extra);
    }

    protected function checkout(Medicine $m, array $extra = [], int $qty = 1, string $unit = 'strip'): array
    {
        return array_merge([
            'items' => [['medicine_id' => $m->id, 'sale_unit' => $unit, 'quantity' => $qty]],
            'delivery_option' => 'delivery',
            'payment_method' => 'cod',
            'address' => $this->address(),
        ], $extra);
    }
}
