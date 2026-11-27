<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterAndPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_self_registration_creates_owner_membership(): void
    {
        $response = $this->postJson('/api/v1/auth/register-company', [
            'company_name' => 'New Fleet Co',
            'company_code' => 'new_fleet_co',
            'owner_name' => 'Ramesh Patel',
            'owner_email' => 'ramesh@example.com',
            'owner_mobile' => '9111222333',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
            'locale' => 'gu',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.company.code', 'NEW_FLEET_CO')
            ->assertJsonPath('data.membership.role', 'owner');

        $this->assertDatabaseHas('users', ['email' => 'ramesh@example.com', 'locale' => 'gu']);
        $this->assertDatabaseHas('companies', ['code' => 'NEW_FLEET_CO']);
    }

    public function test_password_reset_flow_with_debug_token(): void
    {
        config(['app.debug' => true]);

        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'password' => Hash::make('old-password'),
        ]);

        $forgot = $this->postJson('/api/v1/auth/password/forgot', [
            'login' => 'reset@example.com',
        ])->assertOk();

        $token = $forgot->json('meta.debug_reset_token');
        $this->assertNotEmpty($token);

        $this->postJson('/api/v1/auth/password/reset', [
            'login' => 'reset@example.com',
            'token' => $token,
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
        ])->assertOk();

        $this->assertTrue(Hash::check('Password1!', $user->fresh()->password));
        $this->assertDatabaseMissing('login_password_reset_tokens', [
            'identifier' => 'reset@example.com',
        ]);
    }

    public function test_preferences_update_persists_locale_and_theme(): void
    {
        $user = User::factory()->create();

        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $user->email,
            'password' => 'password',
            'device_uuid' => 'pref-device',
        ])->assertOk();

        $this->withToken($login->json('data.token'))
            ->patchJson('/api/v1/me/preferences', [
                'locale' => 'hi',
                'preferred_theme' => 'dark',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.locale', 'hi')
            ->assertJsonPath('data.user.preferred_theme', 'dark');
    }
}
