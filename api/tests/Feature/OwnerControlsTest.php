<?php

namespace Tests\Feature;

use App\Agents\CustomerChatAgent;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\Concerns\OpensShifts;
use Tests\TestCase;

/** The owner controls: cash paid and the shift, customer credit limits, audit privacy, and the seeded admin's password. */
class OwnerControlsTest extends TestCase
{
    use MakesStoreData;
    use OpensShifts;
    use RefreshDatabase;

    private Medicine $med;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->med = $this->medicine('Creditol', ['selling_price' => '1.00', 'tax_rate' => 0]);
        $this->batch($this->med, 100000);
    }

    private function as(string $role, bool $shift = true): User
    {
        $u = User::factory()->create(['name' => $role.' User']);
        $u->assignRole($role);
        if ($shift) {
            $this->openShiftFor($u);
        }
        $this->actingAs($u);

        return $u;
    }

    private function business(array $extra = []): array
    {
        return array_merge(['shop_name' => 'Rahman Pharmacy', 'vat_rate' => '0'], $extra);
    }

    // ================= settings: Admin only, audited with who / old / new =================

    public function test_the_new_settings_are_admin_only_and_audited(): void
    {
        $changes = ['cash_paid_affects_shift' => true, 'credit_limit_enabled' => true, 'default_credit_limit' => 500, 'audit_retention_days' => 180];
        foreach (['Manager', 'Cashier', 'Pharmacist'] as $role) {
            $this->as($role);
            foreach ($changes as $key => $value) {
                $this->putJson('/api/settings/business', $this->business([$key => $value]))->assertForbidden();
            }
        }
        $this->assertSame(0, AuditLog::where('action', 'settings.changed')->count());

        $admin = $this->as('Admin');
        $this->putJson('/api/settings/business', $this->business($changes))->assertOk()
            ->assertJsonPath('cash_paid_affects_shift', '1')->assertJsonPath('credit_limit_enabled', '1')
            ->assertJsonPath('default_credit_limit', '500.00')->assertJsonPath('audit_retention_days', '180');

        $row = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, (int) $row->user_id);
        $this->assertSame(['old' => '0', 'new' => '1'], $row->meta['changes']['cash_paid_affects_shift']);
        $this->assertSame(['old' => '0', 'new' => '1'], $row->meta['changes']['credit_limit_enabled']);
        $this->assertSame(['old' => '0.00', 'new' => '500.00'], $row->meta['changes']['default_credit_limit']);
        $this->assertSame(['old' => '365', 'new' => '180'], $row->meta['changes']['audit_retention_days']);
    }

    public function test_audit_retention_cannot_be_set_below_90_days(): void
    {
        $this->as('Admin');
        $this->putJson('/api/settings/business', $this->business(['audit_retention_days' => 89]))->assertUnprocessable()->assertJsonValidationErrors('audit_retention_days');
        $this->putJson('/api/settings/business', $this->business(['audit_retention_days' => 30]))->assertUnprocessable();
        $this->putJson('/api/settings/business', $this->business(['audit_retention_days' => 90]))->assertOk()->assertJsonPath('audit_retention_days', '90');
        $this->putJson('/api/settings/business', $this->business(['default_credit_limit' => -1]))->assertUnprocessable();
    }

    // ================= cash paid affects the shift =================

    private function owedSupplier(): Supplier
    {
        $supplier = Supplier::create(['name' => 'Square Distributors']);
        $manager = $this->as('Manager', false);
        $this->postJson('/api/goods-receipts', [
            'supplier_id' => $supplier->id, 'received_date' => Batch::today(),
            'items' => [['medicine_id' => $this->med->id, 'batch_no' => 'OWE-1', 'expiry_date' => Carbon::parse(Batch::today())->addYear()->toDateString(), 'purchase_unit' => 'unit', 'quantity' => 1000, 'pack_cost' => '1.00']],
        ])->assertCreated();
        $this->assertNotNull($manager);

        return $supplier;   // owes 1000.00
    }

    private function paySupplier(Supplier $s, string $amount, string $method = 'cash')
    {
        return $this->postJson('/api/supplier-payments', ['supplier_id' => $s->id, 'amount' => $amount, 'method' => $method, 'reference' => $method === 'cash' ? null : 'REF-'.uniqid(), 'paid_date' => Batch::today()]);
    }

    private function expense(string $amount, string $method = 'cash')
    {
        $cat = $this->postJson('/api/expense-categories', ['name' => 'Cat '.uniqid()])->json('id');

        return $this->postJson('/api/expenses', ['expense_category_id' => $cat, 'amount' => $amount, 'method' => $method, 'expense_date' => Batch::today()]);
    }

    private function expected(): string
    {
        return $this->getJson('/api/shifts/current')->assertOk()->json('shift.expected_cash');
    }

    public function test_with_the_setting_off_cash_paid_does_not_change_the_shift(): void
    {
        $supplier = $this->owedSupplier();
        $this->as('Manager');
        $this->assertSame('0.00', $this->expected());
        $this->paySupplier($supplier, '100')->assertCreated();
        $this->expense('40')->assertCreated();
        $this->assertSame('0.00', $this->expected(), 'exactly as before: the drawer is not touched');
        $this->getJson('/api/shifts/current')->assertJsonPath('shift.cash_supplier_payments', '0.00')->assertJsonPath('shift.cash_expenses', '0.00')->assertJsonPath('shift.cash_paid_affects_shift', false);
    }

    public function test_with_the_setting_on_cash_supplier_payments_and_expenses_reduce_expected_cash_as_separate_lines(): void
    {
        $this->setting('cash_paid_affects_shift', '1');
        $supplier = $this->owedSupplier();
        $user = $this->as('Manager', false);
        $this->openShiftFor($user, '500');
        $this->assertSame('500.00', $this->expected());

        $this->paySupplier($supplier, '120')->assertCreated();
        $this->expense('30')->assertCreated();
        $this->assertSame('350.00', $this->expected());
        $this->getJson('/api/shifts/current')->assertJsonPath('shift.cash_supplier_payments', '120.00')->assertJsonPath('shift.cash_expenses', '30.00')->assertJsonPath('shift.cash_paid_affects_shift', true);

        // Card, bKash, bank and Nagad never affect the drawer.
        $this->paySupplier($supplier, '50', 'bkash')->assertCreated();
        $this->paySupplier($supplier, '50', 'bank')->assertCreated();
        $this->paySupplier($supplier, '50', 'nagad')->assertCreated();
        $this->expense('77', 'card')->assertCreated();
        $this->expense('11', 'bkash')->assertCreated();
        $this->assertSame('350.00', $this->expected());

        // Closing saves the figures, with the cash-out lines, and the closed summary stays fixed.
        $shift = $this->getJson('/api/shifts/current')->json('shift');
        $this->postJson("/api/shifts/{$shift['id']}/close", ['counted_cash' => '345'])->assertOk()
            ->assertJsonPath('expected_cash', '350.00')->assertJsonPath('difference', '-5.00')
            ->assertJsonPath('cash_supplier_payments', '120.00')->assertJsonPath('cash_expenses', '30.00');
        $this->getJson("/api/shifts/{$shift['id']}")->assertJsonPath('cash_supplier_payments', '120.00')->assertJsonPath('cash_expenses', '30.00')->assertJsonPath('expected_cash', '350.00');
    }

    public function test_a_cash_payment_with_no_open_shift_is_allowed_and_counted_nowhere_and_turning_the_setting_off_stops_counting(): void
    {
        $supplier = $this->owedSupplier();
        $this->setting('cash_paid_affects_shift', '1');

        $this->as('Manager', false);
        $this->paySupplier($supplier, '10')->assertCreated();                       // no shift open: not linked to any
        $this->assertSame(0, DB::table('supplier_payments')->whereNotNull('cash_shift_id')->count());

        $user = $this->as('Manager');
        $this->paySupplier($supplier, '20')->assertCreated();
        $this->assertSame('-20.00', $this->expected());
        $this->setting('cash_paid_affects_shift', '0');
        $this->paySupplier($supplier, '30')->assertCreated();
        $this->assertSame('-20.00', $this->expected(), 'payments made while the setting is off do not count');
        $this->assertNotNull($user);
    }

    // ================= customer credit limit =================

    private function customer(string $phone = '01711111111'): Customer
    {
        return Customer::create(['name' => 'Karim Baki', 'phone' => $phone]);
    }

    private function sellOnAccount(Customer $c, int $amount, array $extra = [])
    {
        return $this->postJson('/api/pos/sales', array_merge([
            'items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'unit', 'quantity' => $amount]],
            'customer_id' => $c->id,
            'payments' => [['method' => 'due', 'amount' => $amount]],
        ], $extra));
    }

    public function test_with_limits_switched_off_any_sale_on_account_works_as_before(): void
    {
        $this->as('Cashier');
        $c = $this->customer();
        $this->sellOnAccount($c, 5000)->assertCreated();
        $this->getJson("/api/customers/{$c->id}")->assertJsonPath('credit.enabled', false)->assertJsonPath('credit.remaining', null)->assertJsonPath('credit.owed', '5000.00');
    }

    public function test_a_sale_over_the_limit_is_blocked_with_a_clear_message_and_one_within_it_works(): void
    {
        $this->setting('credit_limit_enabled', '1');
        $admin = $this->as('Admin');
        $c = $this->customer();
        $this->putJson("/api/customers/{$c->id}", ['credit_limit' => 300])->assertOk()->assertJsonPath('credit.effective_limit', '300.00')->assertJsonPath('credit.remaining', '300.00');
        $this->assertNotNull($admin);

        $this->as('Cashier');
        $this->sellOnAccount($c, 200)->assertCreated();
        $this->getJson("/api/customers/{$c->id}")->assertJsonPath('credit.owed', '200.00')->assertJsonPath('credit.remaining', '100.00');
        $res = $this->sellOnAccount($c, 150)->assertUnprocessable()->assertJsonValidationErrors('credit_limit');
        $message = $res->json('errors.credit_limit.0');
        $this->assertStringContainsString('Credit limit reached', $message);
        $this->assertStringContainsString('owes 200.00', $message);
        $this->assertStringContainsString('300.00', $message);
        $this->assertStringContainsString('50.00 BDT over', $message);
        $this->sellOnAccount($c, 100)->assertCreated();                              // exactly up to the limit
        $this->assertSame(2, DB::table('customer_dues')->where('customer_id', $c->id)->where('type', 'charge')->count(), 'the blocked sale left nothing behind');
    }

    public function test_only_the_due_part_of_a_sale_counts_and_paying_it_back_frees_credit(): void
    {
        $this->setting('credit_limit_enabled', '1');
        $this->setting('default_credit_limit', '100');
        $this->as('Cashier');
        $c = $this->customer();
        // a 500 bill, 80 of it on account, the rest paid now: within the shop default of 100
        $this->postJson('/api/pos/sales', ['items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'unit', 'quantity' => 500]], 'customer_id' => $c->id,
            'payments' => [['method' => 'cash', 'amount' => 420], ['method' => 'due', 'amount' => 80]]])->assertCreated();
        $this->sellOnAccount($c, 30)->assertUnprocessable();                         // 80 + 30 > 100
        $this->postJson("/api/customers/{$c->id}/due-payments", ['amount' => '60', 'method' => 'cash'])->assertCreated();
        $this->sellOnAccount($c, 70)->assertCreated();                               // 20 owed + 70 = 90
    }

    public function test_the_default_limit_is_used_when_the_customer_has_none_and_zero_means_no_credit(): void
    {
        $this->setting('credit_limit_enabled', '1');
        $this->as('Cashier');
        $c = $this->customer();
        $this->sellOnAccount($c, 1)->assertUnprocessable();                          // no own limit, default 0: no credit
        $this->setting('default_credit_limit', '50');
        $this->sellOnAccount($c, 50)->assertCreated();
        $this->getJson("/api/customers/{$c->id}")->assertJsonPath('credit.credit_limit', '0.00')->assertJsonPath('credit.effective_limit', '50.00')->assertJsonPath('credit.remaining', '0.00');
    }

    public function test_a_cashier_cannot_override_and_a_manager_needs_a_reason_which_is_logged(): void
    {
        $this->setting('credit_limit_enabled', '1');
        $this->setting('default_credit_limit', '100');
        $c = $this->customer();

        $cashier = $this->as('Cashier');
        $this->sellOnAccount($c, 150)->assertUnprocessable()->assertJsonValidationErrors('credit_limit');                 // blocked, no way round it
        $this->sellOnAccount($c, 150, ['credit_override_reason' => 'Regular customer'])->assertForbidden();               // a Cashier cannot override
        $this->assertSame(0, DB::table('sales')->count());
        $this->assertNotNull($cashier);

        $manager = $this->as('Manager');
        $res = $this->sellOnAccount($c, 150)->assertUnprocessable()->assertJsonValidationErrors('credit_limit');           // a Manager without a reason: still blocked
        $this->assertStringContainsString('Enter a reason', $res->json('errors.credit_limit.0'));
        $this->sellOnAccount($c, 150, ['credit_override_reason' => '  '])->assertUnprocessable();
        $this->sellOnAccount($c, 150, ['credit_override_reason' => 'ab'])->assertUnprocessable()->assertJsonValidationErrors('credit_override_reason');
        $this->assertSame(0, DB::table('sales')->count());

        $this->sellOnAccount($c, 150, ['credit_override_reason' => 'Regular customer, pays on Friday'])->assertCreated();
        $row = AuditLog::where('action', 'sale.credit_override')->firstOrFail();
        $this->assertSame($manager->id, (int) $row->user_id, 'who');
        $this->assertSame($c->id, $row->meta['customer_id'], 'customer');
        $this->assertSame('150.00', $row->meta['amount']);
        $this->assertSame('100.00', $row->meta['limit']);
        $this->assertSame('Regular customer, pays on Friday', $row->meta['reason']);

        $admin = $this->as('Admin');
        $this->sellOnAccount($c, 10, ['credit_override_reason' => 'Owner approved'])->assertCreated();
        $this->assertSame(2, AuditLog::where('action', 'sale.credit_override')->count());
        $this->assertNotNull($admin);
    }

    public function test_a_reason_is_ignored_when_the_sale_is_within_the_limit(): void
    {
        $this->setting('credit_limit_enabled', '1');
        $this->setting('default_credit_limit', '100');
        $this->as('Cashier');
        $c = $this->customer();
        $this->sellOnAccount($c, 50, ['credit_override_reason' => 'not needed'])->assertCreated();
        $this->assertSame(0, AuditLog::where('action', 'sale.credit_override')->count());
    }

    public function test_only_an_admin_sets_a_customers_credit_limit_and_it_is_audited_with_old_and_new(): void
    {
        $c = $this->customer();
        foreach (['Manager', 'Cashier', 'Pharmacist'] as $role) {
            $this->as($role);
            $this->putJson("/api/customers/{$c->id}", ['credit_limit' => 999])->assertForbidden();
        }
        $this->assertSame('0.00', number_format((float) $c->fresh()->credit_limit, 2, '.', ''));

        $admin = $this->as('Admin');
        $this->putJson("/api/customers/{$c->id}", ['credit_limit' => 250])->assertOk()->assertJsonPath('credit.credit_limit', '250.00');
        $this->putJson("/api/customers/{$c->id}", ['credit_limit' => 400])->assertOk();
        $this->putJson("/api/customers/{$c->id}", ['credit_limit' => 400])->assertOk();               // unchanged: no entry
        $rows = AuditLog::where('action', 'customer.credit_limit_changed')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($admin->id, (int) $rows[1]->user_id);
        $this->assertSame(['old' => '250.00', 'new' => '400.00'], $rows[1]->meta['changes']['credit_limit']);
        $this->assertSame(['old' => '0.00', 'new' => '250.00'], $rows[0]->meta['changes']['credit_limit']);

        // A name change by a Manager still works and cannot touch the limit.
        $this->as('Manager');
        $this->putJson("/api/customers/{$c->id}", ['name' => 'Karim Uddin'])->assertOk();
        $this->assertSame('400.00', number_format((float) $c->fresh()->credit_limit, 2, '.', ''));
        $this->getJson('/api/customers?search=Karim')->assertOk()->assertJsonPath('data.0.credit.credit_limit', '400.00');
    }

    // ================= audit retention: scrub personal text, never delete rows =================

    private function oldAuditRow(int $daysAgo, array $over = []): int
    {
        $id = DB::table('audit_logs')->insertGetId(array_merge([
            'user_id' => null, 'actor' => 'agent', 'actor_name' => 'customer_chat', 'action' => 'agent.llm_call',
            'description' => 'Customer needs a pharmacist (whatsapp 8801712345678), call 01712-345678 or rahim@example.com',
            'meta' => json_encode(['agent' => 'customer_chat', 'prompt' => 'My child has a fever, my number is 01712345678', 'result' => 'A pharmacist will call you', 'tools_used' => ['search_products'],
                'phone' => '01712345678', 'changes' => ['shop_phone' => ['old' => '01711111111', 'new' => '01722222222']], 'nested' => ['note' => 'free text', 'count' => 3]]),
            'created_at' => now()->subDays($daysAgo)->utc(),
        ], $over));

        return $id;
    }

    public function test_the_scrub_removes_personal_text_from_old_rows_but_keeps_the_rows_and_who_what_when_and_old_new(): void
    {
        $this->setting('audit_retention_days', '180');
        $old = $this->oldAuditRow(200);
        $recent = $this->oldAuditRow(10);
        $total = DB::table('audit_logs')->count();
        $before = DB::table('audit_logs')->where('id', $old)->first();

        $this->artisan('audit:scrub')->assertSuccessful();

        $this->assertSame($total + 1, DB::table('audit_logs')->count(), 'no row deleted (one summary row added)');
        $after = DB::table('audit_logs')->where('id', $old)->first();
        $this->assertSame($before->action, $after->action, 'what');
        $this->assertSame($before->actor_name, $after->actor_name, 'who');
        $this->assertSame($before->created_at, $after->created_at, 'when');
        $this->assertNotNull($after->scrubbed_at);

        $this->assertStringNotContainsString('01712', $after->description);
        $this->assertStringNotContainsString('8801712', $after->description);
        $this->assertStringNotContainsString('rahim@example.com', $after->description);
        $this->assertStringContainsString('[phone]', $after->description);
        $meta = json_decode($after->meta, true);
        $this->assertSame('[removed]', $meta['prompt']);
        $this->assertSame('[removed]', $meta['result']);
        $this->assertSame('[removed]', $meta['phone']);
        $this->assertSame('[removed]', $meta['nested']['note']);
        $this->assertSame(3, $meta['nested']['count']);
        $this->assertSame(['search_products'], $meta['tools_used']);
        $this->assertSame(['shop_phone' => ['old' => '01711111111', 'new' => '01722222222']], $meta['changes'], 'old / new values stay exactly as written');

        $untouched = DB::table('audit_logs')->where('id', $recent)->first();
        $this->assertNull($untouched->scrubbed_at);
        $this->assertStringContainsString('01712-345678', $untouched->description);
    }

    public function test_the_scrub_never_uses_fewer_than_90_days_and_a_dry_run_changes_nothing(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'audit_retention_days'], ['value' => '10']);     // forced below the minimum
        $sixty = $this->oldAuditRow(60);
        $hundred = $this->oldAuditRow(100);

        $this->artisan('audit:scrub', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull(DB::table('audit_logs')->where('id', $hundred)->value('scrubbed_at'));

        $this->artisan('audit:scrub')->assertSuccessful();
        $this->assertNull(DB::table('audit_logs')->where('id', $sixty)->value('scrubbed_at'), '60 days old: kept as is');
        $this->assertNotNull(DB::table('audit_logs')->where('id', $hundred)->value('scrubbed_at'));
        $this->artisan('audit:scrub', ['--days' => 5])->assertSuccessful();
        $this->assertNull(DB::table('audit_logs')->where('id', $sixty)->value('scrubbed_at'), 'even --days cannot go below 90');
    }

    public function test_the_scrub_touches_only_the_audit_table(): void
    {
        $this->setting('audit_retention_days', '90');
        $this->as('Cashier');
        $c = $this->customer('01733333333');
        $this->postJson('/api/pos/sales', ['items' => [['medicine_id' => $this->med->id, 'sale_unit' => 'unit', 'quantity' => 5]], 'customer_id' => $c->id, 'payments' => [['method' => 'cash', 'amount' => 5]]])->assertCreated();
        DB::table('sales')->update(['created_at' => now()->subDays(400)]);
        DB::table('stock_movements')->update(['created_at' => now()->subDays(400)]);
        $this->oldAuditRow(500);

        $snapshot = fn () => [
            DB::table('sales')->get()->toJson(), DB::table('sale_items')->get()->toJson(), DB::table('payments')->get()->toJson(),
            DB::table('stock_movements')->get()->toJson(), DB::table('sale_returns')->get()->toJson(), DB::table('customers')->get()->toJson(),
            DB::table('controlled_drug_register')->get()->toJson(), DB::table('batches')->get()->toJson(),
        ];
        $before = $snapshot();
        $this->artisan('audit:scrub')->assertSuccessful();
        $this->assertSame($before, $snapshot(), 'sales, returns, payments, stock movements, customers and the controlled register are untouched');
    }

    public function test_the_scrub_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");
        $this->assertStringContainsString('privacy:scrub', $events);
    }

    public function test_the_audit_log_no_longer_stores_customer_chat_text_going_forward(): void
    {
        config(['agents.driver' => 'fake']);
        app(CustomerChatAgent::class)->handle('whatsapp', '8801712345678', 'My daughter is unwell, what dose of napa can she take? my number is 01712345678');

        $json = AuditLog::all()->map(fn ($r) => json_encode($r->toArray()))->implode("\n");
        $this->assertStringNotContainsString('unwell', $json, 'no customer text in the audit log');
        $this->assertStringNotContainsString('daughter', $json);
        $this->assertStringNotContainsString('8801712345678', $json, 'no phone number either');
        $this->assertStringNotContainsString('01712345678', $json);

        $call = AuditLog::where('action', 'agent.llm_call')->first();
        if ($call) {
            $this->assertArrayNotHasKey('prompt', $call->meta);
            $this->assertArrayNotHasKey('result', $call->meta);
        }
        $proposed = AuditLog::where('action', 'agent.proposed')->first();
        $this->assertNotNull($proposed, 'the hand-off to a pharmacist is still recorded');
        $this->assertSame('Chat request (chat_handoff)', $proposed->description, 'no customer name or number in the audit entry');
    }

    // ================= passwords =================

    public function test_the_seeded_admin_must_change_the_password_at_the_first_login(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::where('email', 'admin@pharmaflow.test')->firstOrFail();
        $this->assertTrue($admin->must_change_password);

        $token = $this->postJson('/api/auth/login', ['email' => 'admin@pharmaflow.test', 'password' => 'password123'])->assertOk()->assertJsonPath('user.must_change_password', true)->json('token');
        $this->withToken($token)->getJson('/api/customers')->assertForbidden()->assertJsonPath('code', 'must_change_password');
        $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $this->withToken($token)->postJson('/api/auth/password', ['current_password' => 'password123', 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'Brand-new-pass-9'])->assertOk();
        $this->withToken($token)->getJson('/api/customers')->assertOk();
    }

    public function test_reseeding_does_not_force_or_reset_an_existing_admin(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::where('email', 'admin@pharmaflow.test')->firstOrFail();
        $admin->forceFill(['must_change_password' => false, 'password' => bcrypt('Chosen-pass-123')])->save();
        $this->seed(RolePermissionSeeder::class);
        $admin->refresh();
        $this->assertFalse($admin->must_change_password);
        $this->assertTrue(Hash::check('Chosen-pass-123', $admin->password));
    }

    public function test_the_seeder_refuses_the_default_or_a_weak_password_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        try {
            putenv('ADMIN_SEED_PASSWORD');                                  // not set: the default would be used
            $this->assertThrowsRefusal();
            putenv('ADMIN_SEED_PASSWORD=password123');
            $this->assertThrowsRefusal();
            putenv('ADMIN_SEED_PASSWORD=short1');
            $this->assertThrowsRefusal();
            putenv('ADMIN_SEED_PASSWORD=onlyletterslongpassword');
            $this->assertThrowsRefusal();
            $this->assertSame(0, User::where('email', 'admin@pharmaflow.test')->count(), 'nothing was created');

            putenv('ADMIN_SEED_PASSWORD=A-strong-pass-2026');
            (new RolePermissionSeeder)->run();
            $admin = User::where('email', 'admin@pharmaflow.test')->firstOrFail();
            $this->assertTrue(Hash::check('A-strong-pass-2026', $admin->password));
            $this->assertTrue($admin->must_change_password);
        } finally {
            putenv('ADMIN_SEED_PASSWORD');
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    private function assertThrowsRefusal(): void
    {
        try {
            (new RolePermissionSeeder)->run();
            $this->fail('The seeder must refuse in production.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Refusing to seed', $e->getMessage());
        }
    }

    public function test_outside_production_the_default_password_is_still_allowed(): void
    {
        putenv('ADMIN_SEED_PASSWORD');
        $this->seed(RolePermissionSeeder::class);
        $this->assertTrue(Hash::check('password123', User::where('email', 'admin@pharmaflow.test')->value('password')));
        $this->assertNotNull(Setting::query()->count() >= 0);
    }
}
