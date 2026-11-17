<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_can_login_and_fetch_profile(): void
    {
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole('Admin');

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.email', 'admin@example.com')
            ->assertJsonPath('user.roles.0', 'Admin');

        $token = $response->json('token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('email', 'admin@example.com')
            ->assertJsonPath('roles.0', 'Admin');
    }

    public function test_stateful_admin_login_uses_session_authentication(): void
    {
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);

        User::factory()->create([
            'name' => 'SPA Admin',
            'email' => 'spa-admin@example.com',
            'password' => Hash::make('password123'),
        ])->assignRole('Admin');

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/auth/login', [
                'email' => 'spa-admin@example.com',
                'password' => 'password123',
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'spa-admin@example.com')
            ->assertJsonMissingPath('token')
            ->assertCookie(config('session.cookie'));
    }

    public function test_spa_login_profile_and_logout_flow(): void
    {
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);

        User::factory()->create([
            'name' => 'SPA Admin',
            'email' => 'spa-flow@example.com',
            'password' => Hash::make('password123'),
        ])->assignRole('Admin');

        $origin = 'http://localhost:3000';
        $referer = 'http://localhost:3000/login';

        $this->withHeaders([
            'Origin' => $origin,
            'Referer' => $referer,
        ])->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertStatus(204);

        $this->withHeaders([
            'Origin' => $origin,
            'Referer' => $referer,
        ])->postJson('/api/auth/login', [
            'email' => 'spa-flow@example.com',
            'password' => 'password123',
        ])->assertOk()
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'spa-flow@example.com')
            ->assertJsonMissingPath('token');

        $this->withHeaders([
            'Origin' => $origin,
            'Referer' => $referer,
        ])->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'spa-flow@example.com');

        $this->withHeaders([
            'Origin' => $origin,
            'Referer' => $referer,
        ])->postJson('/api/auth/logout')
            ->assertOk()
            ->assertStatus(200);

        $this->assertGuest('web');

        Auth::forgetGuards();

        $this->withHeaders([
            'Origin' => $origin,
            'Referer' => $referer,
        ])->getJson('/api/user')
            ->assertUnauthorized()
            ->assertStatus(401);
    }
}
