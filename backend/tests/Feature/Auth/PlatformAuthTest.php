<?php

namespace Tests\Feature\Auth;

use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_login_and_session_for_admin(): void
    {
        $admin = User::factory()->platformAdmin()->create([
            'email' => 'admin@transportpro.test',
            'password' => Hash::make('password'),
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => 'admin@transportpro.test',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonPath('data.mfa_setup_required', false)
            ->assertJsonPath('data.user.id', $admin->id);

        $this->getJson('/api/v1/auth/platform/session')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@transportpro.test');
    }

    public function test_staging_opt_out_skips_mfa_for_a_platform_admin(): void
    {
        $admin = User::factory()->platformAdmin()->create([
            'email' => 'staging-mfa@transportpro.test',
            'password' => Hash::make('password'),
        ]);

        $this->app['env'] = 'staging';
        config(['transport.platform_mfa_required' => false]);

        $this->postJson('/api/v1/auth/platform/login', ['login' => $admin->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', false);

        $this->getJson('/api/v1/platform/companies')->assertOk();
    }

    public function test_local_opt_out_skips_mfa_and_production_still_enforces_it(): void
    {
        $admin = User::factory()->platformAdmin()->create([
            'email' => 'local-mfa@transportpro.test',
            'password' => Hash::make('password'),
        ]);
        $secret = $admin->mfa_secret;
        $confirmed = $admin->mfa_confirmed_at;

        $this->app['env'] = 'local';
        config(['transport.platform_mfa_required' => false]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.mfa_required', false)
            ->assertJsonPath('data.mfa_setup_required', false);

        $this->getJson('/api/v1/auth/platform/session')
            ->assertOk()
            ->assertJsonPath('data.mfa_satisfied', true)
            ->assertJsonPath('data.mfa_setup_required', false);

        $this->getJson('/api/v1/platform/companies')->assertOk();
        $this->assertSame($secret, $admin->fresh()->mfa_secret);
        $this->assertNotNull($admin->fresh()->mfa_confirmed_at);
        $this->assertTrue($confirmed->equalTo($admin->fresh()->mfa_confirmed_at));

        $this->postJson('/api/v1/auth/platform/logout')->assertOk();

        $this->app['env'] = 'production';
        config(['transport.platform_mfa_required' => false]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonPath('data.mfa_setup_required', false);

        $this->getJson('/api/v1/platform/companies')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'mfa_required');
        $this->assertSame($secret, $admin->fresh()->mfa_secret);
    }

    public function test_spa_session_cookie_stays_authenticated_on_the_next_request(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');

        $admin = User::factory()->platformAdmin()->create([
            'email' => 'cookie@transportpro.test',
            'password' => Hash::make('password'),
        ]);

        $headers = [
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/login',
        ];

        $login = $this->withCredentials()
            ->withHeaders($headers)
            ->postJson('/api/v1/auth/platform/login', [
                'login' => $admin->email,
                'password' => 'password',
            ]);

        $login->assertOk();

        $cookieName = (string) config('session.cookie');
        $sessionCookie = $login->getCookie($cookieName);
        $this->assertNotNull($sessionCookie);

        // Drop the in-memory copy so the next request has to load the cookie's database row.
        $this->app['session']->driver()->flush();

        $this->withCredentials()
            ->withCookie($cookieName, (string) $sessionCookie->getValue())
            ->withHeaders($headers)
            ->getJson('/api/v1/auth/platform/session')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'cookie@transportpro.test');
    }

    public function test_session_cookie_without_a_stateful_origin_is_rejected(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');

        $admin = User::factory()->platformAdmin()->create([
            'email' => 'cookie-origin@transportpro.test',
            'password' => Hash::make('password'),
        ]);

        $headers = [
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/login',
        ];

        $login = $this->withCredentials()
            ->withHeaders($headers)
            ->postJson('/api/v1/auth/platform/login', [
                'login' => $admin->email,
                'password' => 'password',
            ]);

        $login->assertOk();

        $cookieName = (string) config('session.cookie');
        $sessionCookie = $login->getCookie($cookieName);
        $this->assertNotNull($sessionCookie);

        $this->app['session']->driver()->flush();
        $this->app['auth']->forgetGuards();
        // withHeaders() persists for later requests. Drop it so this call has no Origin or Referer.
        $this->flushHeaders();

        $this->withCredentials()
            ->withCookie($cookieName, (string) $sessionCookie->getValue())
            ->getJson('/api/v1/auth/platform/session')
            ->assertUnauthorized();

        $this->app['auth']->forgetGuards();

        $this->withCredentials()
            ->withCookie($cookieName, (string) $sessionCookie->getValue())
            ->withHeaders($headers)
            ->getJson('/api/v1/auth/platform/session')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'cookie-origin@transportpro.test');
    }

    public function test_non_platform_user_cannot_use_platform_login(): void
    {
        User::factory()->create([
            'email' => 'owner@example.com',
            'password' => Hash::make('password'),
            'is_platform_admin' => false,
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => 'owner@example.com',
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_platform_mfa_challenge_and_verify_flow(): void
    {
        $secret = Totp::generateSecret();

        $admin = User::factory()->platformAdmin()->create([
            'email' => 'mfa@transportpro.test',
            'password' => Hash::make('password'),
            'mfa_secret' => $secret,
            'mfa_confirmed_at' => now(),
            'platform_role' => PlatformRole::SuperAdmin,
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.mfa_required', true);

        $this->getJson('/api/v1/platform/companies')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'mfa_required');

        $this->postJson('/api/v1/auth/platform/mfa/verify', [
            'code' => Totp::at($secret, (int) floor(time() / 30)),
        ])->assertOk()->assertJsonPath('data.mfa_satisfied', true);

        $this->getJson('/api/v1/platform/companies')->assertOk();
    }

    public function test_platform_logout_clears_session(): void
    {
        $admin = User::factory()->platformAdmin()->create([
            'password' => Hash::make('password'),
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertOk();

        $this->postJson('/api/v1/auth/platform/logout')
            ->assertOk()
            ->assertJsonPath('data.logged_out', true);

        $this->flushSession();

        $this->getJson('/api/v1/auth/platform/session')->assertUnauthorized();
    }
}
