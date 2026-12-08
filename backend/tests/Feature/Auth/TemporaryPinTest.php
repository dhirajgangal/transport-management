<?php

namespace Tests\Feature\Auth;

use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Mail\AccountSecurityMail;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** UAT-021: recovery by a temporary PIN from the Super Admin or the server, and Forgot PIN by email. */
class TemporaryPinTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    private const OPERATOR_PASSWORD = 'Operator-Pass-77';

    private const PHONE = '7a0c9c1e-bbbb-4bbb-8bbb-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->withoutDefer();
        Mail::fake();
    }

    private function guest(string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->json($method, $uri, $data);
    }

    private function bearer(string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$token])->json($method, $uri, $data);
    }

    private function pinLogin(string $mobile, string $pin, string $device = self::PHONE): TestResponse
    {
        return $this->guest('POST', '/api/v1/auth/mobile/pin-login', ['mobile' => $mobile, 'pin' => $pin, 'device_uuid' => $device]);
    }

    private function operator(PlatformRole $role = PlatformRole::SuperAdmin): User
    {
        return User::factory()->platformAdmin()->create(['password' => self::OPERATOR_PASSWORD, 'platform_role' => $role]);
    }

    /** A browser session of the Super Admin that has passed MFA; changes also carry a fresh code. */
    private function asOperator(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $user = $user->fresh() ?? $user;
        if ($user->mfa_secret !== null && $method !== 'GET') {
            $data += ['code' => Totp::at($user->mfa_secret, (int) floor(time() / 30))];
        }

        return $this->flushHeaders()->flushSession()->actingAs($user, 'web')
            ->withSession(['platform_mfa' => [
                'user_id' => $user->id, 'secret' => hash_hmac('sha256', (string) $user->mfa_secret, (string) config('app.key')), 'passed_at' => time(),
            ]])
            ->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/'])
            ->json($method, $uri, $data);
    }

    /** The existing client: signs in with email and password, no PIN, email never verified. */
    private function existingClient(): array
    {
        $tenant = $this->createTenantWithRoles('TMP');
        $tenant['owner']->forceFill(['mobile' => '9825011111', 'email' => 'owner@client.test', 'password' => 'Client-Pass-55', 'email_verified_at' => null])->save();
        $tenant['staff']->forceFill(['mobile' => '9825022222'])->save();
        $tenant['driver']->forceFill(['mobile' => '9825033333'])->save();
        foreach (['owner', 'staff', 'driver'] as $role) {
            $tenant[$role.'Membership'] = CompanyMembership::query()->where('company_id', $tenant['company']->id)->where('user_id', $tenant[$role]->id)->firstOrFail();
        }

        return $tenant;
    }

    private function request(array $extra = []): array
    {
        return $extra + [
            'mobile' => '9825011111', 'reason' => 'Owner phoned; identity checked', 'password' => self::OPERATOR_PASSWORD,
            'confirm' => true, 'generate' => true,
        ];
    }

    public function test_super_admin_recovers_the_existing_owner_without_changing_anything_else(): void
    {
        $t = $this->existingClient();
        $operator = $this->operator();
        $old = $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => 'owner@client.test', 'password' => 'Client-Pass-55', 'device_uuid' => 'old-app'])
            ->assertOk()->json('data.token');
        $before = [User::query()->count(), CompanyMembership::query()->count(), $t['owner']->id, $t['ownerMembership']->id, $t['company']->id];
        $uri = "/api/v1/platform/companies/{$t['company']->id}/members/{$t['ownerMembership']->id}";

        $this->asOperator($operator, 'GET', "/api/v1/platform/companies/{$t['company']->id}/members")->assertOk()
            ->assertJsonCount(3, 'data.members')->assertJsonPath('data.members.0.pin_configured', false);

        // Every safeguard is required.
        $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request(['password' => 'wrong']))->assertStatus(422)->assertJsonPath('error.code', 'reauthentication_failed');
        $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request(['mobile' => '9825099999']))->assertStatus(422)->assertJsonPath('error.code', 'mobile_mismatch');
        $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request(['reason' => '']))->assertStatus(422);
        $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request(['confirm' => false]))->assertStatus(422);
        $this->assertSame(0, DB::table('pin_temporary_credentials')->count());

        $pin = $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request())->assertOk()->json('data.pin');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $pin);
        // The old session ended; only a hash is stored.
        $this->bearer($old, 'GET', '/api/v1/me')->assertUnauthorized();
        $this->assertStringStartsWith('$2y$', DB::table('pin_temporary_credentials')->value('pin_hash'));
        $this->assertNull($this->asOperator($operator, 'GET', $uri)->json('data.member.pin'));

        // Signing in needs no email, and opens only the screen that sets a PIN.
        $session = $this->pinLogin('9825011111', $pin)->assertOk()->assertJsonPath('data.pin_temporary', true)
            ->assertJsonPath('data.pin_setup_required', true)->assertJsonPath('data.memberships.0.role', 'owner');
        $token = $session->json('data.token');
        $this->bearer($token, 'GET', '/api/v1/me')->assertOk()->assertJsonPath('data.pin_temporary', true);
        foreach (['/api/v1/trips', '/api/v1/parties', '/api/v1/memberships/team', '/api/v1/activity'] as $business) {
            $this->bearer($token, 'GET', $business)->assertForbidden()->assertJsonPath('error.code', 'pin_change_required');
        }
        // One use only.
        $this->pinLogin('9825011111', $pin, 'second-phone')->assertStatus(422);

        $choose = ['temporary_pin' => $pin, 'company_id' => $t['company']->id];
        $this->bearer($token, 'POST', '/api/v1/me/pin/migrate', $choose + ['pin' => $pin, 'pin_confirmation' => $pin])->assertStatus(422);
        $this->bearer($token, 'POST', '/api/v1/me/pin/migrate', $choose + ['pin' => '123456', 'pin_confirmation' => '123456'])->assertStatus(422)->assertJsonPath('error.code', 'pin_weak');
        $this->bearer($token, 'POST', '/api/v1/me/pin/migrate', $choose + ['pin' => '482615', 'pin_confirmation' => '482615'])->assertOk();
        $this->bearer($token, 'GET', '/api/v1/memberships/team')->assertOk();
        $this->bearer($token, 'GET', '/api/v1/me')->assertOk()->assertJsonPath('data.pin_temporary', false)->assertJsonPath('data.pin_setup_required', false);

        // Later sign-ins are the ordinary ones, on this phone without an emailed code.
        $token = $this->pinLogin('9825011111', '482615')->assertOk()->json('data.token');
        $this->assertNotNull($token);
        $this->pinLogin('9825011111', $pin)->assertStatus(422);
        $this->assertSame($before, [User::query()->count(), CompanyMembership::query()->count(), $t['owner']->fresh()->id, $t['ownerMembership']->fresh()->id, $t['company']->fresh()->id]);
        $this->assertSame('owner', $t['ownerMembership']->fresh()->role->value);
        $this->assertNull($t['owner']->fresh()->email_verified_at);
        $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => 'owner@client.test', 'password' => 'Client-Pass-55'])->assertStatus(422)->assertJsonPath('error.code', 'pin_required');

        // The history names who did it and why, and holds no secret.
        $history = $this->asOperator($operator, 'GET', $uri)->assertOk()->assertJsonPath('data.member.pin_configured', true)
            ->assertJsonPath('data.memberships.0.company_id', $t['company']->id)->json('data.history');
        $issued = collect($history)->firstWhere('action', 'auth.temporary_pin_issued');
        $this->assertSame([$operator->name, 'Owner phoned; identity checked', 1], [$issued['actor'], $issued['reason'], $issued['sessions_revoked']]);
        $this->assertContains('auth.pin_changed_after_reset', array_column($history, 'action'));
        $recorded = AuditEvent::query()->get()->map(fn (AuditEvent $e) => json_encode($e->meta))->implode(' ');
        foreach ([$pin, '482615', self::OPERATOR_PASSWORD, explode('|', $token)[1]] as $secret) {
            $this->assertStringNotContainsString($secret, $recorded);
        }

        // The company sees it in its own Activity Log, with the person it was done to.
        $activity = collect($this->bearer($token, 'GET', '/api/v1/activity')->assertOk()->json('data.activity'))->firstWhere('action', 'auth.temporary_pin_issued');
        $this->assertSame(['TransportPro', $t['owner']->name], [$activity['actor']['name'], $activity['details']['member']]);
    }

    public function test_only_a_super_admin_may_manage_pins_and_only_inside_the_named_company(): void
    {
        $t = $this->existingClient();
        $other = $this->createTenantWithRoles('OTH');
        $uri = "/api/v1/platform/companies/{$t['company']->id}/members/{$t['ownerMembership']->id}";

        $this->asOperator($this->operator(PlatformRole::Support), 'POST', "$uri/temporary-pin", $this->request())->assertForbidden();
        $this->asOperator($t['owner'], 'GET', $uri)->assertForbidden();
        $this->asOperator($t['owner'], 'POST', "$uri/temporary-pin", $this->request())->assertForbidden();
        $operator = $this->operator();
        $foreign = "/api/v1/platform/companies/{$other['company']->id}/members/{$t['ownerMembership']->id}";
        $this->asOperator($operator, 'GET', $foreign)->assertNotFound();
        $this->asOperator($operator, 'POST', "$foreign/temporary-pin", $this->request())->assertNotFound();
        $this->assertSame(0, DB::table('pin_temporary_credentials')->count());
    }

    public function test_staff_and_driver_reset_disable_enable_and_revoke_sessions(): void
    {
        $t = $this->existingClient();
        $operator = $this->operator();
        foreach (['staff' => '9825022222', 'driver' => '9825033333'] as $role => $mobile) {
            $uri = "/api/v1/platform/companies/{$t['company']->id}/members/{$t[$role.'Membership']->id}";
            $pin = $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request(['mobile' => $mobile]))->assertOk()->json('data.pin');
            $token = $this->pinLogin($mobile, $pin, $role)->assertOk()->json('data.token');
            $this->bearer($token, 'POST', '/api/v1/me/pin/migrate', ['temporary_pin' => $pin, 'company_id' => $t['company']->id, 'pin' => '593704', 'pin_confirmation' => '593704'])->assertOk();
            $token = $this->pinLogin($mobile, '593704', $role)->assertOk()->json('data.token');

            $change = ['reason' => 'Phone was lost', 'password' => self::OPERATOR_PASSWORD, 'confirm' => true];
            $this->asOperator($operator, 'POST', "$uri/sessions/revoke", $change)->assertOk()->assertJsonPath('data.sessions_revoked', 1);
            $this->bearer($token, 'GET', '/api/v1/me')->assertUnauthorized();

            $this->asOperator($operator, 'POST', "$uri/login", $change + ['enabled' => false])->assertOk();
            $this->pinLogin($mobile, '593704', $role)->assertStatus(422);
            $this->asOperator($operator, 'POST', "$uri/temporary-pin", $this->request(['mobile' => $mobile]))->assertStatus(422)->assertJsonPath('error.code', 'login_disabled');
            $this->asOperator($operator, 'POST', "$uri/login", $change + ['enabled' => true])->assertOk();
            $this->pinLogin($mobile, '593704', $role)->assertOk()->assertJsonStructure(['data' => ['token']]);
        }
    }

    public function test_a_temporary_pin_expires_and_wrong_tries_end_it(): void
    {
        $t = $this->existingClient();
        $operator = $this->operator();
        $uri = "/api/v1/platform/companies/{$t['company']->id}/members/{$t['staffMembership']->id}/temporary-pin";
        $body = $this->request(['mobile' => '9825022222', 'generate' => false, 'pin' => '730592', 'pin_confirmation' => '730592']);

        // A typed PIN is never sent back.
        $this->asOperator($operator, 'POST', $uri, $body)->assertOk()->assertJsonPath('data.pin', null);
        $this->travel(31)->minutes();
        $this->pinLogin('9825022222', '730592')->assertStatus(422);
        $this->travelBack();

        $this->asOperator($operator, 'POST', $uri, $body)->assertOk();
        foreach (range(1, 5) as $try) {
            $this->pinLogin('9825022222', '111222', "guess-$try");
        }
        $this->travel(2)->hours();
        $this->assertNotNull(DB::table('pin_temporary_credentials')->orderByDesc('id')->value('ended_at'));
    }

    public function test_the_server_command_asks_confirmation_and_issues_through_the_same_service(): void
    {
        $t = $this->existingClient();

        $this->artisan('pin:temporary', ['user' => 'owner@client.test'])
            ->expectsQuestion('Reason for the reset', 'Super Admin not reachable')
            ->expectsQuestion('Type the mobile number the person will sign in with, to confirm it', '9825011111')
            ->expectsQuestion('Temporary 6-digit PIN (hidden)', '815026')
            ->expectsQuestion('Type it again', '815026')
            ->expectsConfirmation("Issue a temporary PIN for {$t['owner']->name} (owner, {$t['company']->name})?", 'no')
            ->assertFailed();
        $this->assertSame(0, DB::table('pin_temporary_credentials')->count());

        $this->artisan('pin:temporary', ['user' => '9825011111', '--reason' => 'Super Admin not reachable'])
            ->expectsQuestion('Type the mobile number the person will sign in with, to confirm it', '9825011111')
            ->expectsQuestion('Temporary 6-digit PIN (hidden)', '815026')
            ->expectsQuestion('Type it again', '815026')
            ->expectsConfirmation("Issue a temporary PIN for {$t['owner']->name} (owner, {$t['company']->name})?", 'yes')
            ->assertSuccessful();
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.temporary_pin_issued', 'company_id' => $t['company']->id]);
        $this->pinLogin('9825011111', '815026')->assertOk()->assertJsonPath('data.pin_temporary', true);
    }

    public function test_forgot_pin_takes_the_registered_email_and_answers_everyone_alike(): void
    {
        $t = $this->existingClient();
        $ask = fn (string $email) => $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['email' => $email])->assertOk()->json('data');

        // Unverified, unknown and staff addresses: the same words and no mail.
        $answers = [$ask('owner@client.test'), $ask('nobody@client.test'), $ask($t['staff']->email)];
        Mail::assertNothingSent();
        $this->assertCount(1, array_unique(array_map('json_encode', $answers)));

        $t['owner']->forceFill(['email_verified_at' => now()])->save();
        $this->assertSame($answers[0], $ask('OWNER@client.test'));
        $link = Mail::sent(AccountSecurityMail::class, fn (AccountSecurityMail $m) => $m->type === 'reset' && $m->hasTo('owner@client.test'))->last();
        $this->assertNotNull($link);
        $token = explode('#', (string) $link->url)[1];
        $save = ['token' => $token, 'pin' => '482615', 'pin_confirmation' => '482615'];
        $this->post('/account/pin', $save)->assertOk()->assertSee('PIN saved');
        // Used once, and an old link stops working after its 15 minutes.
        $this->post('/account/pin', ['pin' => '593704', 'pin_confirmation' => '593704'] + $save)->assertDontSee('PIN saved');
        $this->travel(20)->minutes();
        $ask('owner@client.test');
        $second = Mail::sent(AccountSecurityMail::class, fn (AccountSecurityMail $m) => $m->type === 'reset')->last();
        $this->travel(16)->minutes();
        $this->post('/account/pin', ['token' => explode('#', (string) $second->url)[1]] + $save)->assertDontSee('PIN saved');
    }

    public function test_once_retired_password_and_four_digit_sign_in_are_refused_but_not_the_web_console(): void
    {
        $this->existingClient();
        $operator = $this->operator();
        config(['auth_policy.legacy_password' => false, 'auth_policy.legacy_pin' => false]);

        $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => 'owner@client.test', 'password' => 'Client-Pass-55'])
            ->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
        $this->guest('POST', '/api/v1/auth/register-company', [
            'company_name' => 'New Co', 'company_code' => 'NEWCO', 'owner_name' => 'New Owner', 'owner_email' => 'new@client.test',
            'owner_mobile' => '9825044444', 'password' => 'Client-Pass-55', 'password_confirmation' => 'Client-Pass-55',
        ])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->flushSession()->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/'])
            ->postJson('/api/v1/auth/platform/login', ['login' => $operator->email, 'password' => self::OPERATOR_PASSWORD])->assertOk();
    }
}
