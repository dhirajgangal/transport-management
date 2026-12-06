<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\Platform\Services\PlatformUserService;
use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** C3.3: role changes, MFA recovery codes, step-up, MFA reset and the platform password rule. */
class PlatformRecoveryAndRolesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password-1234';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
    }

    public function test_enrolment_shows_ten_codes_once_and_stores_only_hashes(): void
    {
        $user = User::factory()->platformAdmin()->withoutMfa()->create(['password' => Hash::make(self::PASSWORD)]);
        $this->login($user);
        $this->getJson('/api/v1/auth/platform/mfa/recovery-codes')->assertForbidden();
        $codes = $this->enrol();

        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^([A-HJKMNP-TV-Z2-9]{4}-){3}[A-HJKMNP-TV-Z2-9]{4}$/', $code);
        }
        $stored = (string) json_encode([DB::table('platform_recovery_codes')->get(), DB::table('audit_events')->get()]);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $stored);
            $this->assertStringNotContainsString(str_replace('-', '', $code), $stored);
        }
        $status = $this->getJson('/api/v1/auth/platform/mfa/recovery-codes')->assertOk()->assertJsonPath('data.remaining', 10);
        $this->assertStringNotContainsString($codes[0], (string) $status->getContent());
    }

    public function test_a_recovery_code_passes_mfa_exactly_once(): void
    {
        $user = $this->operator(PlatformRole::SuperAdmin, mfa: false);
        $this->login($user);
        $codes = $this->enrol();

        $this->login($user);
        $this->getJson('/api/v1/platform/companies')->assertForbidden()->assertJsonPath('error.code', 'mfa_required');
        $this->recover('WRONG-CODE')->assertStatus(422)->assertJsonPath('error.code', 'recovery_code_invalid');
        $this->recover(strtolower(str_replace('-', ' ', $codes[0])))->assertOk()->assertJsonPath('data.remaining', 9);
        $this->getJson('/api/v1/platform/companies')->assertOk();

        $this->login($user);
        $this->recover($codes[0])->assertStatus(422);
        $this->getJson('/api/v1/platform/companies')->assertForbidden();
        $this->assertSame(1, AuditEvent::query()->where('action', 'auth.platform.mfa_recovery_used')->count());
        $this->assertSame(2, AuditEvent::query()->where('action', 'auth.platform.mfa_recovery_failed')->count());
    }

    public function test_recovery_codes_cannot_replace_the_password_or_work_signed_out(): void
    {
        $this->recover('AAAA-AAAA-AAAA-AAAA')->assertUnauthorized();
    }

    public function test_regeneration_needs_mfa_password_and_authenticator_code(): void
    {
        $user = $this->operator(PlatformRole::Support, mfa: false);
        $this->login($user);
        $old = $this->enrol();
        $regenerate = fn (string $password, string $code): TestResponse => $this->postJson('/api/v1/auth/platform/mfa/recovery-codes', ['password' => $password, 'code' => $code]);

        $regenerate('not-the-password', $this->totp($user))->assertStatus(422)->assertJsonPath('error.code', 'reauthentication_failed');
        $regenerate(self::PASSWORD, '000000x')->assertStatus(422);
        // A recovery code is not accepted for regeneration.
        $regenerate(self::PASSWORD, $old[1])->assertStatus(422);
        $this->assertSame(3, AuditEvent::query()->where('action', 'auth.platform.reauthentication_failed')->count());
        $new = $regenerate(self::PASSWORD, $this->totp($user))->assertOk()->json('data.recovery_codes');
        $this->assertCount(10, $new);
        $this->assertSame([], array_intersect($old, $new));

        $this->login($user);
        $regenerate(self::PASSWORD, $this->totp($user))->assertForbidden();
        $this->recover($old[2])->assertStatus(422);
        $this->recover($new[0])->assertOk();
    }

    public function test_replacing_an_authenticator_needs_step_up_and_keeps_the_old_one_until_confirmed(): void
    {
        $user = $this->operator(PlatformRole::SuperAdmin, mfa: false);
        $this->login($user);
        $codes = $this->enrol();
        $original = $user->refresh()->mfa_secret;

        $this->postJson('/api/v1/auth/platform/mfa/setup')->assertStatus(422);
        $this->postJson('/api/v1/auth/platform/mfa/setup', ['password' => 'wrong', 'code' => $codes[0]])->assertStatus(422);
        $pending = $this->postJson('/api/v1/auth/platform/mfa/setup', ['password' => self::PASSWORD, 'code' => $codes[0]])->assertOk()->json('data.secret');
        $this->assertSame($original, $user->refresh()->mfa_secret);
        $this->assertTrue($user->hasMfaEnabled());
        $this->getJson('/api/v1/platform/companies')->assertOk();

        $new = $this->postJson('/api/v1/auth/platform/mfa/confirm', ['code' => Totp::at($pending, (int) floor(time() / 30))])->assertOk()->json('data.recovery_codes');
        $this->assertSame($pending, $user->refresh()->mfa_secret);
        $this->assertNull($user->mfa_pending_secret);
        $this->login($user);
        $this->recover($codes[1])->assertStatus(422);
        $this->recover($new[0])->assertOk();
    }

    public function test_role_changes_protect_own_account_and_the_last_super_admin(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin);
        $other = $this->operator(PlatformRole::SuperAdmin);
        $this->signIn($admin);

        $this->patchJson("/api/v1/platform/users/{$admin->id}/role", ['platform_role' => 'support'])->assertStatus(409)->assertJsonPath('error.code', 'cannot_change_own_role');
        $this->patchJson("/api/v1/platform/users/{$other->id}/role", ['platform_role' => 'billing'])->assertStatus(422);
        $this->patchJson("/api/v1/platform/users/{$other->id}/role", ['platform_role' => 'support'])->assertOk()->assertJsonPath('data.user.platform_role', 'support');
        $this->assertEquals(['from' => 'super_admin', 'to' => 'support'], AuditEvent::query()->where('action', 'platform.user.role_changed')->firstOrFail()->meta);

        // The demoted operator may only read, and cannot reach platform access management.
        $this->signIn($other);
        $this->getJson('/api/v1/platform/companies')->assertOk();
        $this->postJson('/api/v1/platform/saas/features', [])->assertForbidden()->assertJsonPath('error.code', 'platform_role_forbidden');
        $this->patchJson("/api/v1/platform/users/{$admin->id}/role", ['platform_role' => 'support'])->assertForbidden();
        $this->postJson("/api/v1/platform/users/{$admin->id}/mfa/reset", ['password' => self::PASSWORD, 'code' => $this->totp($other)])->assertForbidden();
        $this->getJson('/api/v1/platform/roles')->assertForbidden();

        // An actor who lost the role after passing middleware is refused under the lock.
        try {
            app(PlatformUserService::class)->changeRole($admin, PlatformRole::Support, $other->refresh());
            $this->fail('A demoted actor changed a role.');
        } catch (PlatformException $exception) {
            $this->assertSame('platform_role_forbidden', $exception->errorCode);
        }
        $this->assertSame(PlatformRole::SuperAdmin, $admin->refresh()->platform_role);
    }

    public function test_the_role_table_matches_what_the_server_enforces(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin);
        $this->signIn($admin);
        $matrix = collect($this->getJson('/api/v1/platform/roles')->assertOk()->json('data.capabilities'))->keyBy('code');

        $this->signIn($this->operator(PlatformRole::Support));
        $probes = ['companies' => '/companies', 'subscriptions_billing' => '/saas/plans', 'audit_log' => '/audit-events', 'platform_access' => '/users'];
        foreach ($probes as $code => $path) {
            $access = $matrix[$code]['access']['support'];
            $this->getJson('/api/v1/platform'.$path)->assertStatus($access === 'denied' ? 403 : 200);
        }
        foreach (['/companies', '/saas/plans', '/invitations'] as $path) {
            $this->postJson('/api/v1/platform'.$path, [])->assertForbidden();
        }
        $this->assertSame('denied', $matrix['tenant_financials']['access']['super_admin']);
    }

    public function test_mfa_reset_needs_step_up_by_another_super_admin_and_ends_all_access(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin);
        $target = $this->operator(PlatformRole::Support, mfa: false);
        $this->login($target);
        $codes = $this->enrol();
        $target->createToken('mobile');
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $target->id, 'payload' => base64_encode(serialize([])), 'last_activity' => now()->getTimestamp()]);
        $this->signIn($admin);
        $reset = fn (int $id, string $password, string $code): TestResponse => $this->postJson("/api/v1/platform/users/{$id}/mfa/reset", ['password' => $password, 'code' => $code]);

        $this->postJson("/api/v1/platform/users/{$target->id}/mfa/reset")->assertStatus(422);
        $reset($target->id, 'wrong', $this->totp($admin))->assertStatus(422)->assertJsonPath('error.code', 'reauthentication_failed');
        $reset($target->id, self::PASSWORD, '12345')->assertStatus(422);
        $this->assertTrue($target->refresh()->hasMfaEnabled());
        $reset($admin->id, self::PASSWORD, $this->totp($admin))->assertStatus(409)->assertJsonPath('error.code', 'cannot_reset_own_mfa');
        $this->travel(2)->minutes();
        $reset($target->id, self::PASSWORD, $this->totp($admin))->assertOk()->assertJsonPath('data.user.mfa_enabled', false);

        $this->assertNull($target->refresh()->mfa_secret);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertSame(0, $target->tokens()->count());
        $this->assertSame(0, DB::table('platform_recovery_codes')->where('user_id', $target->id)->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'platform.user.mfa_reset')->count());

        $this->login($target);
        $this->recover($codes[0])->assertStatus(422)->assertJsonPath('error.code', 'mfa_not_enabled');
        $this->getJson('/api/v1/platform/companies')->assertForbidden()->assertJsonPath('error.code', 'mfa_setup_required');
    }

    public function test_platform_passwords_need_twelve_characters_and_a_verified_session(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin);
        $change = fn (string $new, string $current = self::PASSWORD): TestResponse => $this->postJson('/api/v1/me/password', ['current_password' => $current, 'password' => $new, 'password_confirmation' => $new]);

        // Behave like the Super Admin browser: a stateful origin and the session cookie.
        $this->withCredentials()->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/profile']);
        $cookie = (string) config('session.cookie');
        $login = $this->postJson('/api/v1/auth/platform/login', ['login' => $admin->email, 'password' => self::PASSWORD])->assertOk();
        $this->withCookie($cookie, (string) $login->getCookie($cookie)?->getValue());
        $change('Long-enough-12')->assertForbidden()->assertJsonPath('error.code', 'mfa_required');
        $this->passPlatformMfa($admin);
        DB::table('sessions')->insert(['id' => 'elsewhere', 'user_id' => $admin->id, 'payload' => base64_encode(serialize([])), 'last_activity' => now()->getTimestamp()]);
        $change('Eleven-char')->assertStatus(422);
        $change('Twelve-chars')->assertOk();
        $this->assertSame(0, DB::table('sessions')->where('id', 'elsewhere')->count());
        $this->assertTrue(Hash::check('Twelve-chars', (string) $admin->refresh()->password));

        // A wrong authenticator code is audited.
        $wrong = $this->totp($admin) === '000000' ? '111111' : '000000';
        $this->postJson('/api/v1/auth/platform/mfa/verify', ['code' => $wrong])->assertStatus(422);
        $this->assertSame(1, AuditEvent::query()->where('action', 'auth.platform.mfa_failed')->count());

        // The emailed reset path enforces the same minimum for platform accounts.
        DB::table('login_password_reset_tokens')->insert(['identifier' => $admin->email, 'token' => Hash::make('reset-token'), 'created_at' => now()]);
        $reset = fn (string $new): TestResponse => $this->postJson('/api/v1/auth/password/reset', ['login' => $admin->email, 'token' => 'reset-token', 'password' => $new, 'password_confirmation' => $new]);
        $reset('Eleven-char')->assertStatus(422);
        $reset('Another-12ch')->assertOk();

        // Tenant accounts keep their own rule.
        $this->flushHeaders();
        $this->flushSession();
        $tenant = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        $this->actingAs($tenant, 'sanctum');
        $change('Eight-ch')->assertOk();
    }

    public function test_setup_discards_earlier_secrets_and_needs_six_digits(): void
    {
        $exposed = Totp::generateSecret();
        $user = User::factory()->platformAdmin()->withoutMfa()->create(['password' => Hash::make(self::PASSWORD), 'mfa_secret' => $exposed]);
        $this->login($user);
        $first = $this->postJson('/api/v1/auth/platform/mfa/setup')->assertOk()->json('data.secret');
        $this->assertNull($user->refresh()->mfa_secret);
        $second = $this->postJson('/api/v1/auth/platform/mfa/setup')->assertOk()->json('data.secret');
        $this->assertNotSame($first, $second);

        foreach (['12345', '1234567', 'abcdef'] as $bad) {
            $this->postJson('/api/v1/auth/platform/mfa/confirm', ['code' => $bad])->assertStatus(422)->assertJsonPath('errors.code.0', 'Enter the 6-digit code.');
        }
        foreach ([$exposed, $first] as $old) {
            $this->postJson('/api/v1/auth/platform/mfa/confirm', ['code' => Totp::at($old, (int) floor(time() / 30))])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/platform/mfa/confirm', ['code' => Totp::at($second, (int) floor(time() / 30))])->assertOk();
        $this->assertSame($second, $user->refresh()->mfa_secret);
    }

    public function test_a_pending_migration_is_reported_clearly_without_sql(): void
    {
        Route::get('/api/v1/schema-probe', fn () => DB::select('select no_such_column from users'));

        $log = Log::spy();

        $response = $this->getJson('/api/v1/schema-probe')->assertStatus(503)->assertJsonPath('error.code', 'database_not_migrated');
        $this->assertStringNotContainsString('no_such_column', (string) $response->getContent());
        $log->shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $message === 'Database query failed'
            && str_ends_with($context['database'], '/'.DB::connection()->getDatabaseName())
            && ! str_contains((string) json_encode($context), 'select'))->once();
    }

    private function operator(PlatformRole $role, bool $mfa = true): User
    {
        $factory = User::factory()->platformAdmin();

        return ($mfa ? $factory : $factory->withoutMfa())->create(['password' => Hash::make(self::PASSWORD), 'platform_role' => $role]);
    }

    private function login(User $user): void
    {
        $this->postJson('/api/v1/auth/platform/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk();
    }

    private function signIn(User $user): void
    {
        $this->login($user);
        $this->passPlatformMfa($user);
    }

    /**
     * @return list<string>
     */
    private function enrol(): array
    {
        $secret = $this->postJson('/api/v1/auth/platform/mfa/setup')->assertOk()->json('data.secret');

        return $this->postJson('/api/v1/auth/platform/mfa/confirm', ['code' => Totp::at($secret, (int) floor(time() / 30))])
            ->assertOk()->json('data.recovery_codes');
    }

    private function totp(User $user): string
    {
        return Totp::at((string) $user->fresh()?->mfa_secret, (int) floor(time() / 30));
    }

    private function recover(string $code): TestResponse
    {
        return $this->postJson('/api/v1/auth/platform/mfa/recovery', ['recovery_code' => $code]);
    }
}
