<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\StoreAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class StoreAccountApiTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    public function test_register_login_me_and_logout(): void
    {
        [$token, $customer] = $this->registerCustomer('+880 1712-345678');

        $this->assertSame('01712345678', $customer->phone);                  // stored in the one canonical form
        $this->assertNotSame('secret-pass-1', $customer->getRawOriginal('password'));

        $this->withToken($token)->getJson('/api/store/me')->assertOk()->assertJsonPath('phone', '01712345678');

        $login = $this->postJson('/api/store/auth/login', ['phone' => '01712345678', 'password' => 'secret-pass-1'])->assertOk();
        $this->withToken($login->json('token'))->postJson('/api/store/auth/logout')->assertOk();
        $this->assertSame(1, $customer->tokens()->count());                  // only the login token was revoked
    }

    public function test_bad_logins_and_registrations_are_refused(): void
    {
        $this->registerCustomer();

        $this->postJson('/api/store/auth/login', ['phone' => '01712345678', 'password' => 'wrong-pass'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/store/auth/login', ['phone' => '01999999999', 'password' => 'secret-pass-1'])->assertUnprocessable();
        $this->postJson('/api/store/auth/register', ['name' => 'X', 'phone' => '01712345678', 'password' => 'secret-pass-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/store/auth/register', ['name' => 'X', 'phone' => '12345', 'password' => 'secret-pass-1'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/store/auth/register', ['name' => 'X', 'phone' => '01812345678', 'password' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame(1, StoreAccount::count());
    }

    public function test_signing_up_never_attaches_to_a_shop_customer_before_the_phone_is_verified(): void
    {
        $shop = Customer::create(['name' => 'Karim (shop)', 'phone' => '01812345678', 'address' => 'Secret street 1']);

        $res = $this->postJson('/api/store/auth/register', ['name' => 'Someone Else', 'phone' => '01812345678', 'password' => 'secret-pass-1'])->assertCreated();
        $token = $res->json('token');
        $account = StoreAccount::findOrFail($res->json('customer.id'));

        $this->assertSame(1, Customer::count());                       // no shop customer was created or touched
        $this->assertSame('Karim (shop)', $shop->fresh()->name);
        $this->assertNull($account->customer_id);                      // not linked
        $this->assertFalse($res->json('customer.phone_verified'));
        $this->as($token)->getJson('/api/store/me/history')->assertOk()->assertJsonPath('linked', false);
        $this->as($token)->getJson('/api/store/me')->assertJsonMissingPath('address');
        $this->as($token)->getJson('/api/store/addresses')->assertOk()->assertExactJson([]);
    }

    public function test_customer_endpoints_need_a_customer_login(): void
    {
        foreach (['me', 'addresses', 'orders'] as $path) {
            $this->getJson("/api/store/$path")->assertUnauthorized();
        }
    }

    public function test_a_missing_login_is_a_401_even_without_an_accept_header(): void
    {
        $this->get('/api/prescriptions/1/file')->assertUnauthorized();      // e.g. an <img> tag
        $this->withHeader('Authorization', 'Bearer not-a-real-token')->get('/api/store/me')->assertUnauthorized();
    }

    public function test_a_customer_token_cannot_reach_the_admin_api(): void
    {
        [$token] = $this->registerCustomer();

        foreach (['/api/medicines', '/api/customers', '/api/sales', '/api/online-orders', '/api/prescriptions', '/api/settings/business', '/api/user'] as $url) {
            $this->withToken($token)->getJson($url)->assertForbidden();
        }
    }

    public function test_a_staff_login_cannot_use_customer_endpoints(): void
    {
        // a staff token...
        $staff = $this->staff('Admin');
        $this->withToken($staff->createToken('t')->plainTextToken)->getJson('/api/store/me')->assertUnauthorized();

        // ...and a staff browser session
        $this->actingAs($staff)->getJson('/api/store/me')->assertForbidden();
        $this->actingAs($staff)->getJson('/api/store/orders')->assertForbidden();
    }

    public function test_addresses_can_be_added_changed_and_removed_and_belong_to_one_customer(): void
    {
        [$token] = $this->registerCustomer();
        [$other] = $this->registerCustomer('01912345678', 'Other');
        $api = fn () => $this->as($token);

        $first = $api()->postJson('/api/store/addresses', $this->address(['label' => 'Home']))->assertCreated()->json();
        $second = $api()->postJson('/api/store/addresses', $this->address(['label' => 'Office', 'address_line' => 'Gulshan 1']))->assertCreated()->json();
        $this->assertTrue($first['is_default']);
        $this->assertFalse($second['is_default']);

        $api()->putJson("/api/store/addresses/{$second['id']}", $this->address(['label' => 'Office', 'is_default' => true]))->assertOk();
        $list = $api()->getJson('/api/store/addresses')->json();
        $this->assertSame([$second['id'], $first['id']], array_column($list, 'id'));
        $this->assertSame([true, false], array_column($list, 'is_default'));

        $this->as($other)->putJson("/api/store/addresses/{$first['id']}", $this->address())->assertNotFound();
        $this->as($other)->deleteJson("/api/store/addresses/{$first['id']}")->assertNotFound();

        $api()->deleteJson("/api/store/addresses/{$second['id']}")->assertNoContent();
        $this->assertTrue($api()->getJson('/api/store/addresses')->json('0.is_default'));   // a default is always kept

        $api()->postJson('/api/store/addresses', $this->address(['recipient_phone' => '123']))->assertUnprocessable();
    }
}
