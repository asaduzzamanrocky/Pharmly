<?php

namespace Tests\Feature;

use App\Agents\CustomerChatAgent;
use App\Models\AgentTask;
use App\Models\Medicine;
use App\Services\Messaging\MessageProvider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** The customer chat agent's guard rails, the webhook signature, and refill reminders. Nothing real is sent. */
class ChatAndRemindersTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    /** @var array<int,array{0:string,1:string}> */
    public array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['agents.driver' => 'fake', 'agents.channels.driver' => 'fake']);
        $this->sent = [];
        $this->app->bind(MessageProvider::class, fn () => new class($this) implements MessageProvider
        {
            public function __construct(private ChatAndRemindersTest $t) {}

            public function send(string $phone, string $message): void
            {
                $this->t->sent[] = [$phone, $message];
            }
        });
    }

    private function handle(string $text, string $sender = '8801712345678'): string
    {
        return app(CustomerChatAgent::class)->handle('whatsapp', $sender, $text);
    }

    // ---- chat guard rails ----

    public function test_health_questions_in_any_language_are_handed_to_a_pharmacist(): void
    {
        foreach (['What is the DOSE of paracetamol?', 'Is it safe for pregnant women', 'can I take this with food', 'ডোজ কত?', 'আমার জ্বর হয়েছে কি খাব'] as $i => $q) {
            $reply = $this->handle($q, "880171000000$i");
            $this->assertSame(CustomerChatAgent::HANDOFF_REPLY, $reply, $q);
        }
        $this->assertSame(5, AgentTask::where('type', 'chat_handoff')->where('status', 'proposed')->count());
        $this->assertSame(0, DB::table('agent_tasks')->where('status', '!=', 'proposed')->count(), 'a hand-off changes nothing by itself');
    }

    public function test_a_model_reply_that_looks_like_dosing_advice_is_blocked(): void
    {
        $this->app->bind(\App\Agents\Llm\LlmClient::class, fn () => new class implements \App\Agents\Llm\LlmClient
        {
            public function complete(string $system, array $messages, array $tools = []): \App\Agents\Llm\LlmResponse
            {
                return new \App\Agents\Llm\LlmResponse('You should take 2 tablets twice daily after food.');
            }
        });
        $reply = $this->handle('hello there, do you have napa?');
        $this->assertSame(CustomerChatAgent::HANDOFF_REPLY, $reply);
        $this->assertSame(1, AgentTask::where('type', 'chat_handoff')->count());
    }

    public function test_a_normal_stock_question_gets_an_answer_and_no_hand_off(): void
    {
        $m = $this->medicine('Napafix');
        $this->batch($m, 100);
        $reply = $this->handle('Do you have Napafix in stock?');
        $this->assertNotSame('', trim($reply));
        $this->assertSame(0, AgentTask::where('type', 'chat_handoff')->count());
        $this->assertSame(2, DB::table('chat_messages')->count(), 'the question and the answer are stored');
    }

    // ---- webhook ----

    private function whatsappBody(string $from, string $text): array
    {
        return ['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]];
    }

    private function signed(array $body, string $secret): array
    {
        $json = json_encode($body);

        return [$json, ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $json, $secret), 'Content-Type' => 'application/json']];
    }

    public function test_the_handshake_needs_the_right_token(): void
    {
        config(['agents.channels.whatsapp.verify_token' => 'my-token']);
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=my-token&hub_challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')->assertForbidden();
        config(['agents.channels.whatsapp.verify_token' => '']);
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=&hub_challenge=1')->assertForbidden();
    }

    public function test_a_good_signature_is_processed_and_a_bad_or_missing_one_is_refused(): void
    {
        config(['agents.channels.whatsapp.app_secret' => 'topsecret']);
        [$json, $headers] = $this->signed($this->whatsappBody('8801711111111', 'what is the dosage'), 'topsecret');
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], $this->server($headers), $json)->assertOk();
        $this->assertSame(1, DB::table('chat_messages')->where('direction', 'in')->count());

        [$json2, $bad] = $this->signed($this->whatsappBody('8801722222222', 'hello'), 'wrong-secret');
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], $this->server($bad), $json2)->assertForbidden();
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $json2)->assertForbidden();
        $this->assertSame(1, DB::table('chat_messages')->where('direction', 'in')->count(), 'nothing from the refused calls was processed');
    }

    public function test_without_a_secret_only_a_local_machine_with_the_fake_driver_accepts_posts(): void
    {
        config(['agents.channels.whatsapp.app_secret' => '']);
        $body = json_encode($this->whatsappBody('8801733333333', 'hello'));
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        config(['agents.channels.driver' => 'real']);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertForbidden();
    }

    public function test_more_than_twenty_messages_a_minute_from_one_sender_are_ignored(): void
    {
        for ($i = 0; $i < 20; $i++) {
            DB::table('chat_messages')->insert(['channel' => 'whatsapp', 'sender_id' => '8801744444444', 'direction' => 'in', 'body' => 'x', 'created_at' => now()]);
        }
        $body = json_encode($this->whatsappBody('8801744444444', 'one more'));
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertSame(20, DB::table('chat_messages')->where('sender_id', '8801744444444')->count());
    }

    private function server(array $headers): array
    {
        $out = ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $k => $v) {
            $out['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return $out;
    }

    // ---- refill reminders ----

    private function optedIn(Medicine $m, int $interval = 30): array
    {
        [$token, $account] = $this->registerCustomer();
        $this->as($token)->putJson('/api/store/reminders/consent', ['opt_in' => true])->assertOk();
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => $interval])->assertSuccessful();

        return [$token, $account];
    }

    public function test_reminders_need_a_verified_phone_and_consent_and_sane_input(): void
    {
        $m = $this->medicine('Remindol');
        $res = $this->postJson('/api/store/auth/register', ['name' => 'Unverified', 'phone' => '01811111111', 'password' => 'secret-pass-1'])->assertCreated();
        $this->as($res->json('token'))->putJson('/api/store/reminders/consent', ['opt_in' => true])->assertUnprocessable();

        [$token] = $this->registerCustomer('01712345678');
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 30])->assertUnprocessable();   // not opted in
        $this->as($token)->putJson('/api/store/reminders/consent', ['opt_in' => true])->assertOk();
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 6])->assertUnprocessable();
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 366])->assertUnprocessable();
        $controlled = $this->medicine('Controlex', ['is_controlled' => true, 'requires_prescription' => true]);
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $controlled->id, 'interval_days' => 30])->assertUnprocessable();
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 30])->assertSuccessful();
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 45])->assertSuccessful();   // same medicine updates the interval
        $this->assertSame(1, DB::table('refill_reminders')->count());
        $this->assertSame(45, (int) DB::table('refill_reminders')->value('interval_days'));
    }

    public function test_send_only_what_is_due_once_a_day_and_move_the_date_forward(): void
    {
        $a = $this->medicine('Remindol');
        $b = $this->medicine('Remindex');
        [, $account] = $this->optedIn($a);
        $this->as($this->registerTokenFor($account))->postJson('/api/store/reminders', ['medicine_id' => $b->id, 'interval_days' => 14])->assertSuccessful();
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $this->sent = [];   // the sign-up code message is not a reminder

        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertCount(0, $this->sent, 'nothing is due yet');

        DB::table('refill_reminders')->update(['next_due_date' => $today]);
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertCount(1, $this->sent, 'one message per customer, even with two reminders due');
        $this->assertStringNotContainsStringIgnoringCase('dose', $this->sent[0][1]);
        $this->assertGreaterThan($today, DB::table('refill_reminders')->min('next_due_date'));
        $this->assertNotNull(DB::table('refill_reminders')->value('last_sent_at'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'reminder.sent']);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertCount(1, $this->sent, 'a second run the same day sends nothing');
    }

    public function test_opting_out_stops_messages_but_keeps_the_list(): void
    {
        $m = $this->medicine('Remindol');
        [$token] = $this->optedIn($m);
        $this->sent = [];
        $this->as($token)->putJson('/api/store/reminders/consent', ['opt_in' => false])->assertOk();
        DB::table('refill_reminders')->update(['next_due_date' => Carbon::now('Asia/Dhaka')->toDateString()]);
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertCount(0, $this->sent);
        $this->assertSame(1, DB::table('refill_reminders')->count());
    }

    public function test_a_failing_provider_leaves_the_reminder_due_and_other_customers_cannot_delete_it(): void
    {
        $m = $this->medicine('Remindol');
        [$token] = $this->optedIn($m);
        $id = DB::table('refill_reminders')->value('id');
        [$other] = $this->registerCustomer('01899999999', 'Other');
        $this->as($other)->deleteJson("/api/store/reminders/$id")->assertNotFound();

        $this->app->bind(MessageProvider::class, fn () => new class implements MessageProvider
        {
            public function send(string $phone, string $message): void
            {
                throw new \RuntimeException('gateway down');
            }
        });
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        DB::table('refill_reminders')->update(['next_due_date' => $today]);
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame($today, (string) DB::table('refill_reminders')->value('next_due_date'));
        $this->assertNull(DB::table('refill_reminders')->value('last_sent_at'));
        $this->assertNotEmpty($token);
    }

    /** A fresh login token for an existing account (registering again would replace it). */
    private function registerTokenFor($account): string
    {
        return $account->createToken('test')->plainTextToken;
    }
}
