<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Retention of chat messages and closed agent tasks: personal text is blanked, rows are kept, open and waiting work is never touched. */
class RetentionTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
    }

    private function as(string $role): User
    {
        $u = User::factory()->create(['name' => $role.' User']);
        $u->assignRole($role);
        $this->actingAs($u);

        return $u;
    }

    private function chat(int $daysAgo, string $sender = '8801712345678', string $body = 'My child has a fever, call me on 01712345678'): int
    {
        return DB::table('chat_messages')->insertGetId(['channel' => 'whatsapp', 'sender_id' => $sender, 'direction' => 'in', 'body' => $body, 'created_at' => now()->subDays($daysAgo)->utc()]);
    }

    private function task(string $status, int $closedDaysAgo, array $over = []): int
    {
        $when = now()->subDays($closedDaysAgo)->utc();

        return DB::table('agent_tasks')->insertGetId(array_merge([
            'agent' => 'customer_chat', 'type' => 'chat_handoff', 'status' => $status,
            'title' => 'Customer needs a pharmacist (whatsapp 8801712345678)',
            'summary' => 'The customer asked about a dose. Message: "my daughter is unwell" from 01712345678',
            'input' => json_encode(['channel' => 'whatsapp', 'sender' => '8801712345678']),
            'proposal' => json_encode(['display' => ['Contact whatsapp 8801712345678 about: my daughter is unwell', 'Approving only records that a pharmacist has dealt with it.'], 'prescription_ref' => null, 'quantity' => 3]),
            'result' => json_encode(['handled' => true, 'note' => 'called her on 01712345678']),
            'decision_note' => 'Called the customer, she was fine', 'error' => 'could not reach 01712345678',
            'decided_at' => in_array($status, ['proposed'], true) ? null : $when, 'executed_at' => in_array($status, ['done', 'failed'], true) ? $when : null,
            'created_at' => now()->subDays(400)->utc(), 'updated_at' => $when,
        ], $over));
    }

    /** A prescription order that still waits for a pharmacist, placed by the account with this phone. */
    private function waitingPrescriptionOrder(string $phone = '01712345678'): array
    {
        [, $account] = $this->registerCustomer($phone);
        $orderId = DB::table('orders')->insertGetId([
            'order_no' => 'ON-TEST-'.uniqid(), 'store_account_id' => $account->id, 'status' => 'on_hold', 'payment_method' => 'cod', 'delivery_option' => 'pickup',
            'requires_prescription' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rxId = DB::table('prescriptions')->insertGetId([
            'store_account_id' => $account->id, 'order_id' => $orderId, 'image_path' => 'prescriptions/x.png', 'mime' => 'image/png', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$orderId, $rxId, $account];
    }

    // ---------------- settings ----------------

    public function test_the_retention_settings_are_admin_only_audited_and_have_a_minimum_of_30_days(): void
    {
        $body = ['shop_name' => 'Rahman Pharmacy', 'vat_rate' => '0'];
        foreach (['Manager', 'Cashier', 'Pharmacist'] as $role) {
            $this->as($role);
            $this->putJson('/api/settings/business', $body + ['chat_retention_days' => 60])->assertForbidden();
            $this->putJson('/api/settings/business', $body + ['task_note_retention_days' => 60])->assertForbidden();
        }
        $this->assertSame(0, AuditLog::where('action', 'settings.changed')->count());

        $admin = $this->as('Admin');
        $this->getJson('/api/settings/business')->assertJsonPath('chat_retention_days', '90')->assertJsonPath('task_note_retention_days', '90');
        $this->putJson('/api/settings/business', $body + ['chat_retention_days' => 29])->assertUnprocessable()->assertJsonValidationErrors('chat_retention_days');
        $this->putJson('/api/settings/business', $body + ['task_note_retention_days' => 29])->assertUnprocessable()->assertJsonValidationErrors('task_note_retention_days');
        $this->putJson('/api/settings/business', $body + ['chat_retention_days' => 30, 'task_note_retention_days' => 45])->assertOk()
            ->assertJsonPath('chat_retention_days', '30')->assertJsonPath('task_note_retention_days', '45');

        $row = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, (int) $row->user_id);
        $this->assertSame(['old' => '90', 'new' => '30'], $row->meta['changes']['chat_retention_days']);
        $this->assertSame(['old' => '90', 'new' => '45'], $row->meta['changes']['task_note_retention_days']);
    }

    // ---------------- chat messages ----------------

    public function test_old_chat_text_and_phone_numbers_are_blanked_but_the_rows_and_their_facts_stay(): void
    {
        $old = $this->chat(120);
        $oldOut = DB::table('chat_messages')->insertGetId(['channel' => 'whatsapp', 'sender_id' => '8801712345678', 'direction' => 'out', 'body' => 'A pharmacist will contact you, rahim@example.com', 'created_at' => now()->subDays(120)->utc()]);
        $recent = $this->chat(10);
        $before = DB::table('chat_messages')->where('id', $old)->first();
        $total = DB::table('chat_messages')->count();

        $this->artisan('privacy:scrub')->assertSuccessful();

        $this->assertSame($total, DB::table('chat_messages')->count(), 'no row deleted');
        $after = DB::table('chat_messages')->where('id', $old)->first();
        $this->assertSame('[removed]', $after->body);
        $this->assertNotSame($before->sender_id, $after->sender_id);
        $this->assertStringNotContainsString('01712', $after->sender_id.$after->body);
        $this->assertStringStartsWith('anon-', $after->sender_id);
        $this->assertSame($before->id, $after->id);
        $this->assertSame($before->channel, $after->channel);
        $this->assertSame($before->direction, $after->direction);
        $this->assertSame($before->created_at, $after->created_at, 'timestamp kept');
        $this->assertNotNull($after->scrubbed_at);
        $this->assertSame($after->sender_id, DB::table('chat_messages')->where('id', $oldOut)->value('sender_id'), 'one sender is still one conversation');
        $this->assertSame('[removed]', DB::table('chat_messages')->where('id', $oldOut)->value('body'));

        $keep = DB::table('chat_messages')->where('id', $recent)->first();
        $this->assertStringContainsString('fever', $keep->body, 'recent messages are untouched');
        $this->assertSame('8801712345678', $keep->sender_id);
        $this->assertNull($keep->scrubbed_at);
    }

    public function test_the_chat_setting_decides_the_age_and_the_minimum_is_30_days(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'chat_retention_days'], ['value' => '5']);   // forced below the minimum
        $twenty = $this->chat(20);
        $forty = $this->chat(40);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertNull(DB::table('chat_messages')->where('id', $twenty)->value('scrubbed_at'), '20 days old: kept, the minimum is 30');
        $this->assertNotNull(DB::table('chat_messages')->where('id', $forty)->value('scrubbed_at'));

        DB::table('settings')->updateOrInsert(['key' => 'chat_retention_days'], ['value' => '365']);
        $sixHundredDays = $this->chat(200);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertNull(DB::table('chat_messages')->where('id', $sixHundredDays)->value('scrubbed_at'), 'a longer setting keeps messages longer');
    }

    public function test_the_chat_of_a_customer_with_a_prescription_order_still_waiting_is_kept_until_it_is_verified(): void
    {
        [, $rxId] = $this->waitingPrescriptionOrder('01712345678');
        $mine = $this->chat(200, '8801712345678');
        $other = $this->chat(200, '8801999999999');

        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertNull(DB::table('chat_messages')->where('id', $mine)->value('scrubbed_at'), 'waiting for a pharmacist: untouched');
        $this->assertStringContainsString('fever', DB::table('chat_messages')->where('id', $mine)->value('body'));
        $this->assertNotNull(DB::table('chat_messages')->where('id', $other)->value('scrubbed_at'), 'someone else is scrubbed as usual');

        DB::table('prescriptions')->where('id', $rxId)->update(['status' => 'verified']);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame('[removed]', DB::table('chat_messages')->where('id', $mine)->value('body'), 'once verified it is scrubbed too');
    }

    // ---------------- agent tasks ----------------

    public function test_closed_old_tasks_lose_their_notes_and_personal_text_but_keep_their_facts(): void
    {
        $id = $this->task('done', 120, ['subject_type' => 'App\\Models\\Order', 'subject_id' => 777]);
        $rejected = $this->task('rejected', 120);
        $before = DB::table('agent_tasks')->where('id', $id)->first();
        $total = DB::table('agent_tasks')->count();

        $this->artisan('privacy:scrub')->assertSuccessful();

        $this->assertSame($total, DB::table('agent_tasks')->count(), 'no row deleted');
        $after = DB::table('agent_tasks')->where('id', $id)->first();
        $this->assertSame('Chat request (details removed)', $after->title);
        $this->assertSame('[removed]', $after->summary);
        $this->assertSame('[removed]', $after->decision_note);
        $this->assertStringNotContainsString('01712345678', (string) $after->error);
        $this->assertStringContainsString('[phone]', (string) $after->error);
        $proposal = json_decode($after->proposal, true);
        $this->assertSame('[removed]', $proposal['display'][0]);
        $this->assertSame('[removed]', $proposal['display'][1]);
        $this->assertSame(3, $proposal['quantity'], 'numbers and ids stay');
        $this->assertSame('[removed]', json_decode($after->input, true)['sender']);
        $this->assertSame('whatsapp', json_decode($after->input, true)['channel']);
        $this->assertSame('[removed]', json_decode($after->result, true)['note']);
        $this->assertTrue(json_decode($after->result, true)['handled']);

        foreach (['id', 'agent', 'type', 'status', 'subject_type', 'subject_id', 'decided_at', 'executed_at', 'created_at', 'updated_at', 'dedupe_key'] as $column) {
            $this->assertSame($before->$column, $after->$column, "$column kept");
        }
        $this->assertNotNull($after->scrubbed_at);
        $this->assertSame('Chat request (details removed)', DB::table('agent_tasks')->where('id', $rejected)->value('title'));
    }

    public function test_other_titles_only_lose_phone_numbers_and_the_links_to_orders_stay(): void
    {
        $id = $this->task('done', 120, ['agent' => 'reorder', 'type' => 'create_purchase_order', 'title' => 'Order from Square (call 01712-345678)',
            'proposal' => json_encode(['supplier_id' => 4, 'order_id' => 55, 'display' => ['3 boxes of Napa']])]);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $after = DB::table('agent_tasks')->where('id', $id)->first();
        $this->assertSame('Order from Square (call [phone])', $after->title);
        $proposal = json_decode($after->proposal, true);
        $this->assertSame(4, $proposal['supplier_id']);
        $this->assertSame(55, $proposal['order_id'], 'order links stay');
        $this->assertSame('[removed]', $proposal['display'][0]);
    }

    public function test_open_tasks_are_never_touched_whatever_their_age(): void
    {
        $proposed = $this->task('proposed', 400);
        $approved = $this->task('approved', 400);
        $before = [DB::table('agent_tasks')->where('id', $proposed)->first(), DB::table('agent_tasks')->where('id', $approved)->first()];

        $this->artisan('privacy:scrub')->assertSuccessful();

        foreach ([$proposed, $approved] as $i => $id) {
            $this->assertEquals($before[$i], DB::table('agent_tasks')->where('id', $id)->first(), 'identical, field by field');
        }
    }

    public function test_the_age_is_counted_from_when_the_task_closed_not_from_when_it_was_created(): void
    {
        $recentlyClosed = $this->task('done', 10);       // created 400 days ago, closed 10 days ago
        $olderClosed = $this->task('done', 100);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertNull(DB::table('agent_tasks')->where('id', $recentlyClosed)->value('scrubbed_at'));
        $this->assertNotNull(DB::table('agent_tasks')->where('id', $olderClosed)->value('scrubbed_at'));
    }

    public function test_the_task_setting_decides_and_the_minimum_is_30_days(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'task_note_retention_days'], ['value' => '3']);   // forced below the minimum
        $twenty = $this->task('done', 20);
        $forty = $this->task('done', 40);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertNull(DB::table('agent_tasks')->where('id', $twenty)->value('scrubbed_at'));
        $this->assertNotNull(DB::table('agent_tasks')->where('id', $forty)->value('scrubbed_at'));
    }

    public function test_tasks_linked_to_an_unverified_prescription_or_order_are_never_touched(): void
    {
        [$orderId, $rxId] = $this->waitingPrescriptionOrder();
        $bySubjectPrescription = $this->task('done', 200, ['agent' => 'prescription_reader', 'type' => 'attach_reading', 'subject_type' => 'App\\Models\\Prescription', 'subject_id' => $rxId]);
        $bySubjectOrder = $this->task('done', 200, ['agent' => 'order_assistant', 'type' => 'confirm_order', 'subject_type' => 'App\\Models\\Order', 'subject_id' => $orderId]);
        $byProposal = $this->task('rejected', 200, ['agent' => 'prescription_reader', 'type' => 'attach_reading', 'proposal' => json_encode(['prescription_id' => $rxId, 'display' => ['Written: napa']])]);
        $free = $this->task('done', 200);
        $before = fn (int $id) => DB::table('agent_tasks')->where('id', $id)->first();
        $snap = [$before($bySubjectPrescription), $before($bySubjectOrder), $before($byProposal)];

        $this->artisan('privacy:scrub')->assertSuccessful();

        foreach ([$bySubjectPrescription, $bySubjectOrder, $byProposal] as $i => $id) {
            $this->assertEquals($snap[$i], $before($id), 'waiting for a pharmacist: identical');
        }
        $this->assertNotNull($before($free)->scrubbed_at);

        // Verified: the order is no longer waiting, so its tasks are scrubbed on the next run.
        DB::table('prescriptions')->where('id', $rxId)->update(['status' => 'verified']);
        $this->artisan('privacy:scrub')->assertSuccessful();
        foreach ([$bySubjectPrescription, $bySubjectOrder, $byProposal] as $id) {
            $this->assertNotNull($before($id)->scrubbed_at);
        }
        $this->assertSame($rxId, json_decode($before($byProposal)->proposal, true)['prescription_id'], 'the link itself stays');
    }

    public function test_a_cancelled_prescription_order_is_not_waiting_any_more(): void
    {
        [$orderId] = $this->waitingPrescriptionOrder();
        DB::table('orders')->where('id', $orderId)->update(['status' => 'cancelled']);
        DB::table('prescriptions')->where('order_id', $orderId)->update(['status' => 'rejected']);
        $task = $this->task('done', 200, ['subject_type' => 'App\\Models\\Order', 'subject_id' => $orderId]);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertNotNull(DB::table('agent_tasks')->where('id', $task)->value('scrubbed_at'));
    }

    // ---------------- the nightly command ----------------

    public function test_a_dry_run_changes_nothing_and_a_real_run_is_audited_and_never_scrubs_twice(): void
    {
        $chat = $this->chat(200);
        $task = $this->task('done', 200);
        $this->artisan('privacy:scrub', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull(DB::table('chat_messages')->where('id', $chat)->value('scrubbed_at'));
        $this->assertNull(DB::table('agent_tasks')->where('id', $task)->value('scrubbed_at'));

        $this->artisan('privacy:scrub')->assertSuccessful();
        $row = AuditLog::where('action', 'privacy.scrubbed')->firstOrFail();
        $this->assertSame(1, $row->meta['chat_messages']);
        $this->assertSame(1, $row->meta['agent_tasks']);

        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'privacy.scrubbed')->count(), 'nothing left to scrub: no second entry');
    }

    public function test_the_nightly_command_is_scheduled_and_never_touches_sales_payments_or_stock(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");
        $this->assertStringContainsString('privacy:scrub', $events);

        $tables = ['sales', 'sale_items', 'payments', 'sale_returns', 'stock_movements', 'batches', 'customers', 'controlled_drug_register', 'orders', 'prescriptions'];
        $this->chat(200);
        $this->task('done', 200);
        $snapshot = fn () => collect($tables)->map(fn ($t) => DB::table($t)->get()->toJson())->all();
        $before = $snapshot();
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame($before, $snapshot());
    }
}
