<?php

namespace Tests\Feature;

use App\Agents\CustomerChatAgent;
use App\Models\AgentTask;
use App\Models\MedicineRequest;
use App\Models\StoreAccount;
use App\Services\Messaging\MessageProvider;
use App\Support\Lang;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\FakesBangla;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/**
 * The language of the texts the API sends (SMS, OTP, chat, error messages): the saved language of the user or customer, English by default.
 * The Bangla lines here are test fixtures marked [bn]; the real lang/bn.json only ever holds text a Bangla speaker reviewed.
 */
class BanglaTextsTest extends TestCase
{
    use FakesBangla;
    use MakesStoreData;
    use RefreshDatabase;

    /** @var array<int,array{0:string,1:string}> */
    public array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('x');
        $this->sent = [];
        $this->app->bind(MessageProvider::class, fn () => new class($this) implements MessageProvider
        {
            public function __construct(private BanglaTextsTest $t) {}

            public function send(string $phone, string $message): void
            {
                $this->t->sent[] = [$phone, $message];
            }
        });
        $this->bangla([
            'Your PharmaFlow verification code is :code. It expires in :minutes minutes. Do not share it.' => '[bn] code :code, :minutes min',
            'Your PharmaFlow password reset code is :code. It expires in :minutes minutes. Do not share it.' => '[bn] reset :code, :minutes min',
            ':shop: :medicine is now available. Please visit us or order online.' => '[bn] :shop / :medicine',
            ':shop: it may be time to refill :medicines. Visit us or order online or call :phone. Switch these reminders off any time in your online account.' => '[bn] refill :medicines :phone',
            ':shop: it may be time to refill :medicines. Visit us or order online. Switch these reminders off any time in your online account.' => '[bn] refill :medicines',
            'Only a request marked available can be messaged.' => '[bn] only an available request',
        ]);
    }

    private function lastText(): string
    {
        return end($this->sent)[1];
    }

    public function test_the_saved_language_is_english_by_default_and_only_en_or_bn_is_accepted(): void
    {
        [$token, $account] = $this->registerCustomer();
        $this->assertSame('en', $account->language);
        $this->as($token)->getJson('/api/store/me')->assertJsonPath('language', 'en');

        $this->as($token)->putJson('/api/store/me/language', ['language' => 'fr'])->assertUnprocessable();
        $this->as($token)->putJson('/api/store/me/language', ['language' => 'bn'])->assertOk()->assertJsonPath('language', 'bn');
        $this->assertSame('bn', $account->fresh()->language);

        $staff = $this->staff('Cashier');
        $this->assertSame('en', $staff->fresh()->language);
        $this->asStaff($staff)->putJson('/api/user/language', ['language' => 'xx'])->assertUnprocessable();
        $this->asStaff($staff)->putJson('/api/user/language', ['language' => 'bn'])->assertOk();
        $this->asStaff($staff)->getJson('/api/auth/me')->assertJsonPath('language', 'bn');
        $this->assertSame('bn', $staff->fresh()->language);
        $this->assertSame('en', Lang::normalize(null));
        $this->assertSame('bn', Lang::normalize('bn-BD'));
    }

    public function test_the_sign_up_code_is_sent_in_the_language_the_visitor_chose_and_a_missing_line_stays_english(): void
    {
        $this->withHeader('X-Language', 'bn')->postJson('/api/store/auth/register', ['name' => 'Rahim Uddin', 'phone' => '01712345678', 'password' => 'secret-pass-1'])->assertCreated();
        $this->assertMatchesRegularExpression('/^\[bn\] code \d{6}, 5 min$/', $this->lastText());
        $this->assertSame('bn', StoreAccount::where('phone', '01712345678')->value('language'));

        // the same visitor in English
        $this->withHeader('X-Language', 'en')->postJson('/api/store/auth/register', ['name' => 'Karim', 'phone' => '01812345678', 'password' => 'secret-pass-1'])->assertCreated();
        $this->assertMatchesRegularExpression('/^Your PharmaFlow verification code is \d{6}\. It expires in 5 minutes\. Do not share it\.$/', $this->lastText());

        // a text that has no Bangla line yet is sent in English, not as a key
        app()->setLocale('bn');
        $this->assertSame('A brand new text 5', __('A brand new text :n', ['n' => 5]));
    }

    public function test_the_password_reset_code_follows_the_saved_language_of_a_signed_out_visitor_header(): void
    {
        $this->registerCustomer('01712345678');
        $this->sent = [];
        $this->withHeader('X-Language', 'bn')->postJson('/api/store/auth/password/forgot', ['phone' => '01712345678'])->assertOk();
        $this->assertMatchesRegularExpression('/^\[bn\] reset \d{6}, 5 min$/', $this->lastText());
    }

    public function test_a_signed_in_customer_gets_the_saved_language_not_the_header(): void
    {
        $res = $this->postJson('/api/store/auth/register', ['name' => 'Rahim Uddin', 'phone' => '01712345678', 'password' => 'secret-pass-1'])->assertCreated();   // not verified yet
        $token = $res->json('token');
        $this->as($token)->putJson('/api/store/me/language', ['language' => 'bn'])->assertOk();
        $this->sent = [];
        $this->as($token)->withHeader('X-Language', 'en')->postJson('/api/store/auth/otp/send')->assertSuccessful();
        $this->assertStringStartsWith('[bn] code', $this->lastText());
    }

    public function test_refill_reminders_use_the_customers_language_and_keep_the_medicine_name_and_numbers_exactly(): void
    {
        $m = $this->medicine('Napa Extra', ['strength' => '500 mg']);
        [$token] = $this->registerCustomer();
        $this->as($token)->putJson('/api/store/reminders/consent', ['opt_in' => true])->assertOk();
        $this->as($token)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 30])->assertSuccessful();
        [$token2] = $this->registerCustomer('01812345678', 'Karim');
        $this->as($token2)->putJson('/api/store/reminders/consent', ['opt_in' => true])->assertOk();
        $this->as($token2)->postJson('/api/store/reminders', ['medicine_id' => $m->id, 'interval_days' => 30])->assertSuccessful();
        $this->as($token)->putJson('/api/store/me/language', ['language' => 'bn'])->assertOk();

        DB::table('refill_reminders')->update(['next_due_date' => Carbon::now('Asia/Dhaka')->toDateString()]);
        $this->sent = [];
        $this->artisan('reminders:send')->assertSuccessful();

        $byPhone = [];
        foreach ($this->sent as [$phone, $text]) {
            $byPhone[$phone] = $text;
        }
        $this->assertStringStartsWith('[bn] refill Napa Extra 500 mg', $byPhone['01712345678']);   // name and strength untouched
        $this->assertStringContainsString('it may be time to refill Napa Extra 500 mg', $byPhone['01812345678']);   // English customer
        $this->assertSame('en', app()->getLocale(), 'the language of the running process is put back');
    }

    public function test_the_availability_message_goes_in_the_customers_language_not_the_pharmacists(): void
    {
        [$token, $account] = $this->registerCustomer();
        $m = $this->medicine('Napa');
        $id = $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $m->id])->json('id');
        $this->batch($m, 50);
        $pharmacist = $this->staff('Pharmacist');
        $pharmacist->forceFill(['language' => 'en'])->save();

        $account->forceFill(['language' => 'bn'])->save();
        $this->sent = [];
        $this->asStaff($pharmacist)->postJson("/api/medicine-requests/$id/notify")->assertOk();
        $this->assertSame('[bn] PharmaFlow Pharmacy / Napa', $this->lastText());

        $account->forceFill(['language' => 'en'])->save();
        $pharmacist->forceFill(['language' => 'bn'])->save();                    // a Bangla pharmacist, an English customer
        $this->sent = [];
        $this->asStaff($pharmacist)->postJson("/api/medicine-requests/$id/notify")->assertOk();
        $this->assertSame('PharmaFlow Pharmacy: Napa is now available. Please visit us or order online.', $this->lastText());
        $this->assertNotNull(MedicineRequest::find($id)->notified_at);
    }

    public function test_the_chat_replies_in_bangla_when_the_customer_writes_bangla_or_saved_bangla_and_still_hands_health_questions_over(): void
    {
        config(['agents.driver' => 'fake', 'agents.channels.driver' => 'fake']);
        $this->bangla([CustomerChatAgent::HANDOFF_REPLY => '[bn] a pharmacist will contact you']);
        $agent = app(CustomerChatAgent::class);

        $this->assertSame('[bn] a pharmacist will contact you', $agent->handle('whatsapp', '8801700000001', "\u{09A1}\u{09CB}\u{099C} \u{0995}\u{09A4}?"));   // asks "dose?" in Bangla
        $this->assertSame(CustomerChatAgent::HANDOFF_REPLY, $agent->handle('whatsapp', '8801700000002', 'What is the dose?'));   // English writer, no account: English

        [, $account] = $this->registerCustomer('01712345678');
        $account->forceFill(['language' => 'bn'])->save();
        $this->assertSame('[bn] a pharmacist will contact you', $agent->handle('whatsapp', '8801712345678', 'what is the dose'));
        $this->assertSame('en', app()->getLocale());
        $this->assertSame(3, AgentTask::where('type', 'chat_handoff')->where('status', 'proposed')->count(), 'every health question still reached a pharmacist');
    }

    public function test_an_error_message_is_in_the_language_of_the_signed_in_staff_member(): void
    {
        [$token] = $this->registerCustomer();
        $m = $this->medicine('Napa');
        $id = $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $m->id])->json('id');   // not available: cannot be messaged
        $pharmacist = $this->staff('Pharmacist');

        $this->asStaff($pharmacist)->postJson("/api/medicine-requests/$id/notify")->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Only a request marked available can be messaged.');

        $pharmacist->forceFill(['language' => 'bn'])->save();
        $this->asStaff($pharmacist)->postJson("/api/medicine-requests/$id/notify")->assertUnprocessable()
            ->assertJsonPath('errors.status.0', '[bn] only an available request');
    }
}
