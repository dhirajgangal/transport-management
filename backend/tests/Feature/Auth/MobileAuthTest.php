<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class MobileAuthTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_mobile_login_with_email_returns_bearer_token_and_memberships(): void
    {
        $tenant = $this->createTenantWithRoles('MOB');

        $response = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $tenant['owner']->email,
            'password' => 'password',
            'device_uuid' => 'device-owner-1',
            'device_name' => 'Pixel',
            'platform' => 'android',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['token', 'user', 'memberships', 'device']]);

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_mobile_login_accepts_mobile_number(): void
    {
        $user = User::factory()->create([
            'mobile' => '9123456780',
            'password' => Hash::make('password'),
        ]);

        $this->postJson('/api/v1/auth/mobile/login', [
            'login' => '9123456780',
            'password' => 'password',
            'device_uuid' => 'device-mobile-login',
        ])->assertOk()->assertJsonPath('data.user.id', $user->id);
    }

    public function test_mobile_logout_revokes_current_token(): void
    {
        $tenant = $this->createTenantWithRoles('OUT');

        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $tenant['owner']->email,
            'password' => 'password',
            'device_uuid' => 'device-logout',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->assertSame(1, $tenant['owner']->tokens()->count());

        $this->withToken($token)
            ->postJson('/api/v1/auth/mobile/logout')
            ->assertOk()
            ->assertJsonPath('data.logged_out', true);

        $this->assertSame(0, $tenant['owner']->fresh()->tokens()->count());

        $this->flushHeaders();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_device_revocation_invalidates_selected_token(): void
    {
        $tenant = $this->createTenantWithRoles('REV');

        $first = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $tenant['owner']->email,
            'password' => 'password',
            'device_uuid' => 'device-a',
        ])->assertOk();

        $second = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $tenant['owner']->email,
            'password' => 'password',
            'device_uuid' => 'device-b',
        ])->assertOk();

        $tokenA = $first->json('data.token');
        $tokenB = $second->json('data.token');
        $deviceAId = $first->json('data.device.id');

        $this->withToken($tokenB)
            ->deleteJson('/api/v1/auth/mobile/devices/'.$deviceAId)
            ->assertOk();

        $this->withToken($tokenA)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken($tokenB)->getJson('/api/v1/me')->assertOk();
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        RateLimiter::clear('mobile-login:bad@example.com|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/mobile/login', [
                'login' => 'bad@example.com',
                'password' => 'wrong',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/mobile/login', [
            'login' => 'bad@example.com',
            'password' => 'wrong',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['login']);
    }
}
