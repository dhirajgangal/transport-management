<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Exceptions\PlatformException;
use App\Domain\Platform\Mail\PlatformInvitationMail;
use App\Domain\Platform\Models\PlatformInvitation;
use App\Domain\Platform\Services\PlatformSessionDirectory;
use App\Domain\Platform\Services\PlatformUserService;
use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** C3.2: platform users, invitations, sessions and mandatory MFA. */
class PlatformUsersTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password1!';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // No random garbage collection: it would delete the deliberately stale row.
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
    }

    public function test_support_and_unauthenticated_callers_cannot_read_or_change_platform_users(): void
    {
        $this->getJson('/api/v1/platform/users')->assertUnauthorized();
        $other = $this->operator(PlatformRole::SuperAdmin);
        $this->signIn($this->operator(PlatformRole::Support));

        foreach ([
            ['GET', '/users'], ['GET', '/sessions'], ['GET', '/invitations'],
            ['POST', "/users/{$other->id}/deactivate"], ['POST', "/users/{$other->id}/activate"],
            ['POST', "/users/{$other->id}/sessions/revoke"],
            ['POST', "/users/{$other->id}/sessions/".str_repeat('a', 64).'/revoke'],
            ['POST', '/invitations'], ['POST', '/invitations/1/resend'], ['POST', '/invitations/1/revoke'],
        ] as [$method, $path]) {
            $this->json($method, '/api/v1/platform'.$path)->assertForbidden()->assertJsonPath('error.code', 'platform_role_forbidden');
        }

        $this->assertSame('active', $other->refresh()->status);
        $this->assertSame(0, PlatformInvitation::query()->count());
        Mail::assertNothingSent();
    }

    public function test_listing_shows_only_platform_accounts_without_secrets(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin, ['name' => 'Asha Admin']);
        $this->operator(PlatformRole::Support, ['name' => 'Sunil Support', 'status' => 'inactive']);
        User::factory()->create(['name' => 'Tenant Owner']);
        $this->signIn($admin);

        $all = $this->getJson('/api/v1/platform/users')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertSame(['Asha Admin', 'Sunil Support'], array_column($all->json('data.users'), 'name'));
        $this->assertArrayNotHasKey('mfa_secret', $all->json('data.users.0'));
        $this->getJson('/api/v1/platform/users?status=inactive&role=support&search=sunil')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_invitation_stores_only_a_hash_and_works_once(): void
    {
        $this->signIn($this->operator(PlatformRole::SuperAdmin));
        $response = $this->postJson('/api/v1/platform/invitations', ['name' => 'New Person', 'email' => 'New.Person@Example.test', 'platform_role' => 'support'])
            ->assertCreated()
            ->assertJsonPath('data.invitation.state', 'pending')
            ->assertJsonPath('data.delivery.real_delivery', false);
        $token = $this->sentToken();
        $invitation = PlatformInvitation::query()->firstOrFail();

        $this->assertSame('new.person@example.test', $invitation->email);
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertEqualsWithDelta(now()->addHours(72)->getTimestamp(), $invitation->expires_at->getTimestamp(), 5);
        $stored = json_encode([DB::table('platform_invitations')->get(), DB::table('audit_events')->get()]);
        $this->assertStringNotContainsString($token, (string) $stored);
        $this->assertStringNotContainsString($token, (string) $response->getContent());
        $this->assertStringNotContainsString($invitation->token_hash, (string) $response->getContent());

        $this->postJson('/api/v1/auth/platform/invitations/inspect', ['token' => $token])->assertOk()->assertJsonPath('data.invitation.platform_role', 'support');
        $this->postJson('/api/v1/auth/platform/invitations/accept', ['token' => $token, 'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422);
        $body = ['token' => $token, 'password' => 'A-new-password-1', 'password_confirmation' => 'A-new-password-1'];
        $this->postJson('/api/v1/auth/platform/invitations/accept', $body)->assertCreated()->assertJsonPath('data.mfa_setup_required', true);
        $this->postJson('/api/v1/auth/platform/invitations/accept', $body)->assertStatus(410)->assertJsonPath('error.code', 'invitation_used');

        $user = User::query()->where('email', 'new.person@example.test')->firstOrFail();
        $this->assertTrue($user->is_platform_admin);
        $this->assertSame(PlatformRole::Support, $user->platform_role);
        $this->assertFalse($user->hasMfaEnabled());
        $this->assertTrue(Hash::check('A-new-password-1', (string) $user->password));
        $this->assertSame(1, AuditEvent::query()->where('action', 'platform.invitation.accepted')->count());
    }

    public function test_expired_revoked_replaced_and_unknown_tokens_are_refused(): void
    {
        $this->signIn($this->operator(PlatformRole::SuperAdmin));
        $first = $this->invite('one@example.test');
        $id = PlatformInvitation::query()->firstOrFail()->id;
        $this->postJson('/api/v1/platform/invitations', ['name' => 'Again', 'email' => 'one@example.test', 'platform_role' => 'support'])
            ->assertStatus(409)->assertJsonPath('error.code', 'invitation_pending');

        $this->travel(72)->hours();
        $this->assertRefused($first, 410, 'invitation_expired');
        $this->travelBack();

        $this->postJson("/api/v1/platform/invitations/{$id}/resend")->assertOk();
        $second = $this->sentToken();
        $this->assertNotSame($first, $second);
        $this->assertRefused($first, 404, 'invitation_invalid');

        $this->postJson("/api/v1/platform/invitations/{$id}/revoke")->assertOk()->assertJsonPath('data.invitation.state', 'revoked');
        $this->assertRefused($second, 410, 'invitation_revoked');
        $this->postJson("/api/v1/platform/invitations/{$id}/resend")->assertStatus(409)->assertJsonPath('error.code', 'invitation_closed');
        $this->assertRefused(str_repeat('x', 64), 404, 'invitation_invalid');
        $this->assertSame(0, User::query()->where('email', 'one@example.test')->count());

        // A closed invitation frees the address for a new one.
        $this->invite('one@example.test');
    }

    public function test_existing_accounts_and_undeliverable_mail_create_nothing(): void
    {
        $this->signIn($this->operator(PlatformRole::SuperAdmin));
        $tenant = User::factory()->create(['email' => 'owner@example.test']);
        $body = ['name' => 'Owner', 'email' => 'owner@example.test', 'platform_role' => 'support'];
        $this->postJson('/api/v1/platform/invitations', $body)->assertStatus(409)->assertJsonPath('error.code', 'email_in_use');
        $this->assertFalse($tenant->refresh()->is_platform_admin);

        // Outside local and testing, a log mailer would write the token to a file: refuse.
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        $this->postJson('/api/v1/platform/invitations', ['name' => 'P', 'email' => 'p@example.test', 'platform_role' => 'support'])
            ->assertStatus(503)->assertJsonPath('error.code', 'mail_delivery_unavailable');
        $this->app['env'] = 'testing';

        Mail::shouldReceive('to')->andThrow(new RuntimeException('transport down'));
        $this->postJson('/api/v1/platform/invitations', ['name' => 'Q', 'email' => 'q@example.test', 'platform_role' => 'support'])
            ->assertStatus(502)->assertJsonPath('error.code', 'mail_delivery_failed');
        $this->assertSame(0, PlatformInvitation::query()->count());
    }

    public function test_deactivation_ends_access_and_protects_self_and_the_last_super_admin(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin);
        $other = $this->operator(PlatformRole::SuperAdmin);
        $this->sessionRow('other-session', $other);
        $other->createToken('mobile');
        $this->signIn($admin);

        $this->postJson("/api/v1/platform/users/{$admin->id}/deactivate")->assertStatus(409)->assertJsonPath('error.code', 'cannot_deactivate_self');
        $this->postJson("/api/v1/platform/users/{$other->id}/deactivate")->assertOk()->assertJsonPath('data.user.status', 'inactive');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $other->id)->count());
        $this->assertSame(0, $other->tokens()->count());
        $this->postJson('/api/v1/auth/platform/login', ['login' => $other->email, 'password' => self::PASSWORD])->assertForbidden();

        $this->signIn($admin);
        $this->postJson("/api/v1/platform/users/{$other->id}/activate")->assertOk()->assertJsonPath('data.user.status', 'active');
        $this->postJson('/api/v1/platform/users/'.User::factory()->create()->id.'/deactivate')->assertNotFound();
    }

    public function test_the_service_refuses_to_remove_the_last_active_super_admin(): void
    {
        $last = $this->operator(PlatformRole::SuperAdmin);
        $gone = $this->operator(PlatformRole::SuperAdmin, ['status' => 'inactive']);

        // The actor was deactivated after their request passed middleware: refused under the lock.
        $this->expectExceptionObject(new PlatformException('Only an active super admin can manage platform users.', 'platform_role_forbidden', 403));
        app(PlatformUserService::class)->deactivate($last, $gone);
    }

    public function test_sessions_are_listed_by_hash_and_can_be_revoked(): void
    {
        $admin = $this->operator(PlatformRole::SuperAdmin);
        $support = $this->operator(PlatformRole::Support);
        $this->sessionRow('support-one', $support);
        $this->sessionRow('support-two', $support);
        $this->sessionRow('tenant', User::factory()->create());
        $this->sessionRow('stale', $support, now()->subDay()->getTimestamp());
        $this->signIn($admin);

        $list = $this->getJson('/api/v1/platform/sessions?user_id='.$support->id)->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertStringNotContainsString('support-one', (string) $list->getContent());
        $this->assertArrayNotHasKey('payload', $list->json('data.sessions.0'));
        $key = hash('sha256', 'support-one');

        $this->postJson("/api/v1/platform/users/{$admin->id}/sessions/{$key}/revoke")->assertNotFound();
        $this->postJson("/api/v1/platform/users/{$support->id}/sessions/{$key}/revoke")->assertOk()->assertJsonPath('data.signed_out', false);
        $this->assertSame(['stale', 'support-two'], DB::table('sessions')->where('user_id', $support->id)->orderBy('id')->pluck('id')->all());
        $this->postJson("/api/v1/platform/users/{$support->id}/sessions/revoke")->assertOk()->assertJsonPath('data.revoked', 2);
        $this->assertSame(1, DB::table('sessions')->where('id', 'tenant')->count());

        // Without server-side sessions revocation cannot be honoured, so it is refused.
        config(['session.driver' => 'file']);
        try {
            app(PlatformSessionDirectory::class)->assertAvailable();
            $this->fail('Session management must be unavailable for the file driver.');
        } catch (PlatformException $exception) {
            $this->assertSame('sessions_unavailable', $exception->errorCode);
        }
    }

    public function test_mfa_is_mandatory_and_belongs_to_the_session(): void
    {
        $user = User::factory()->platformAdmin()->withoutMfa()->create(['password' => Hash::make(self::PASSWORD)]);
        $this->postJson('/api/v1/auth/platform/login', ['login' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.mfa_required', true)->assertJsonPath('data.mfa_setup_required', true);
        $this->getJson('/api/v1/platform/companies')->assertForbidden()->assertJsonPath('error.code', 'mfa_setup_required');

        $secret = $this->postJson('/api/v1/auth/platform/mfa/setup')->assertOk()->json('data.secret');
        $this->postJson('/api/v1/auth/platform/mfa/confirm', ['code' => Totp::at($secret, (int) floor(time() / 30))])->assertOk();
        $this->getJson('/api/v1/platform/companies')->assertOk();

        // A new sign-in starts unverified, even while the account carries a recent verification.
        $this->postJson('/api/v1/auth/platform/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $user->forceFill(['mfa_passed_at' => now()])->save();
        $this->getJson('/api/v1/platform/companies')->assertForbidden()->assertJsonPath('error.code', 'mfa_required');

        // A password alone cannot replace the enrolled authenticator.
        $this->postJson('/api/v1/auth/platform/mfa/setup')->assertStatus(409)->assertJsonPath('error.code', 'mfa_verification_required');
        $this->assertSame($secret, $user->refresh()->mfa_secret);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function operator(PlatformRole $role, array $attributes = []): User
    {
        return User::factory()->platformAdmin()->create($attributes + ['password' => Hash::make(self::PASSWORD), 'platform_role' => $role]);
    }

    private function signIn(User $user): void
    {
        $this->postJson('/api/v1/auth/platform/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->passPlatformMfa($user);
    }

    private function invite(string $email): string
    {
        $this->postJson('/api/v1/platform/invitations', ['name' => 'Invitee', 'email' => $email, 'platform_role' => 'support'])->assertCreated();

        return $this->sentToken();
    }

    /** The token of the most recent invitation mail. */
    private function sentToken(): string
    {
        $mail = Mail::sent(PlatformInvitationMail::class)->last();
        $this->assertNotNull($mail);
        $this->assertMatchesRegularExpression('~^http://localhost:5173/accept-invitation#token=[A-Za-z0-9]{64}$~', $mail->acceptUrl);

        return substr($mail->acceptUrl, -64);
    }

    private function assertRefused(string $token, int $status, string $code): void
    {
        $this->postJson('/api/v1/auth/platform/invitations/accept', ['token' => $token, 'password' => 'A-new-password-1', 'password_confirmation' => 'A-new-password-1'])
            ->assertStatus($status)->assertJsonPath('error.code', $code);
    }

    private function sessionRow(string $id, User $user, ?int $lastActivity = null): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'Test',
            'payload' => base64_encode(serialize([])), 'last_activity' => $lastActivity ?? now()->getTimestamp(),
        ]);
    }
}
