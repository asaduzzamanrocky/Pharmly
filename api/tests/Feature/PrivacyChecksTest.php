<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Prescription;
use App\Models\StoreAccount;
use App\Models\User;
use App\Services\Store\PrescriptionService;
use App\Support\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** The chat sender label is a keyed hash; prescription files are private; the dry run reports without changing anything. */
class PrivacyChecksTest extends TestCase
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

    // ============ 1. the sender label is HMAC-SHA256 with its own secret ============

    public function test_the_label_is_a_keyed_hmac_not_a_plain_hash(): void
    {
        $key = config('privacy.hash_key');
        $label = Privacy::senderLabel('whatsapp', '8801712345678');

        $this->assertSame('anon-'.substr(hash_hmac('sha256', 'whatsapp|8801712345678', $key), 0, 16), $label);
        foreach ([12, 16] as $length) {
            $this->assertNotSame('anon-'.substr(hash('sha256', 'whatsapp|8801712345678'), 0, $length), $label, 'not a plain SHA-256');
        }
        $this->assertNotSame('anon-'.substr(hash_hmac('sha256', 'whatsapp|8801712345678', config('app.key')), 0, 16), $label, 'not keyed with the APP_KEY');
        $this->assertStringNotContainsString('01712345678', $label);
    }

    public function test_the_label_is_stable_per_sender_and_channel_but_different_for_others(): void
    {
        $a = Privacy::senderLabel('whatsapp', '8801712345678');
        $this->assertSame($a, Privacy::senderLabel('whatsapp', '8801712345678'), 'stable');
        $this->assertNotSame($a, Privacy::senderLabel('whatsapp', '8801712345679'), 'another sender');
        $this->assertNotSame($a, Privacy::senderLabel('messenger', '8801712345678'), 'another channel');
    }

    public function test_the_number_cannot_be_recovered_without_the_key_but_can_with_it(): void
    {
        $label = Privacy::senderLabel('whatsapp', '8801712345678');
        $candidates = [];
        for ($i = 12345000; $i <= 12345999; $i++) {      // an attacker who knows the format tries every number around the real one
            $candidates[] = '88017'.$i;
        }
        $this->assertContains('8801712345678', $candidates);

        $plain = array_filter($candidates, fn ($n) => 'anon-'.substr(hash('sha256', "whatsapp|$n"), 0, 16) === $label);
        $this->assertSame([], array_values($plain), 'a plain hash of each candidate does not match');

        $wrongKey = array_filter($candidates, fn ($n) => 'anon-'.substr(hash_hmac('sha256', "whatsapp|$n", 'a-guessed-key-of-32-characters-long!'), 0, 16) === $label);
        $this->assertSame([], array_values($wrongKey), 'a wrong key does not match either');

        $withKey = array_values(array_filter($candidates, fn ($n) => 'anon-'.substr(hash_hmac('sha256', "whatsapp|$n", config('privacy.hash_key')), 0, 16) === $label));
        $this->assertSame(['8801712345678'], $withKey, 'only the holder of the key can check a guess');
    }

    public function test_a_different_key_gives_a_different_label(): void
    {
        $a = Privacy::senderLabel('whatsapp', '8801712345678');
        config(['privacy.hash_key' => 'another-secret-key-with-more-than-32-chars']);
        $this->assertNotSame($a, Privacy::senderLabel('whatsapp', '8801712345678'));
    }

    public function test_a_missing_short_or_app_key_secret_is_refused_and_the_scrub_changes_nothing(): void
    {
        DB::table('chat_messages')->insert(['channel' => 'whatsapp', 'sender_id' => '8801712345678', 'direction' => 'in', 'body' => 'hello 01712345678', 'created_at' => now()->subDays(200)->utc()]);

        foreach ([null, '', 'too-short', config('app.key')] as $bad) {
            config(['privacy.hash_key' => $bad]);
            try {
                Privacy::senderLabel('whatsapp', '8801712345678');
                $this->fail('A bad secret must be refused.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('PRIVACY_HASH_KEY', $e->getMessage());
            }
            $this->artisan('privacy:scrub')->assertFailed();                                    // reported as a failure, never silent
            $row = DB::table('chat_messages')->first();
            $this->assertSame('8801712345678', $row->sender_id, 'no number was replaced by anything weaker');
            $this->assertStringContainsString('hello', $row->body);
            $this->assertNull($row->scrubbed_at);
        }
    }

    public function test_the_scrub_writes_exactly_the_keyed_label_and_a_dry_run_works_without_a_key(): void
    {
        DB::table('chat_messages')->insert(['channel' => 'whatsapp', 'sender_id' => '8801712345678', 'direction' => 'in', 'body' => 'hi', 'created_at' => now()->subDays(200)->utc()]);
        $expected = Privacy::senderLabel('whatsapp', '8801712345678');

        config(['privacy.hash_key' => null]);
        $this->artisan('privacy:scrub', ['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('PRIVACY_HASH_KEY not set');
        $this->assertSame('8801712345678', DB::table('chat_messages')->value('sender_id'));

        config(['privacy.hash_key' => 'test-only-privacy-key-0123456789-abcdefghijklmnop']);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame($expected, DB::table('chat_messages')->value('sender_id'));
    }

    // ============ 2. prescription files ============

    /** @return array{0:Prescription,1:StoreAccount,2:string} */
    private function prescriptionOf(string $phone = '01712345678'): array
    {
        Storage::fake('local');
        [$token, $account] = $this->registerCustomer($phone);
        $orderId = DB::table('orders')->insertGetId([
            'order_no' => 'ON-FILE-'.uniqid(), 'store_account_id' => $account->id, 'status' => 'on_hold', 'payment_method' => 'cod', 'delivery_option' => 'pickup',
            'requires_prescription' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Through the real upload service, so this also shows where files really go.
        $rx = app(PrescriptionService::class)->store(Order::findOrFail($orderId), $account, UploadedFile::fake()->createWithContent('rx.pdf', '%PDF-1.4 secret prescription'), 'Dr Rahman', null);

        return [$rx, $account, $token];
    }

    private function staffUser(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    public function test_prescription_files_are_stored_on_the_private_disk_only(): void
    {
        [$rx] = $this->prescriptionOf();
        $this->assertTrue(Storage::disk('local')->exists($rx->image_path), 'on the private disk');
        $this->assertFalse(Storage::disk('public')->exists($rx->image_path), 'never on the public disk');
        $this->assertStringStartsNotWith(public_path(), Storage::disk('local')->path($rx->image_path), 'not inside the web root');
        $this->assertStringContainsString('app'.DIRECTORY_SEPARATOR.'private', (string) str_replace('/', DIRECTORY_SEPARATOR, (string) config('filesystems.disks.local.root')) ?: 'app'.DIRECTORY_SEPARATOR.'private');
        $this->assertFalse((bool) config('filesystems.disks.local.serve'), 'the private disk does not serve files by URL');
        $this->assertArrayNotHasKey('url', config('filesystems.disks.local'));
    }

    public function test_only_an_admin_and_a_pharmacist_can_open_the_file_and_each_opening_is_logged(): void
    {
        [$rx] = $this->prescriptionOf();
        $url = "/api/prescriptions/{$rx->id}/file";

        $this->getJson($url)->assertUnauthorized();                                          // guest
        foreach (['Cashier', 'Delivery', 'Manager'] as $role) {
            $this->asStaff($this->staffUser($role))->getJson($url)->assertForbidden();
        }
        foreach (['Admin', 'Pharmacist'] as $role) {
            $user = $this->staffUser($role);
            $this->asStaff($user)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertDatabaseHas('prescription_access_logs', ['prescription_id' => $rx->id, 'user_id' => $user->id, 'action' => 'view']);
        }
        $this->assertSame(2, DB::table('prescription_access_logs')->count(), 'the refused attempts opened nothing and logged no view');
    }

    public function test_the_customer_who_owns_it_can_open_it_and_a_different_customer_gets_403(): void
    {
        [$rx, , $ownerToken] = $this->prescriptionOf('01712345678');
        [$otherToken] = $this->registerCustomer('01899999999', 'Someone Else');
        $url = "/api/store/prescriptions/{$rx->id}/file";

        $res = $this->as($ownerToken)->get($url)->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('secret prescription', $res->streamedContent());

        $this->as($otherToken)->getJson($url)->assertForbidden();                            // a different customer
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson($url)->assertUnauthorized();                                          // not logged in
        $this->asStaff($this->staffUser('Admin'))->getJson($url)->assertForbidden();           // a staff login is not a customer login
        $this->as($ownerToken)->getJson('/api/store/prescriptions/999999/file')->assertNotFound();
    }

    public function test_a_customer_cannot_use_the_staff_route_and_staff_cannot_use_the_customer_route(): void
    {
        [$rx, , $ownerToken] = $this->prescriptionOf();
        $this->as($ownerToken)->getJson("/api/prescriptions/{$rx->id}/file")->assertForbidden();
    }

    public function test_a_direct_url_cannot_open_the_file(): void
    {
        [$rx] = $this->prescriptionOf();
        $name = basename($rx->image_path);

        foreach ([
            "/storage/{$rx->image_path}", "/storage/prescriptions/$name", "/prescriptions/$name", "/private/{$rx->image_path}",
            "/storage/app/private/{$rx->image_path}", "/api/storage/{$rx->image_path}", "/{$rx->image_path}", "/api/prescriptions/$name",
        ] as $path) {
            $res = $this->get($path);
            $this->assertContains($res->getStatusCode(), [401, 403, 404], "$path must not serve the file");
            $this->assertStringNotContainsString('secret prescription', (string) $res->getContent());
        }

        // No route that serves the private disk exists at all, so not even a signed (temporary) URL can open a file.
        $this->assertFalse(Route::has('storage.local'));
    }

    // ============ 3. dry run: a report and no change ============

    private function seedOldPersonalData(int $audit = 5, int $chat = 5, int $tasks = 5): void
    {
        for ($i = 0; $i < $audit; $i++) {
            DB::table('audit_logs')->insert(['actor' => 'agent', 'actor_name' => 'customer_chat', 'action' => 'agent.proposed', 'description' => "Customer needs a pharmacist (whatsapp 88017123456$i), mail rahim$i@example.com",
                'meta' => json_encode(['prompt' => 'secret chat text', 'phone' => '0171234567'.$i, 'changes' => ['a' => ['old' => '1', 'new' => '2']]]), 'created_at' => now()->subDays(500)->utc()]);
        }
        for ($i = 0; $i < $chat; $i++) {
            DB::table('chat_messages')->insert(['channel' => 'whatsapp', 'sender_id' => '88017123456'.$i, 'direction' => 'in', 'body' => "please call 0171234567$i about my medicine", 'created_at' => now()->subDays(300)->utc()]);
        }
        for ($i = 0; $i < $tasks; $i++) {
            DB::table('agent_tasks')->insert(['agent' => 'customer_chat', 'type' => 'chat_handoff', 'status' => 'done', 'title' => "Customer needs a pharmacist (whatsapp 88017123456$i)", 'summary' => "Message from 0171234567$i",
                'error' => "could not reach 0171234567$i", 'decided_at' => now()->subDays(300)->utc(), 'executed_at' => now()->subDays(300)->utc(), 'created_at' => now()->subDays(400)->utc(), 'updated_at' => now()->subDays(300)->utc()]);
        }
    }

    private function snapshot(): array
    {
        return [DB::table('audit_logs')->get()->toJson(), DB::table('chat_messages')->get()->toJson(), DB::table('agent_tasks')->get()->toJson()];
    }

    public function test_a_dry_run_reports_per_table_counts_and_three_masked_examples_and_changes_nothing(): void
    {
        $this->seedOldPersonalData(5, 7, 4);
        $before = $this->snapshot();

        $code = Artisan::call('privacy:scrub', ['--dry-run' => true]);
        $out = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertSame($before, $this->snapshot(), 'nothing changed');
        $this->assertStringContainsString('Dry run, nothing was changed', $out);
        foreach (['audit_logs', 'chat_messages', 'agent_tasks'] as $table) {
            $this->assertStringContainsString($table, $out);
        }
        $this->assertMatchesRegularExpression('/audit_logs\s*\|\s*5\s*\|\s*5/', $out);
        $this->assertMatchesRegularExpression('/chat_messages\s*\|\s*7\s*\|\s*7/', $out);
        $this->assertMatchesRegularExpression('/agent_tasks\s*\|\s*4\s*\|\s*4/', $out);
        $this->assertStringContainsString('(3 shown)', $out);                                  // at most 3 examples per table
        $this->assertSame(3, substr_count($out, '"sender_id":"anon-'), 'three masked chat examples');
        $this->assertStringNotContainsString('0171234567', $out, 'the report never repeats a phone number');
        $this->assertStringNotContainsString('88017123456', $out);
        $this->assertStringNotContainsString('rahim', $out);
        $this->assertStringNotContainsString('secret chat text', $out);
        $this->assertStringContainsString('[phone]', $out);
    }

    public function test_as_of_shows_what_would_change_later_and_only_works_with_a_dry_run(): void
    {
        DB::table('chat_messages')->insert(['channel' => 'whatsapp', 'sender_id' => '8801712345678', 'direction' => 'in', 'body' => 'hi', 'created_at' => now()->subDays(10)->utc()]);
        Artisan::call('privacy:scrub', ['--dry-run' => true]);
        $this->assertMatchesRegularExpression('/chat_messages\s*\|\s*0\s*\|\s*0/', Artisan::output(), 'today: nothing is old enough');

        Artisan::call('privacy:scrub', ['--dry-run' => true, '--as-of' => now()->addDays(200)->toDateString()]);
        $out = Artisan::output();
        $this->assertMatchesRegularExpression('/chat_messages\s*\|\s*1\s*\|\s*1/', $out);
        $this->assertStringContainsString('as if today were', $out);
        $this->assertNull(DB::table('chat_messages')->value('scrubbed_at'));

        $this->artisan('privacy:scrub', ['--as-of' => '2030-01-01'])->assertFailed();           // not allowed for a real run
        $this->assertNull(DB::table('chat_messages')->value('scrubbed_at'));
    }

    public function test_a_real_run_after_the_dry_run_changes_exactly_what_it_reported(): void
    {
        $this->seedOldPersonalData(2, 3, 2);
        Artisan::call('privacy:scrub', ['--dry-run' => true]);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame(3, DB::table('chat_messages')->whereNotNull('scrubbed_at')->count());
        $this->assertSame(2, DB::table('agent_tasks')->whereNotNull('scrubbed_at')->count());
        $this->assertSame(2, DB::table('audit_logs')->whereNotNull('scrubbed_at')->count());
    }
}
