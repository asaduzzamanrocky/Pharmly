<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\StoreAccount;
use App\Services\Messaging\FakeMessageProvider;
use App\Services\Messaging\MessageProvider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Store sign-up, one-time codes, linking to the shop customer and password reset. Messages are captured, never sent. */
class StoreOtpTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    /** @var array<int,array{0:string,1:string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('store');
        $this->sent = [];
        $this->app->bind(MessageProvider::class, fn () => new class($this) implements MessageProvider
        {
            public function __construct(private StoreOtpTest $t) {}

            public function send(string $phone, string $message): void
            {
                $this->t->capture($phone, $message);
            }
        });
    }

    public function capture(string $phone, string $message): void
    {
        $this->sent[] = [$phone, $message];
    }

    private function lastCode(): string
    {
        $this->assertNotEmpty($this->sent, 'a message was sent');
        preg_match('/\b(\d{6})\b/', end($this->sent)[1], $m);

        return $m[1];
    }

    private function register(string $phone = '01712345678'): array
    {
        $res = $this->postJson('/api/store/auth/register', ['name' => 'Rahim', 'phone' => $phone, 'password' => 'secret-pass-1'])->assertCreated();

        return [$res->json('token'), StoreAccount::findOrFail($res->json('customer.id'))];
    }

    private function send(string $token)
    {
        return $this->withToken($token)->postJson('/api/store/auth/otp/send');
    }

    private function verify(string $token, string $code)
    {
        return $this->withToken($token)->postJson('/api/store/auth/otp/verify', ['code' => $code]);
    }

    // ---- registration ----

    public function test_registration_makes_an_unverified_account_and_leaves_a_shop_customer_alone(): void
    {
        $shop = Customer::create(['name' => 'Walk-in Rahim', 'phone' => '01712345678']);
        [$token, $account] = $this->register();
        $this->assertFalse($account->isVerified());
        $this->assertNull($account->customer_id);
        $this->assertNull($shop->fresh()->storeAccount);
        $this->withToken($token)->getJson('/api/store/me/history')->assertOk()->assertJsonPath('linked', false);
    }

    public function test_registering_again_replaces_an_unverified_number_and_refuses_a_verified_one(): void
    {
        [$old] = $this->register();
        [$new] = $this->register();
        $this->assertSame(1, StoreAccount::count());
        $this->assertNotSame($old, $new);
        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('/api/store/me/history')->assertUnauthorized();   // old tokens are revoked

        $this->send($new)->assertOk();
        $this->verify($new, $this->lastCode())->assertOk();
        $this->postJson('/api/store/auth/register', ['name' => 'Someone else', 'phone' => '01712345678', 'password' => 'another-pass-1'])->assertUnprocessable();
    }

    // ---- the code itself ----

    public function test_the_code_is_six_digits_hashed_in_the_database_and_works_once(): void
    {
        [$token] = $this->register();
        $this->send($token)->assertOk();
        $code = $this->lastCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertStringNotContainsString($code, json_encode(DB::table('phone_verifications')->get()), 'only a hash is stored');

        $this->verify($token, $code)->assertOk();
        $this->assertTrue(StoreAccount::firstOrFail()->isVerified());
        $this->verify($token, $code)->assertOk();   // already verified: harmless
    }

    public function test_a_code_expires_after_five_minutes(): void
    {
        [$token] = $this->register();
        $this->send($token)->assertOk();
        $code = $this->lastCode();
        Carbon::setTestNow(now()->addMinutes(6));
        $this->verify($token, $code)->assertUnprocessable();
        Carbon::setTestNow();
        $this->assertFalse(StoreAccount::firstOrFail()->isVerified());
    }

    public function test_five_wrong_tries_burn_the_code_even_if_the_next_one_is_right(): void
    {
        [$token] = $this->register();
        $this->send($token)->assertOk();
        $code = $this->lastCode();
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::clear('store');
            $this->verify($token, $wrong)->assertUnprocessable();
        }
        RateLimiter::clear('store');
        $this->verify($token, $code)->assertUnprocessable();
        $this->assertFalse(StoreAccount::firstOrFail()->isVerified());
    }

    public function test_a_new_code_cancels_the_older_one_and_requests_are_limited(): void
    {
        [$token] = $this->register();
        $this->send($token)->assertOk();
        $first = $this->lastCode();
        $this->send($token)->assertOk();
        $second = $this->lastCode();
        if ($first !== $second) {
            $this->verify($token, $first)->assertUnprocessable();
        }
        $this->send($token)->assertUnprocessable();   // sign-up sent the 1st code, so this would be the 4th in 10 minutes
    }

    public function test_verifying_links_the_shop_customer_with_the_same_phone_only(): void
    {
        $shop = Customer::create(['name' => 'Walk-in Rahim', 'phone' => '01712345678']);
        $other = Customer::create(['name' => 'Someone Else', 'phone' => '01899999999']);
        [$token, $account] = $this->register();
        $this->send($token)->assertOk();
        $this->verify($token, $this->lastCode())->assertOk();
        $this->assertSame($shop->id, $account->fresh()->customer_id);
        $this->assertNotSame($other->id, $account->fresh()->customer_id);
        $this->withToken($token)->getJson('/api/store/me/history')->assertOk()->assertJsonPath('linked', true);
    }

    public function test_the_fake_driver_writes_the_code_to_the_log(): void
    {
        $this->app->bind(MessageProvider::class, fn () => new FakeMessageProvider);
        Log::spy();
        [$token] = $this->register();
        $this->send($token)->assertOk();
        Log::shouldHaveReceived('info')->atLeast()->once();
    }

    // ---- unverified accounts cannot order ----

    public function test_an_unverified_account_cannot_place_an_order_until_verified(): void
    {
        $m = $this->medicine('Orderol');
        $this->batch($m, 100);
        $this->setting('delivery_fee', '0');
        [$token] = $this->register();
        $payload = ['items' => [['medicine_id' => $m->id, 'sale_unit' => 'unit', 'quantity' => 1]], 'payment_method' => 'cod', 'delivery' => ['name' => 'Rahim', 'phone' => '01712345678', 'address' => 'House 1, Road 2', 'area' => 'Dhaka']];
        $this->withToken($token)->postJson('/api/store/orders', $payload)->assertForbidden()->assertJsonPath('code', 'phone_not_verified');
        $this->assertSame(0, DB::table('orders')->count());
    }

    // ---- password reset ----

    public function test_forgot_answers_the_same_for_unknown_and_known_numbers_and_reset_needs_a_reset_code(): void
    {
        [$token, $account] = $this->register();
        $this->send($token)->assertOk();
        $verifyCode = $this->lastCode();
        $this->verify($token, $verifyCode)->assertOk();

        $known = $this->postJson('/api/store/auth/password/forgot', ['phone' => '01712345678'])->assertOk()->json();
        $resetCode = $this->lastCode();
        $unknown = $this->postJson('/api/store/auth/password/forgot', ['phone' => '01800000000'])->assertOk()->json();
        $this->assertSame($known, $unknown);

        $body = fn ($code, $pw = 'brand-new-pass') => ['phone' => '01712345678', 'code' => $code, 'password' => $pw];
        $this->postJson('/api/store/auth/password/reset', $body($verifyCode === $resetCode ? '000000' : $verifyCode))->assertUnprocessable();   // a verify code is not a reset code
        $this->postJson('/api/store/auth/password/reset', $body($resetCode))->assertOk();

        $this->assertSame(0, $account->fresh()->tokens()->count(), 'old tokens revoked');
        $this->postJson('/api/store/auth/login', ['phone' => '01712345678', 'password' => 'secret-pass-1'])->assertUnprocessable();
        $this->postJson('/api/store/auth/login', ['phone' => '01712345678', 'password' => 'brand-new-pass'])->assertOk();
    }

    public function test_reset_marks_the_phone_verified(): void
    {
        [, $account] = $this->register();
        $this->assertFalse($account->isVerified());
        $this->postJson('/api/store/auth/password/forgot', ['phone' => '01712345678'])->assertOk();
        $this->postJson('/api/store/auth/password/reset', ['phone' => '01712345678', 'code' => $this->lastCode(), 'password' => 'brand-new-pass'])->assertOk();
        $this->assertTrue($account->fresh()->isVerified());
    }

    public function test_otp_and_forgot_endpoints_are_rate_limited(): void
    {
        [$token] = $this->register();
        $status = [];
        for ($i = 0; $i < 6; $i++) {
            $status[] = $this->postJson('/api/store/auth/password/forgot', ['phone' => '01800000000'])->status();
        }
        $this->assertSame(429, end($status));
        $this->assertNotEmpty($token);
    }
}
