<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MedicineRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class RequestRetentionTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['privacy.hash_key' => 'test-only-privacy-key-0123456789-abcdefghijklmnop']);
    }

    private function make(string $status, ?string $closedAt, string $phone = '01712345678', array $extra = []): MedicineRequest
    {
        [, $account] = $this->registerCustomer($phone, 'Rahim '.$phone);
        $m = $this->medicine('Napa '.uniqid());

        return MedicineRequest::create($extra + [
            'medicine_id' => $m->id, 'store_account_id' => $account->id, 'phone' => $account->phone, 'customer_name' => 'Rahim Uddin',
            'note' => 'for my mother, call me', 'staff_note' => 'called her', 'status' => $status, 'ip' => '203.0.113.9', 'quantity' => 2,
        ] + ($closedAt ? ['closed_at' => $closedAt] : []));
    }

    public function test_the_setting_is_admin_only_audited_defaults_to_90_and_has_a_minimum_of_30(): void
    {
        $body = ['shop_name' => 'Rahman Pharmacy', 'vat_rate' => '0'];
        foreach (['Manager', 'Pharmacist', 'Cashier'] as $role) {
            $this->asStaff($this->staff($role))->putJson('/api/settings/business', $body + ['request_retention_days' => 60])->assertForbidden();
        }
        $this->assertSame(0, AuditLog::where('action', 'settings.changed')->count());

        $admin = $this->staff('Admin');
        $this->asStaff($admin)->getJson('/api/settings/business')->assertJsonPath('request_retention_days', '90');
        $this->asStaff($admin)->putJson('/api/settings/business', $body + ['request_retention_days' => 29])->assertUnprocessable()->assertJsonValidationErrors('request_retention_days');
        $this->asStaff($admin)->putJson('/api/settings/business', $body + ['request_retention_days' => 45])->assertOk()->assertJsonPath('request_retention_days', '45');

        $row = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, (int) $row->user_id);
        $this->assertSame(['old' => '90', 'new' => '45'], $row->meta['changes']['request_retention_days']);
    }

    public function test_closed_old_requests_lose_name_phone_and_note_but_keep_rows_links_status_and_times(): void
    {
        $old = $this->make('fulfilled', now()->subDays(100)->toDateTimeString());
        $cancelled = $this->make('cancelled', now()->subDays(91)->toDateTimeString(), '01811112222');
        $before = $old->fresh()->only(['id', 'medicine_id', 'status', 'quantity', 'store_account_id', 'created_at', 'closed_at']);

        $this->artisan('privacy:scrub')->assertSuccessful();

        foreach ([$old, $cancelled] as $r) {
            $row = DB::table('medicine_requests')->find($r->id);
            $this->assertSame('[removed]', $row->customer_name);
            $this->assertSame('[removed]', $row->phone);
            $this->assertSame('[removed]', $row->note);
            $this->assertSame('[removed]', $row->staff_note);
            $this->assertNull($row->ip);
            $this->assertNull($row->store_account_id);                              // no link back to the customer's account
            $this->assertNotNull($row->scrubbed_at);
        }
        $kept = array_diff_key($before, ['store_account_id' => 1]);
        $this->assertEquals($kept, $old->fresh()->only(array_keys($kept)));          // ids, medicine link, status, quantity, times stay
        $this->assertNull($old->fresh()->store_account_id);
        $this->assertSame(2, MedicineRequest::count());                              // rows are never deleted
        $this->assertSame(1, AuditLog::where('action', 'privacy.scrubbed')->count());
    }

    public function test_it_counts_from_the_closing_time_not_from_when_the_request_was_made(): void
    {
        $r = $this->make('fulfilled', now()->subDays(10)->toDateTimeString());
        DB::table('medicine_requests')->where('id', $r->id)->update(['created_at' => now()->subDays(400)]);   // made long ago, closed recently

        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame('Rahim Uddin', DB::table('medicine_requests')->find($r->id)->customer_name);

        DB::table('medicine_requests')->where('id', $r->id)->update(['closed_at' => now()->subDays(95)]);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame('[removed]', DB::table('medicine_requests')->find($r->id)->customer_name);
    }

    public function test_open_requests_are_never_touched_whatever_their_age(): void
    {
        $open = [];
        foreach (['new', 'contacted', 'available'] as $i => $status) {
            $r = $this->make($status, null, '0191111100'.$i);
            DB::table('medicine_requests')->where('id', $r->id)->update(['created_at' => now()->subDays(500), 'updated_at' => now()->subDays(500)]);
            $open[] = $r->id;
        }
        $this->artisan('privacy:scrub')->assertSuccessful();

        foreach ($open as $id) {
            $row = DB::table('medicine_requests')->find($id);
            $this->assertSame('Rahim Uddin', $row->customer_name);
            $this->assertSame('for my mother, call me', $row->note);
            $this->assertNull($row->scrubbed_at);
            $this->assertNotNull($row->store_account_id);                           // open requests keep their link
        }
    }

    public function test_a_recently_closed_request_is_kept_and_the_setting_decides_the_age(): void
    {
        $r = $this->make('cancelled', now()->subDays(60)->toDateTimeString());
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame('Rahim Uddin', DB::table('medicine_requests')->find($r->id)->customer_name);   // 60 days < 90

        DB::table('settings')->updateOrInsert(['key' => 'request_retention_days'], ['value' => '30']);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame('[removed]', DB::table('medicine_requests')->find($r->id)->customer_name);

        DB::table('settings')->updateOrInsert(['key' => 'request_retention_days'], ['value' => '5']);   // forced below the minimum
        $fresh = $this->make('fulfilled', now()->subDays(10)->toDateTimeString(), '01933334444');
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame('Rahim Uddin', DB::table('medicine_requests')->find($fresh->id)->customer_name);   // 30 still applies
    }

    public function test_a_row_is_scrubbed_once_and_closing_through_the_api_sets_the_closing_time(): void
    {
        [$token, $account] = $this->registerCustomer('01955556666', 'Karim');
        $m = $this->medicine('Ace');
        $id = $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $m->id, 'note' => 'urgent'])->assertCreated()->json('id');
        $this->as($token)->postJson("/api/store/requests/$id/cancel")->assertOk();
        $this->assertNotNull(MedicineRequest::find($id)->closed_at);

        // staff close another one, then reopen it: the clock stops
        $r = $this->make('new', null, '01766667777');
        $staff = $this->staff('Pharmacist');
        $this->asStaff($staff)->putJson("/api/medicine-requests/{$r->id}", ['status' => 'fulfilled'])->assertOk();
        $this->assertNotNull(MedicineRequest::find($r->id)->closed_at);
        $this->asStaff($staff)->putJson("/api/medicine-requests/{$r->id}", ['status' => 'contacted'])->assertOk();
        $this->assertNull(MedicineRequest::find($r->id)->closed_at);

        DB::table('medicine_requests')->where('id', $id)->update(['closed_at' => now()->subDays(120)]);
        $this->artisan('privacy:scrub')->assertSuccessful();
        $first = DB::table('medicine_requests')->find($id)->scrubbed_at;
        $this->artisan('privacy:scrub')->assertSuccessful();
        $this->assertSame($first, DB::table('medicine_requests')->find($id)->scrubbed_at);
        $this->assertSame(1, AuditLog::where('action', 'privacy.scrubbed')->count());   // the second run found nothing to do
    }

    public function test_the_dry_run_reports_medicine_requests_with_masked_examples_and_changes_nothing(): void
    {
        $r = $this->make('fulfilled', now()->subDays(100)->toDateTimeString());
        $this->make('new', null, '01822223333');

        $this->artisan('privacy:scrub --dry-run')->assertSuccessful()
            ->expectsOutputToContain('medicine_requests')
            ->doesntExpectOutputToContain('Rahim Uddin')
            ->doesntExpectOutputToContain('01712345678');

        $row = DB::table('medicine_requests')->find($r->id);
        $this->assertSame('Rahim Uddin', $row->customer_name);
        $this->assertNull($row->scrubbed_at);
        $this->assertSame(0, AuditLog::where('action', 'privacy.scrubbed')->count());

        // --as-of shows what would be scrubbed later
        $this->make('cancelled', now()->subDays(10)->toDateTimeString(), '01733334444');
        $this->artisan('privacy:scrub --dry-run --as-of='.now()->addDays(200)->toDateString())->assertSuccessful();
    }
}
