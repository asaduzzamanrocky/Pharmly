<?php

namespace Tests\Feature;

use App\Console\Commands\HeartbeatCommand;
use App\Console\Commands\PreflightCommand;
use App\Jobs\SendSmsJob;
use App\Models\SmsMessage;
use App\Services\Messaging\FakeMessageProvider;
use App\Services\Messaging\MessageProvider;
use App\Services\Messaging\Sms\GatewayManager;
use App\Services\Messaging\Sms\QueuedMessageProvider;
use App\Services\Messaging\Sms\SmsDeliveryReports;
use App\Services\Messaging\Sms\SmsGateway;
use App\Services\Messaging\Sms\SmsLimitReached;
use App\Services\Messaging\Sms\SmsLog;
use App\Services\Messaging\Sms\SmsPermanentException;
use App\Services\Messaging\Sms\SmsSegments;
use App\Services\Ops\OpsStatus;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Monolog\Handler\TestHandler;
use Tests\Concerns\MakesStoreData;
use Tests\Support\ScriptedSmsGateway;
use Tests\TestCase;

/**
 * The real SMS driver, provider-neutral part: segments (Bangla is Unicode), the queue with retry and backoff, delivery status, masking, rate limits,
 * the daily cap, the preflight balance and the test command. A scripted gateway stands in for the provider: nothing here touches a network
 * (Http::fake refuses every request, so an accidental call would fail the test).
 */
class SmsDriverTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private const PHONE = '01712345678';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn () => throw new \RuntimeException('No test may call a real service.'));
        ScriptedSmsGateway::reset();
        $this->app->bind(SmsGateway::class, ScriptedSmsGateway::class);
        config([
            'store.message_driver' => 'sms', 'sms.gateway' => 'scripted', 'sms.url' => 'https://sms.example.test/send', 'sms.api_key' => 'SECRET-KEY-123',
            'sms.sender_id' => 'PharmaFlow', 'queue.default' => 'sync',
        ]);
        RateLimiter::clear('x');
    }

    private function messages(): MessageProvider
    {
        return app(MessageProvider::class);
    }

    // ---- default and switch ----

    public function test_the_fake_driver_stays_the_default_and_sms_must_be_chosen_on_purpose(): void
    {
        config(['store.message_driver' => 'fake']);
        $this->assertInstanceOf(FakeMessageProvider::class, app(MessageProvider::class));
        config(['store.message_driver' => 'sms']);
        $this->assertInstanceOf(QueuedMessageProvider::class, app(MessageProvider::class));
        $this->assertSame('fake', file_exists(config_path('store.php')) && str_contains((string) file_get_contents(config_path('store.php')), "env('MESSAGE_DRIVER', 'fake')") ? 'fake' : 'changed', 'the code default is fake');
    }

    // ---- segments ----

    public function test_english_text_is_gsm_160_then_153_per_part(): void
    {
        $this->assertSame(['GSM-7', 1], [SmsSegments::analyse(str_repeat('a', 160))['encoding'], SmsSegments::analyse(str_repeat('a', 160))['segments']]);
        $this->assertSame(2, SmsSegments::analyse(str_repeat('a', 161))['segments']);
        $this->assertSame(2, SmsSegments::analyse(str_repeat('a', 306))['segments']);
        $this->assertSame(3, SmsSegments::analyse(str_repeat('a', 307))['segments']);
        $this->assertSame(0, SmsSegments::analyse('')['segments']);
        // a bracket takes two units
        $this->assertSame([161, 2], [SmsSegments::analyse(str_repeat('a', 159).'[')['units'], SmsSegments::analyse(str_repeat('a', 159).'[')['segments']]);
    }

    public function test_bangla_is_unicode_70_then_67_per_part_and_one_taka_sign_changes_the_whole_message(): void
    {
        $bn = fn (int $n) => str_repeat("\u{0995}", $n);   // the letter ka
        $this->assertSame(['Unicode', 1], [SmsSegments::analyse($bn(70))['encoding'], SmsSegments::analyse($bn(70))['segments']]);
        $this->assertSame(2, SmsSegments::analyse($bn(71))['segments']);
        $this->assertSame(2, SmsSegments::analyse($bn(134))['segments']);
        $this->assertSame(3, SmsSegments::analyse($bn(135))['segments']);

        // an English sentence of 100 characters is 1 part; the same with one taka sign is Unicode and 2 parts
        $plain = str_repeat('a', 100);
        $this->assertSame(1, SmsSegments::analyse($plain)['segments']);
        $this->assertSame(['Unicode', 2], [SmsSegments::analyse($plain."\u{09F3}")['encoding'], SmsSegments::analyse($plain."\u{09F3}")['segments']]);
        // an emoji is two UTF-16 units: 69 letters + 1 emoji = 71 units = 2 parts
        $this->assertSame(2, SmsSegments::analyse(str_repeat("\u{0995}", 69)."\u{1F600}")['segments']);
        $this->assertSame(1, SmsSegments::analyse(str_repeat("\u{0995}", 68)."\u{1F600}")['segments']);
    }

    // ---- masking ----

    public function test_phone_numbers_codes_and_secrets_are_masked(): void
    {
        $this->assertSame('01712****78', SmsLog::maskPhone('01712345678'));
        $this->assertSame('88017******78', SmsLog::maskPhone('+8801712345678'));
        $this->assertStringNotContainsString('345', SmsLog::maskPhone('01712345678'));
        $this->assertSame('Your code is ****. Order ****.', SmsLog::maskText('Your code is 482913. Order 20261120.'));
        $err = SmsLog::safeError(new \RuntimeException('failed for 01712345678 code 482913 api_key=SECRET-KEY-123 and Authorization: Bearer abc'));
        foreach (['01712345678', '482913', 'SECRET-KEY-123', 'Bearer abc'] as $leak) {
            $this->assertStringNotContainsString($leak, $err);
        }
        $this->assertSame(SmsLog::phoneHash('01712345678'), SmsLog::phoneHash('+8801712345678'), 'the same number gives the same label whatever the format');
        $this->assertNotSame(SmsLog::phoneHash('01712345678'), SmsLog::phoneHash('01712345679'));
    }

    // ---- the queue ----

    public function test_sending_writes_a_status_row_without_the_text_or_the_full_number_and_queues_one_job(): void
    {
        Bus::fake();
        $this->messages()->send(self::PHONE, "\u{0986}\u{09AA}\u{09A8}\u{09BE}\u{09B0} \u{0995}\u{09CB}\u{09A1} 482913");
        Bus::assertDispatchedTimes(SendSmsJob::class, 1);

        $row = SmsMessage::firstOrFail();
        $this->assertSame('queued', $row->status);
        $this->assertSame('Unicode', $row->encoding);
        $this->assertSame('01712****78', $row->phone_masked);
        $this->assertSame(1, $row->segments);
        $dump = json_encode($row->getAttributes(), JSON_UNESCAPED_UNICODE);
        foreach ([self::PHONE, '482913', "\u{0995}\u{09CB}\u{09A1}"] as $private) {
            $this->assertStringNotContainsString($private, $dump);
        }
    }

    public function test_a_good_send_marks_the_row_sent_with_the_providers_reference(): void
    {
        $this->messages()->send(self::PHONE, 'Your code is 482913');     // queue is sync in this test: it runs now
        $row = SmsMessage::firstOrFail();
        $this->assertSame(['sent', 'prov-1', 'scripted', 1], [$row->status, $row->provider_message_id, $row->gateway, $row->attempts]);
        $this->assertNotNull($row->sent_at);
        $this->assertCount(1, ScriptedSmsGateway::$sent);
        $this->assertSame(self::PHONE, ScriptedSmsGateway::$sent[0]->phone, 'the gateway gets the real number');
        $this->assertSame($row->reference, ScriptedSmsGateway::$sent[0]->reference);
    }

    public function test_the_job_is_encrypted_in_the_queue_table_and_a_failed_send_is_retried_with_backoff(): void
    {
        $this->assertInstanceOf(ShouldBeEncrypted::class, new SendSmsJob(1, self::PHONE, 'x'));
        $job = new SendSmsJob(1, self::PHONE, 'x');
        $this->assertSame([10, 60, 300, 900], $job->backoff());
        $this->assertSame(5, $job->tries);

        config(['queue.default' => 'database']);
        ScriptedSmsGateway::$script = ['transient', 'ok'];
        $this->messages()->send(self::PHONE, 'Your code is 482913');
        $payload = (string) DB::table('jobs')->value('payload');
        $this->assertNotSame('', $payload);
        foreach ([self::PHONE, '482913', 'Your code'] as $leak) {
            $this->assertStringNotContainsString($leak, $payload, 'the queued job must not hold the number or the code in clear text');
        }

        // the worker takes it: the provider times out, the job goes back with a 10 second pause
        $this->artisan('queue:work', ['--once' => true, '--tries' => 5])->assertSuccessful();
        $row = SmsMessage::firstOrFail();
        $this->assertSame(['queued', 1], [$row->status, $row->attempts]);
        $this->assertStringNotContainsString('SECRET-KEY-123', (string) $row->last_error);
        $this->assertStringNotContainsString('482913', (string) $row->last_error);
        $this->assertStringNotContainsString(self::PHONE, (string) $row->last_error);
        $waiting = DB::table('jobs')->first();
        $this->assertNotNull($waiting, 'the job is still in the queue');
        $this->assertGreaterThanOrEqual(now()->timestamp + 5, $waiting->available_at, 'it waits before the next try');

        // later: the second try works
        DB::table('jobs')->update(['available_at' => now()->timestamp - 1]);
        $this->artisan('queue:work', ['--once' => true, '--tries' => 5])->assertSuccessful();
        $row->refresh();
        $this->assertSame(['sent', 2, null], [$row->status, $row->attempts, $row->last_error]);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertCount(2, ScriptedSmsGateway::$sent);
    }

    public function test_a_permanent_failure_is_not_retried_and_a_finished_message_is_never_sent_twice(): void
    {
        ScriptedSmsGateway::$script = ['permanent'];
        $this->messages()->send(self::PHONE, 'Hello');
        $row = SmsMessage::firstOrFail();
        $this->assertSame(['failed', 1], [$row->status, $row->attempts]);
        $this->assertStringNotContainsString(self::PHONE, (string) $row->last_error);
        $this->assertCount(1, ScriptedSmsGateway::$sent);

        // running the same job again (a duplicate delivery from the queue) does nothing for a finished message
        ScriptedSmsGateway::reset();
        $good = SmsMessage::create(['reference' => 'r-1', 'phone_masked' => 'x', 'phone_hash' => 'h', 'encoding' => 'GSM-7', 'characters' => 5, 'segments' => 1, 'status' => 'sent']);
        (new SendSmsJob($good->id, self::PHONE, 'Hello'))->handle(app(GatewayManager::class));
        $this->assertCount(0, ScriptedSmsGateway::$sent);
    }

    public function test_after_the_last_try_the_row_says_failed(): void
    {
        $row = SmsMessage::create(['reference' => 'r-2', 'phone_masked' => 'x', 'phone_hash' => 'h', 'encoding' => 'GSM-7', 'characters' => 5, 'segments' => 1, 'status' => 'queued']);
        (new SendSmsJob($row->id, self::PHONE, 'Hello'))->failed(new \RuntimeException('gave up on 01712345678'));
        $row->refresh();
        $this->assertSame('failed', $row->status);
        $this->assertStringNotContainsString(self::PHONE, (string) $row->last_error);
    }

    public function test_the_daily_cap_stops_sending_and_costs_nothing(): void
    {
        config(['sms.limits.daily_cap' => 2]);
        $this->messages()->send(self::PHONE, 'one');
        $this->messages()->send(self::PHONE, 'two');
        try {
            $this->messages()->send(self::PHONE, 'three');
            $this->fail('the third message must be refused');
        } catch (SmsLimitReached $e) {
            $this->assertStringContainsString('cap', $e->getMessage());
        }
        $this->assertSame(2, SmsMessage::count());
        $this->assertCount(2, ScriptedSmsGateway::$sent);
    }

    // ---- delivery status ----

    public function test_delivery_reports_move_a_message_forward_and_never_back(): void
    {
        $this->messages()->send(self::PHONE, 'Hello');
        $reports = app(SmsDeliveryReports::class);
        $this->assertTrue($reports->apply('prov-1', 'delivered'));
        $row = SmsMessage::firstOrFail();
        $this->assertSame('delivered', $row->status);
        $this->assertNotNull($row->delivered_at);
        $this->assertFalse($reports->apply('prov-1', 'sent'), 'a late "sent" does not undo "delivered"');
        $this->assertFalse($reports->apply('prov-1', 'undelivered'));
        $this->assertFalse($reports->apply('no-such-id', 'delivered'));
        $this->assertFalse($reports->apply('prov-1', 'banana'));
        $this->assertSame('delivered', $row->fresh()->status);
    }

    // ---- configuration ----

    public function test_missing_settings_are_listed_and_no_gateway_is_written_yet_for_any_name(): void
    {
        $manager = new GatewayManager;
        $this->assertSame([], $manager->missing());

        config(['sms.url' => '', 'sms.api_key' => null, 'sms.sender_id' => ' ']);
        $this->assertSame(['SMS_API_URL', 'SMS_API_KEY', 'SMS_SENDER_ID'], $manager->missing());

        $this->app->forgetInstance(SmsGateway::class);
        unset($this->app[SmsGateway::class]);
        $this->app->offsetUnset(SmsGateway::class);
        config(['sms.gateway' => 'some-provider', 'sms.url' => 'https://x', 'sms.api_key' => 'k', 'sms.sender_id' => 's']);
        $this->assertStringContainsString('No SMS gateway named "some-provider"', implode(' ', $manager->missing()));
        $this->assertSame([], GatewayManager::GATEWAYS, 'a provider class is added only after its official documentation has been read');
    }

    // ---- OTP: cost limits and masking through the real flow ----

    public function test_otp_sends_are_limited_per_phone_per_hour_with_429_and_retry_after(): void
    {
        config(['sms.limits.otp_per_phone_per_hour' => 2, 'sms.limits.otp_per_ip_per_hour' => 100]);
        $res = $this->postJson('/api/store/auth/register', ['name' => 'Rahim', 'phone' => self::PHONE, 'password' => 'secret-pass-1'])->assertCreated();
        $token = $res->json('token');
        $this->assertSame(1, SmsMessage::count());

        $this->as($token)->postJson('/api/store/auth/otp/send')->assertSuccessful();
        $this->assertSame(2, SmsMessage::count());
        $limited = $this->as($token)->postJson('/api/store/auth/otp/send')->assertStatus(429);
        $this->assertNotNull($limited->headers->get('Retry-After'));
        $this->assertSame(2, SmsMessage::count(), 'nothing was sent over the limit');
        $this->assertCount(2, ScriptedSmsGateway::$sent);
    }

    public function test_otp_sends_are_limited_per_address_across_many_phone_numbers(): void
    {
        config(['sms.limits.otp_per_ip_per_hour' => 3, 'sms.limits.otp_per_phone_per_hour' => 100]);
        $ip = ['REMOTE_ADDR' => '10.9.0.1'];
        foreach (['01711111111', '01711111112', '01711111113'] as $phone) {
            $this->withServerVariables($ip)->postJson('/api/store/auth/register', ['name' => 'X', 'phone' => $phone, 'password' => 'secret-pass-1'])->assertCreated();
        }
        $this->assertSame(3, SmsMessage::count());
        // the fourth sign-up still works (the account is created) but no SMS is sent and the answer says why
        $this->withServerVariables($ip)->postJson('/api/store/auth/register', ['name' => 'X', 'phone' => '01711111114', 'password' => 'secret-pass-1'])->assertCreated();
        $this->assertSame(3, SmsMessage::count());
        // another address is not affected
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.0.2'])->postJson('/api/store/auth/register', ['name' => 'X', 'phone' => '01711111115', 'password' => 'secret-pass-1'])->assertCreated();
        $this->assertSame(4, SmsMessage::count());
    }

    public function test_the_daily_cap_gives_the_customer_a_clear_answer_and_the_per_phone_day_limit_holds(): void
    {
        config(['sms.limits.daily_cap' => 1]);
        $a = $this->postJson('/api/store/auth/register', ['name' => 'A', 'phone' => '01711111111', 'password' => 'secret-pass-1'])->assertCreated()->json('token');
        $this->as($a)->postJson('/api/store/auth/otp/send')->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->assertSame(1, SmsMessage::count());

        config(['sms.limits.daily_cap' => 100, 'sms.limits.otp_per_phone_per_day' => 1, 'sms.limits.otp_per_phone_per_hour' => 100]);
        RateLimiter::clear('x');
        $b = $this->postJson('/api/store/auth/register', ['name' => 'B', 'phone' => '01722222222', 'password' => 'secret-pass-1'])->assertCreated()->json('token');
        $this->as($b)->postJson('/api/store/auth/otp/send')->assertStatus(429);
    }

    public function test_no_log_line_holds_a_full_phone_number_or_a_code_while_a_message_is_sent_retried_and_fails(): void
    {
        $handler = new TestHandler;
        Log::getLogger()->pushHandler($handler);
        ScriptedSmsGateway::$script = ['transient', 'permanent'];
        config(['queue.default' => 'database']);

        $this->postJson('/api/store/auth/register', ['name' => 'Rahim', 'phone' => self::PHONE, 'password' => 'secret-pass-1'])->assertCreated();
        $this->artisan('queue:work', ['--once' => true, '--tries' => 5])->assertSuccessful();
        DB::table('jobs')->update(['available_at' => now()->timestamp - 1]);
        $this->artisan('queue:work', ['--once' => true, '--tries' => 5])->assertSuccessful();

        $everything = json_encode(array_map(fn ($r) => [$r->message, $r->context], $handler->getRecords()), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('SMS', $everything, 'the retry and the failure were logged');
        foreach ([self::PHONE, '8801712345678', 'SECRET-KEY-123'] as $leak) {
            $this->assertStringNotContainsString($leak, $everything);
        }
        $this->assertDoesNotMatchRegularExpression('/\b\d{6}\b/', $everything, 'no 6-digit code in the log');
    }

    // ---- preflight ----

    private function smsRows(bool $offline = false): array
    {
        $cmd = app(PreflightCommand::class);
        $cmd->skipNetwork = $offline;

        return collect($cmd->checks())->whereIn('check', ['SMS driver', 'SMS balance'])->mapWithKeys(fn ($r) => [$r['check'] => $r])->all();
    }

    public function test_the_preflight_checks_the_sms_settings_and_the_balance(): void
    {
        $rows = $this->smsRows();
        $this->assertSame('PASS', $rows['SMS driver']['level']);
        $this->assertSame('PASS', $rows['SMS balance']['level']);
        $this->assertStringContainsString('500', $rows['SMS balance']['message']);
        $this->assertSame(1, ScriptedSmsGateway::$balanceCalls);

        config(['sms.low_balance' => 1000]);
        $this->assertSame('FAIL', $this->smsRows()['SMS balance']['level']);
        config(['sms.low_balance' => 200]);

        ScriptedSmsGateway::$balance = null;
        $this->assertSame('WARN', $this->smsRows()['SMS balance']['level']);

        ScriptedSmsGateway::$balanceError = new SmsPermanentException('bad key SECRET-KEY-123 for 01712345678');
        $row = $this->smsRows()['SMS balance'];
        $this->assertSame('FAIL', $row['level']);
        $this->assertStringNotContainsString('SECRET-KEY-123', $row['message']);
        $this->assertStringNotContainsString(self::PHONE, $row['message']);

        ScriptedSmsGateway::reset();
        $before = ScriptedSmsGateway::$balanceCalls;
        $this->assertSame('WARN', $this->smsRows(offline: true)['SMS balance']['level']);
        $this->assertSame($before, ScriptedSmsGateway::$balanceCalls, '--no-network does not ask the provider');

        config(['sms.api_key' => '']);
        $rows = $this->smsRows();
        $this->assertSame('FAIL', $rows['SMS driver']['level']);
        $this->assertArrayNotHasKey('SMS balance', $rows, 'no balance call when the settings are incomplete');
        config(['store.message_driver' => 'fake']);
        $this->assertSame('FAIL', $this->smsRows()['SMS driver']['level']);
    }

    public function test_a_placeholder_sms_key_is_caught_by_the_preflight(): void
    {
        config(['sms.api_key' => 'changeme']);
        $this->assertSame('FAIL', collect(app(PreflightCommand::class)->checks())->firstWhere('check', 'placeholder secrets')['level']);
    }

    // ---- commands ----

    public function test_the_test_command_sends_nothing_without_confirm_and_one_message_with_it(): void
    {
        $this->artisan('sms:test', ['phone' => self::PHONE])->assertSuccessful()->expectsOutputToContain('Dry run: would send ONE real SMS (1 part, English) to 01712****78');
        $this->assertSame(0, SmsMessage::count());
        $this->assertCount(0, ScriptedSmsGateway::$sent);

        $this->artisan('sms:test', ['phone' => self::PHONE, '--confirm' => true])->assertSuccessful()->expectsOutputToContain('sent');
        $this->assertSame(1, SmsMessage::count());
        $this->assertCount(1, ScriptedSmsGateway::$sent);

        config(['store.message_driver' => 'fake']);
        $this->artisan('sms:test', ['phone' => self::PHONE, '--confirm' => true])->assertFailed()->expectsOutputToContain('not "sms"');
        $this->assertCount(1, ScriptedSmsGateway::$sent);

        config(['store.message_driver' => 'sms', 'sms.url' => '']);
        $this->artisan('sms:test', ['phone' => self::PHONE, '--confirm' => true])->assertFailed()->expectsOutputToContain('SMS_API_URL');
    }

    public function test_the_estimate_command_shows_parts_and_the_cost_risk(): void
    {
        $this->artisan('sms:estimate')->assertSuccessful()->expectsOutputToContain('SMS parts')->expectsOutputToContain('Cost risk');
        $this->artisan('sms:estimate', ['text' => str_repeat("\u{0995}", 71)])->assertSuccessful()->expectsOutputToContain('Unicode, 71 characters, 71 units, 2 SMS part(s)');
        Http::assertNothingSent();
    }

    // ---- heartbeat ----

    public function test_the_heartbeat_shows_sms_counts_and_nothing_private(): void
    {
        $this->messages()->send(self::PHONE, 'Your code is 482913');
        $doc = app(HeartbeatCommand::class)->document(app(OpsStatus::class));
        $this->assertSame(['parts_24h' => 1, 'sent_24h' => 1], $doc['sms']);
        $this->assertStringNotContainsString(self::PHONE, json_encode($doc));
    }
}
