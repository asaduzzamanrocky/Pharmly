<?php

namespace Tests\Feature;

use App\Agents\AgentRegistry;
use App\Models\AgentTask;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

class BusinessSettingsApiTest extends TestCase
{
    use OpensShifts;
    use RefreshDatabase;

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

    private function valid(array $override = []): array
    {
        return array_merge([
            'vat_rate' => '5',
            'receipt_footer' => 'Get well soon!',
        ], $override);
    }

    // ---- access ----

    public function test_settings_need_login_and_a_selling_role(): void
    {
        $this->getJson('/api/settings/business')->assertUnauthorized();
        $this->putJson('/api/settings/business', $this->valid())->assertUnauthorized();

        $this->actingAsRole('Delivery');
        $this->getJson('/api/settings/business')->assertForbidden();
    }

    public function test_everyone_who_sells_can_read_but_only_admin_can_change(): void
    {
        foreach (['Cashier', 'Pharmacist', 'Manager'] as $role) {
            $this->actingAsRole($role);
            $this->getJson('/api/settings/business')->assertOk();
            $this->putJson('/api/settings/business', $this->valid())->assertForbidden();
        }
        $this->assertSame(0, Setting::count());
        $this->assertSame(0, AuditLog::where('action', 'settings.changed')->count());

        $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid())->assertOk();
    }

    public function test_every_change_is_audited_with_who_and_the_old_and_new_value(): void
    {
        $admin = $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => '5']))->assertOk();
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => '7.5', 'receipt_footer' => 'Thank you', 'max_discount_percent' => 12]))->assertOk();

        $row = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, (int) $row->user_id, 'who');
        $changes = $row->meta['changes'];
        $this->assertSame(['old' => '5.00', 'new' => '7.50'], $changes['vat_rate']);
        $this->assertSame(['old' => 'Get well soon!', 'new' => 'Thank you'], $changes['receipt_footer']);
        $this->assertSame('12.00', $changes['max_discount_percent']['new']);
        $this->assertArrayNotHasKey('shop_name', $changes, 'unchanged settings are not listed');

        $count = AuditLog::where('action', 'settings.changed')->count();
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => '7.5', 'receipt_footer' => 'Thank you', 'max_discount_percent' => 12]))->assertOk();
        $this->assertSame($count, AuditLog::where('action', 'settings.changed')->count(), 'saving the same values writes nothing');
    }

    // ---- the reorder level is split out: Admin and Manager; the discount cap stays Admin only ----

    public function test_a_manager_can_change_the_reorder_level_and_it_is_audited(): void
    {
        $manager = $this->actingAsRole('Manager');
        $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => 25])->assertOk()->assertJsonPath('default_reorder_level', '25');
        $this->getJson('/api/settings/business')->assertJsonPath('default_reorder_level', '25');

        $row = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($manager->id, (int) $row->user_id, 'who');
        $this->assertSame(['old' => '10', 'new' => '25'], $row->meta['changes']['default_reorder_level']);
        $this->assertCount(1, $row->meta['changes'], 'only the reorder level changed');

        $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => 25])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'settings.changed')->count(), 'the same value writes nothing');
        $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => -1])->assertUnprocessable();
        $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => 'many'])->assertUnprocessable();
    }

    public function test_an_admin_can_change_the_reorder_level_too_and_the_endpoint_changes_nothing_else(): void
    {
        $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid(['max_discount_percent' => 15]))->assertOk();
        $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => 40, 'max_discount_percent' => 99, 'shop_name' => 'Hacked'])->assertOk();
        $all = $this->getJson('/api/settings/business')->json();
        $this->assertSame('40', $all['default_reorder_level']);
        $this->assertSame('15.00', $all['max_discount_percent'], 'extra keys are ignored');
        $this->assertSame('PharmaFlow Pharmacy', $all['shop_name'], 'the shop name is not changed here');
    }

    public function test_a_manager_gets_403_on_the_discount_cap(): void
    {
        $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid(['max_discount_percent' => 10]))->assertOk();
        $before = AuditLog::where('action', 'settings.changed')->count();

        $this->actingAsRole('Manager');
        $this->putJson('/api/settings/business', $this->valid(['max_discount_percent' => 50]))->assertForbidden();
        $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => 20, 'max_discount_percent' => 50])->assertOk();
        $this->assertSame('10.00', Setting::where('key', 'max_discount_percent')->value('value'), 'the cap is unchanged');
        $this->assertSame($before + 1, AuditLog::where('action', 'settings.changed')->count(), 'only the reorder-level change was logged');
    }

    public function test_a_cashier_gets_403_on_both_the_reorder_level_and_the_discount_cap(): void
    {
        foreach (['Cashier', 'Pharmacist', 'Delivery'] as $role) {
            $this->actingAsRole($role);
            $this->putJson('/api/settings/stock-defaults', ['default_reorder_level' => 99])->assertForbidden();
            $this->putJson('/api/settings/business', $this->valid(['max_discount_percent' => 99]))->assertForbidden();
        }
        $this->assertSame(0, Setting::count());
        $this->assertSame(0, AuditLog::where('action', 'settings.changed')->count());
    }

    public function test_the_online_prescription_switch_and_the_ai_image_switch_are_admin_only_and_audited(): void
    {
        foreach (['Manager', 'Cashier'] as $role) {
            $this->actingAsRole($role);
            $this->putJson('/api/settings/business', $this->valid(['online_rx_enabled' => true]))->assertForbidden();
            $this->putJson('/api/settings/business', $this->valid(['rx_image_to_ai_enabled' => true]))->assertForbidden();
        }
        $admin = $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid(['online_rx_enabled' => true, 'rx_image_to_ai_enabled' => true]))->assertOk()
            ->assertJsonPath('online_rx_enabled', '1')->assertJsonPath('rx_image_to_ai_enabled', '1');
        $row = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, (int) $row->user_id);
        $this->assertSame(['old' => '0', 'new' => '1'], $row->meta['changes']['online_rx_enabled']);
        $this->assertSame(['old' => '0', 'new' => '1'], $row->meta['changes']['rx_image_to_ai_enabled']);
    }

    public function test_the_prescription_reader_only_runs_when_the_ai_image_switch_is_on(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('prescriptions/rx.png', 'not-a-real-image');
        $customer = Customer::create(['name' => 'Rahim', 'phone' => '01711111111']);
        $rx = Prescription::create(['customer_id' => $customer->id, 'image_path' => 'prescriptions/rx.png', 'mime' => 'image/png', 'status' => 'pending']);
        $reader = app(AgentRegistry::class)->get('prescription_reader');

        $reader->read($rx->id);                                         // the switch is off by default
        $this->assertSame(0, AgentTask::where('agent', 'prescription_reader')->count(), 'nothing is read while it is off');

        Setting::updateOrCreate(['key' => 'rx_image_to_ai_enabled'], ['value' => '1']);
        $reader->read($rx->id);
        $this->assertSame(1, AgentTask::where('agent', 'prescription_reader')->count(), 'a reading is proposed once an Admin switched it on');
    }

    public function test_a_change_is_undone_when_its_audit_entry_cannot_be_written(): void
    {
        $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => '5']))->assertOk();
        // Make the audit log unwritable. (Not by dropping the table: on MySQL / MariaDB that would silently end the transaction under test.)
        AuditLog::creating(fn () => throw new \RuntimeException('the audit log cannot be written'));
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => '9']))->assertStatus(500);
        $this->assertSame('5.00', Setting::where('key', 'vat_rate')->value('value'), 'the new VAT rate was not kept');
    }

    public function test_branch_settings_are_admin_only_and_audited_with_old_and_new_values(): void
    {
        $manager = $this->actingAsRole('Manager');
        $branch = Branch::create(['name' => 'North', 'code' => 'NTH', 'is_active' => true]);
        $this->putJson("/api/branches/{$branch->id}", ['name' => 'North 2', 'code' => 'NTH', 'is_active' => true])->assertForbidden();
        $this->assertNotNull($manager);

        $admin = $this->actingAsRole('Admin');
        $this->putJson("/api/branches/{$branch->id}", ['name' => 'North 2', 'code' => 'NTH', 'is_active' => true])->assertOk();
        $row = AuditLog::where('action', 'branch.updated')->firstOrFail();
        $this->assertSame($admin->id, (int) $row->user_id);
        $this->assertSame(['old' => 'North', 'new' => 'North 2'], $row->meta['changes']['name']);

        $this->postJson("/api/branches/{$branch->id}/online")->assertOk();
        $online = AuditLog::where('action', 'branch.online')->firstOrFail();
        $this->assertSame((string) $branch->id, (string) $online->meta['changes']['online_branch_id']['new']);
    }

    // ---- values ----

    public function test_defaults_are_returned_before_anything_is_saved(): void
    {
        $this->actingAsRole('Cashier');

        $this->getJson('/api/settings/business')->assertOk()->assertExactJson([
            'shop_name' => 'PharmaFlow Pharmacy',
            'shop_address' => '',
            'shop_phone' => '',
            'bin' => '',
            'licence_no' => '',
            'vat_rate' => '0.00',
            'receipt_footer' => 'Thank you for your purchase!',
            'prices_include_vat' => '1',
            'max_discount_percent' => '10',
            'default_reorder_level' => '10',
            'rx_image_to_ai_enabled' => '0',
            'online_branch_id' => '0',
            'session_timeout_minutes' => '120',
            'tax_invoice_enabled' => '0',
            'online_rx_enabled' => '0',
            'cash_paid_affects_shift' => '0',
            'credit_limit_enabled' => '0',
            'default_credit_limit' => '0.00',
            'audit_retention_days' => '365',
            'chat_retention_days' => '90',
            'request_retention_days' => '90',
            'task_note_retention_days' => '90',
            'delivery_zones_enabled' => '0',
            'shop_name_bn' => '',
            'whatsapp' => '',
            'shop_email' => '',
            'map_url' => '',
            'opening_hours' => '',
            'social_facebook' => '',
            'social_instagram' => '',
            'social_youtube' => '',
            'social_tiktok' => '',
            'logo_path' => '',
            'favicon_path' => '',
            'round_prices_to_taka' => '0',
            'enforce_mrp_cap' => '1',
            'bangla_digits' => '0',
            'catalogue_verified' => '0',
            'vat_confirmed' => '0',
            'delivery_fee' => '60.00',
        ]);
    }

    public function test_saved_settings_are_returned_and_can_be_changed_again(): void
    {
        $this->actingAsRole('Admin');

        $this->putJson('/api/settings/business', $this->valid())->assertOk()->assertJsonPath('vat_rate', '5.00')->assertJsonPath('receipt_footer', 'Get well soon!');

        $this->actingAsRole('Cashier');
        $this->getJson('/api/settings/business')->assertJsonPath('vat_rate', '5.00');

        $this->actingAsRole('Admin');
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => 15]))->assertOk()->assertJsonPath('vat_rate', '15.00');
        $this->assertSame(1, Setting::where('key', 'vat_rate')->count());     // updated in place, not duplicated
    }

    public function test_the_old_page_no_longer_saves_the_shop_name_address_phone_bin_or_licence_they_live_in_shop_identity(): void
    {
        $admin = $this->actingAsRole('Admin');
        $this->putJson('/api/settings/identity', [
            'shop_name' => 'Rahman Pharmacy', 'shop_address' => '12 Mirpur Road, Dhaka 1216', 'shop_phone' => '01711000000', 'bin' => '000123456-0101', 'licence_no' => 'DGDA-2026-0042',
        ])->assertOk();
        $before = Setting::whereIn('key', ['shop_name', 'shop_address', 'shop_phone', 'bin', 'licence_no'])->pluck('value', 'key')->all();
        $audits = AuditLog::count();

        // the old form still sends them (even empty or invalid ones): the answer is OK, and none of them changes
        $this->putJson('/api/settings/business', $this->valid([
            'shop_name' => 'Hacked', 'shop_address' => 'Nowhere', 'shop_phone' => '000', 'bin' => 'ABC', 'licence_no' => '', 'vat_rate' => 7,
        ]))->assertOk()->assertJsonPath('vat_rate', '7.00')->assertJsonPath('shop_name', 'Rahman Pharmacy')->assertJsonPath('bin', '000123456-0101');
        $this->putJson('/api/settings/business', $this->valid(['shop_name' => '']))->assertOk();

        $this->assertSame($before, Setting::whereIn('key', ['shop_name', 'shop_address', 'shop_phone', 'bin', 'licence_no'])->pluck('value', 'key')->all());
        $changes = AuditLog::where('action', 'settings.changed')->latest('id')->first()->meta['changes'];
        $this->assertSame(['vat_rate'], array_keys($changes), 'only the VAT rate was changed and audited');
        $this->assertGreaterThan($audits, AuditLog::count());
        $this->assertNotNull($admin);
    }

    public function test_unknown_keys_are_not_saved(): void
    {
        $this->actingAsRole('Admin');

        $this->putJson('/api/settings/business', $this->valid(['app_secret' => 'x', 'password' => 'y']))->assertOk()->assertJsonMissingPath('app_secret');

        $this->assertSame(0, Setting::whereIn('key', ['app_secret', 'password'])->count());
    }

    // ---- validation ----

    public function test_online_store_switches_are_saved(): void
    {
        $this->actingAsRole('Admin');

        $this->putJson('/api/settings/business', $this->valid(['online_rx_enabled' => true, 'delivery_fee' => 80]))
            ->assertOk()->assertJsonPath('online_rx_enabled', '1')->assertJsonPath('delivery_fee', '80.00');
        $this->putJson('/api/settings/business', $this->valid(['online_rx_enabled' => false]))
            ->assertOk()->assertJsonPath('online_rx_enabled', '0');
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAsRole('Admin');

        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => -1]))->assertUnprocessable()->assertJsonValidationErrors('vat_rate');
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => 101]))->assertUnprocessable()->assertJsonValidationErrors('vat_rate');
        $this->putJson('/api/settings/business', $this->valid(['vat_rate' => 'abc']))->assertUnprocessable()->assertJsonValidationErrors('vat_rate');
        $this->putJson('/api/settings/business', $this->valid(['receipt_footer' => str_repeat('x', 201)]))->assertUnprocessable()->assertJsonValidationErrors('receipt_footer');

        $this->assertSame(0, Setting::count());     // a refused save writes nothing
    }

    // ---- what a receipt needs from a sale ----

    private function taxedMedicine(string $rate): Medicine
    {
        $m = Medicine::create([
            'name' => 'Taxed '.$rate, 'dosage_form' => 'Syrup', 'strength' => '100 ml',
            'unit_id' => Unit::firstOrCreate(['name' => 'Bottle'], ['abbreviation' => 'btl'])->id,
            'selling_price' => '10.00', 'mrp' => '12.00', 'tax_rate' => $rate, 'is_active' => true,
        ]);
        app(StockService::class)->receive($m, ['batch_no' => 'T-'.$rate, 'expiry_date' => now()->addYear()->toDateString(), 'qty' => 50]);

        return $m;
    }

    public function test_each_sold_item_keeps_the_vat_rate_it_was_sold_at(): void
    {
        Setting::updateOrCreate(['key' => 'prices_include_vat'], ['value' => '0']);   // these tests are about VAT added on top
        $five = $this->taxedMedicine('5.00');
        $none = $this->taxedMedicine('0.00');
        $this->actingAsRole('Cashier');

        $sale = $this->postJson('/api/pos/sales', [
            'items' => [
                ['medicine_id' => $five->id, 'sale_unit' => 'unit', 'quantity' => 2],
                ['medicine_id' => $none->id, 'sale_unit' => 'unit', 'quantity' => 1],
            ],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated()->json();

        $this->assertSame(['5.00', '0.00'], array_column($sale['items'], 'tax_rate'));
        $this->assertSame('1.00', $sale['items'][0]['tax_amount']);

        // The medicine's rate changes later: the old sale still shows what applied then.
        $five->update(['tax_rate' => '15.00']);
        $detail = $this->getJson("/api/sales/{$sale['id']}")->assertOk()->json();
        $this->assertSame(['5.00', '0.00'], array_column($detail['items'], 'tax_rate'));
    }

    public function test_the_sale_includes_the_cashier_and_customer_for_the_receipt(): void
    {
        $this->seed(PosDemoSeeder::class);
        $this->actingAsRole('Cashier');
        $customer = Customer::create(['name' => 'Karim Uddin', 'phone' => '01712345678']);
        $napa = Medicine::where('name', 'Napa')->firstOrFail();

        $sale = $this->postJson('/api/pos/sales', [
            'items' => [['medicine_id' => $napa->id, 'sale_unit' => 'strip', 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20]],
            'customer_id' => $customer->id,
        ])->assertCreated()->json();

        $this->assertSame('Cashier User', $sale['user']['name']);
        $this->assertSame('01712345678', $sale['customer']['phone']);
        $this->assertSame('Cashier User', $this->getJson("/api/sales/{$sale['id']}")->json('cashier'));
    }
}
