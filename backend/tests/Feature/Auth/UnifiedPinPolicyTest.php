<?php

namespace Tests\Feature\Auth;

use App\Domain\Tenancy\Mail\AccountSecurityMail;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Trips\Models\Trip;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** UAT-017: one mobile sign-in (number + 6-digit PIN) for everyone, with email recovery for owners. */
class UnifiedPinPolicyTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    private const OWNER = '9898011223';

    private const PHONE = '7a0c9c1e-aaaa-4aaa-8aaa-000000000001';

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

        return $this->withHeaders(['Authorization' => '', 'X-Company-Id' => ''])->json($method, $uri, $data);
    }

    private function bearer(string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Company-Id' => ''])->json($method, $uri, $data);
    }

    private function pinLogin(string $mobile, string $pin, array $extra = []): TestResponse
    {
        return $this->guest('POST', '/api/v1/auth/mobile/pin-login', $extra + ['mobile' => $mobile, 'pin' => $pin, 'device_uuid' => self::PHONE]);
    }

    /** The latest emailed code or link of one kind. */
    private function mailed(string $type, ?string $to = null): AccountSecurityMail
    {
        $mail = Mail::sent(AccountSecurityMail::class, fn (AccountSecurityMail $m) => $m->type === $type && ($to === null || $m->hasTo($to)))->last();
        $this->assertNotNull($mail, "No {$type} email was sent.");

        return $mail;
    }

    private function linkToken(string $type, ?string $to = null): string
    {
        return explode('#', (string) $this->mailed($type, $to)->url)[1];
    }

    /** Signs an owner in on a new phone, entering the emailed code. */
    private function ownerSignIn(string $mobile, string $pin, string $device = self::PHONE): string
    {
        $first = $this->pinLogin($mobile, $pin, ['device_uuid' => $device])->assertOk();
        if ($first->json('data.token') !== null) {
            return $first->json('data.token');
        }
        $first->assertJsonStructure(['data' => ['verify_device' => ['email_hint']]]);

        return $this->pinLogin($mobile, $pin, ['device_uuid' => $device, 'email_code' => $this->mailed('code')->code])
            ->assertOk()->json('data.token');
    }

    private function register(string $pin = '482615', string $mobile = self::OWNER, string $code = 'UAT17'): TestResponse
    {
        return $this->guest('POST', '/api/v1/auth/register-company', [
            'company_name' => 'Partner Roadlines '.$code, 'company_code' => $code, 'owner_name' => 'First Owner',
            'owner_email' => strtolower($code).'-owner@example.test', 'owner_mobile' => $mobile, 'pin' => $pin, 'pin_confirmation' => $pin,
        ]);
    }

    public function test_an_owner_registers_with_a_pin_and_confirms_email_and_phone_with_one_code(): void
    {
        $this->register('123456')->assertStatus(422);
        $this->register()->assertCreated();
        $user = User::query()->where('mobile', self::OWNER)->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertStringStartsWith('$2y$', $user->pin_hash);

        $asked = $this->pinLogin(self::OWNER, '482615')->assertOk()->assertJsonMissingPath('data.token');
        $this->assertStringContainsString('***@', $asked->json('data.verify_device.email_hint'));
        $code = $this->mailed('code', 'uat17-owner@example.test')->code;
        $this->assertDatabaseMissing('account_tokens', ['token_hash' => $code]);
        $this->pinLogin(self::OWNER, '482615', ['email_code' => $code === '000000' ? '000001' : '000000'])
            ->assertStatus(422)->assertJsonPath('error.code', 'code_invalid');
        $token = $this->pinLogin(self::OWNER, '482615', ['email_code' => $code])->assertOk()
            ->assertJsonPath('data.memberships.0.role', 'owner')->json('data.token');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->bearer($token, 'GET', '/api/v1/memberships/team')->assertOk();

        // The confirmed phone is not asked again; another phone is, and the device id alone proves nothing.
        $this->pinLogin(self::OWNER, '482615')->assertOk()->assertJsonStructure(['data' => ['token']]);
        $this->pinLogin(self::OWNER, '482615', ['device_uuid' => 'other-phone'])->assertOk()->assertJsonMissingPath('data.token');
        $this->pinLogin(self::OWNER, '739158')->assertStatus(422)->assertJsonPath('error.code', 'pin_invalid');
        // A wrong PIN never sends a code or names a company.
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.device_authorized']);
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.email_verified']);
    }

    public function test_four_partners_are_owners_of_one_company_each_with_their_own_pin(): void
    {
        $this->register()->assertCreated();
        $company = Company::query()->where('code', 'UAT17')->firstOrFail();
        // Subscription limits apply to owners as to anyone; they are covered by the SaaS tests.
        $company->forceFill(['subscription_enforcement' => false])->save();
        $first = $this->ownerSignIn(self::OWNER, '482615');

        $partners = ['9898011224' => '593704', '9898011225' => '615937', '9898011226' => '730592'];
        foreach (array_keys($partners) as $i => $mobile) {
            $body = ['name' => 'Partner '.($i + 2), 'mobile' => (string) $mobile, 'email' => "partner{$i}@example.test", 'role' => 'owner'];
            // Adding an owner asks for the acting owner's PIN again.
            $this->bearer($first, 'POST', '/api/v1/memberships/invite', $body)->assertStatus(422)->assertJsonPath('error.code', 'current_pin_invalid');
            $this->bearer($first, 'POST', '/api/v1/memberships/invite', $body + ['current_pin' => '482615'])
                ->assertCreated()->assertJsonPath('data.setup_email_sent', true);
            // The inviting owner cannot set the partner's PIN.
            $membership = CompanyMembership::query()->where('company_id', $company->id)->orderByDesc('id')->firstOrFail();
            $this->bearer($first, 'POST', "/api/v1/memberships/{$membership->id}/pin", ['pin' => '815026'])
                ->assertStatus(422)->assertJsonPath('error.code', 'pin_not_allowed');
            $this->pinLogin((string) $mobile, $partners[$mobile])->assertStatus(422);

            $token = $this->linkToken('setup', "partner{$i}@example.test");
            $this->post('/account/pin', ['token' => $token, 'pin' => $partners[$mobile], 'pin_confirmation' => $partners[$mobile]])
                ->assertOk()->assertSee('PIN saved');
        }

        $this->assertSame(4, CompanyMembership::query()->where('company_id', $company->id)->where('role', 'owner')->where('status', 'active')->count());
        $this->assertSame(1, Company::query()->count());
        foreach ($partners as $mobile => $pin) {
            $token = $this->ownerSignIn((string) $mobile, $pin, 'phone-'.$mobile);
            $this->bearer($token, 'GET', '/api/v1/memberships')->assertOk()->assertJsonPath('data.memberships.0.company.id', $company->id);
        }
        $this->assertSame(3, AuditEvent::query()->where('action', 'membership.owner_added')->count());

        // One owner's entry is every owner's record, and the history names who made it.
        $tokens = [self::OWNER => $first];
        foreach ($partners as $mobile => $pin) {
            $tokens[$mobile] = $this->ownerSignIn((string) $mobile, $pin, 'phone-'.$mobile);
        }
        $second = $tokens['9898011224'];
        $party = $this->bearer($second, 'POST', '/api/v1/parties', ['name' => 'Shared Party'])->assertCreated()->json('data.party.id');
        foreach ($tokens as $token) {
            $this->bearer($token, 'GET', "/api/v1/parties/$party")->assertOk()->assertJsonPath('data.party.name', 'Shared Party');
            $this->bearer($token, 'GET', "/api/v1/activity?subject=party&subject_id=$party")->assertOk()
                ->assertJsonPath('data.activity.0.action', 'party.created')->assertJsonPath('data.activity.0.actor.name', 'Partner 2');
        }
        // An owner cannot set or switch off another owner's login.
        $third = CompanyMembership::query()->where('company_id', $company->id)->whereRelation('user', 'mobile', '9898011225')->firstOrFail();
        $this->bearer($second, 'POST', "/api/v1/memberships/{$third->id}/pin", ['pin' => '815026'])->assertStatus(422);
        $this->bearer($second, 'DELETE', "/api/v1/memberships/{$third->id}/pin")->assertStatus(422)->assertJsonPath('error.code', 'pin_not_allowed');

        // Each partner recovers their own PIN, with a link to their own address only.
        $new = ['9898011224' => '271849', '9898011225' => '384956', '9898011226' => '460173'];
        foreach (array_keys($new) as $i => $mobile) {
            $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => (string) $mobile])->assertOk();
            $token = $this->linkToken('reset', "partner{$i}@example.test");
            $this->post('/account/pin', ['token' => $token, 'pin' => $new[$mobile], 'pin_confirmation' => $new[$mobile]])->assertOk();
            $this->pinLogin((string) $mobile, $partners[$mobile], ['device_uuid' => 'phone-'.$mobile])->assertStatus(422);
            $partners[$mobile] = $new[$mobile];
            $this->ownerSignIn((string) $mobile, $partners[$mobile], 'phone-'.$mobile);
        }
        // The first owner's PIN was never touched by anyone else's recovery.
        // Signing in again on the same phone replaces that phone's earlier session.
        $first = $this->ownerSignIn(self::OWNER, '482615');
        // Removing a partner also needs the PIN.
        $partner = CompanyMembership::query()->where('company_id', $company->id)->orderByDesc('id')->firstOrFail();
        $this->bearer($first, 'DELETE', "/api/v1/memberships/{$partner->id}")->assertStatus(422);
        $this->bearer($first, 'DELETE', "/api/v1/memberships/{$partner->id}", ['current_pin' => '482615'])->assertOk();
        $this->pinLogin('9898011226', '460173', ['device_uuid' => 'phone-9898011226'])->assertStatus(422);

        // The company can never be left without an owner.
        $owners = CompanyMembership::query()->where('company_id', $company->id)->where('role', 'owner')->where('status', 'active')->orderByDesc('id')->get();
        $mine = $owners->last();
        foreach ($owners->slice(0, -1) as $owner) {
            $this->bearer($first, 'DELETE', "/api/v1/memberships/{$owner->id}", ['current_pin' => '482615'])->assertOk();
        }
        $this->bearer($first, 'DELETE', "/api/v1/memberships/{$mine->id}", ['current_pin' => '482615'])
            ->assertStatus(422)->assertJsonPath('error.code', 'last_owner');
        $this->bearer($first, 'PATCH', "/api/v1/memberships/{$mine->id}", ['role' => 'office_staff', 'current_pin' => '482615'])
            ->assertStatus(422)->assertJsonPath('error.code', 'last_owner');
    }

    public function test_forgot_pin_emails_a_single_use_link_that_ends_sessions(): void
    {
        $this->register()->assertCreated();
        $session = $this->ownerSignIn(self::OWNER, '482615');

        $known = $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => self::OWNER])->assertOk()->json('data');
        $unknown = $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => '9000000009'])->assertOk()->json('data');
        $this->assertSame($known, $unknown);
        Mail::assertSent(AccountSecurityMail::class, fn ($m) => $m->type === 'reset' && $m->minutes === 15);
        $old = $this->linkToken('reset');
        $this->assertDatabaseMissing('account_tokens', ['token_hash' => $old]);
        $this->assertStringContainsString('/account/pin?lang=en#', (string) $this->mailed('reset')->url);

        // A second request replaces the first link.
        $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => self::OWNER])->assertOk();
        $token = $this->linkToken('reset');
        $this->post('/account/pin', ['token' => $old, 'pin' => '593704', 'pin_confirmation' => '593704'])->assertSee('no longer works');
        $this->post('/account/pin', ['token' => 'made-up', 'pin' => '593704', 'pin_confirmation' => '593704'])->assertSee('no longer works');
        $this->post('/account/pin', ['token' => $token, 'pin' => '593704', 'pin_confirmation' => '593705'])->assertSee('not the same');
        $this->post('/account/pin', ['token' => $token, 'pin' => '111111', 'pin_confirmation' => '111111'])->assertSee('too easy');
        $this->post('/account/pin', ['token' => $token, 'pin' => '593704', 'pin_confirmation' => '593704'])
            ->assertSee('PIN saved')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post('/account/pin', ['token' => $token, 'pin' => '615937', 'pin_confirmation' => '615937'])->assertSee('no longer works');

        $this->bearer($session, 'GET', '/api/v1/me')->assertUnauthorized();
        $this->pinLogin(self::OWNER, '482615')->assertStatus(422);
        $this->ownerSignIn(self::OWNER, '593704');
        $this->mailed('pin_reset');

        // Expired after 15 minutes.
        $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => self::OWNER])->assertOk();
        $late = $this->linkToken('reset');
        $this->travel(16)->minutes();
        $this->post('/account/pin', ['token' => $late, 'pin' => '615937', 'pin_confirmation' => '615937'])->assertSee('no longer works');

        // Three requests per number in 15 minutes; the answer stays the same.
        $before = Mail::sent(AccountSecurityMail::class, fn ($m) => $m->type === 'reset')->count();
        foreach (range(1, 5) as $_) {
            $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => self::OWNER])->assertOk();
        }
        $this->assertSame($before + 3, Mail::sent(AccountSecurityMail::class, fn ($m) => $m->type === 'reset')->count());

        $audit = json_encode(AuditEvent::query()->get()->toArray());
        foreach ([$old, $token, $late, '482615', '593704'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $audit);
        }
        foreach (['auth.pin_reset_requested', 'auth.pin_reset_completed', 'auth.sessions_revoked', 'auth.pin_changed', 'auth.pin_configured'] as $action) {
            $this->assertDatabaseHas('audit_events', ['action' => $action]);
        }
    }

    public function test_drivers_and_staff_get_no_reset_link_and_one_company_cannot_reach_another(): void
    {
        $a = $this->seedOperationalFleet('QA');
        $a['driverUser']->forceFill(['mobile' => '9811100001', 'email' => 'driver-a@example.test', 'email_verified_at' => now()])->save();
        $this->asOwnerJson($a, 'POST', "/api/v1/drivers/{$a['driver']->id}/pin", ['pin' => '482615', 'pin_confirmation' => '482615'])->assertOk();
        $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => '9811100001'])->assertOk();
        Mail::assertNothingSent();

        // The same person owns company B. Company A's PIN opens company A only.
        $this->register('593704', '9811100002', 'OWNB')->assertCreated();
        $b = Company::query()->where('code', 'OWNB')->firstOrFail();
        CompanyMembership::query()->create(['company_id' => $b->id, 'user_id' => $a['driverUser']->id, 'role' => 'owner', 'status' => 'active', 'accepted_at' => now()]);
        $driverSession = $this->pinLogin('9811100001', '482615')->assertOk()
            ->assertJsonCount(1, 'data.memberships')->assertJsonPath('data.memberships.0.role', 'driver')->json('data.token');
        // A company-set PIN must never reach the person's own owner credentials.
        $this->bearer($driverSession, 'POST', '/api/v1/me/pin', ['pin' => '615937', 'pin_confirmation' => '615937'])->assertForbidden();
        $this->bearer($driverSession, 'POST', '/api/v1/me/pin/email-code', ['email' => 'thief@example.test'])->assertForbidden();

        // A number another company already uses cannot be made an owner with a new email.
        $c = $this->seedOperationalFleet('QC');
        $c['driverUser']->forceFill(['mobile' => '9811100003', 'email' => null, 'email_verified_at' => null])->save();
        CompanyMembership::query()->create(['company_id' => $a['company']->id, 'user_id' => $c['driverUser']->id, 'role' => 'driver', 'status' => 'active', 'accepted_at' => now()]);
        $this->asOwnerJson($a, 'POST', '/api/v1/memberships/invite', [
            'name' => 'Taken', 'mobile' => '9811100003', 'email' => 'mine@example.test', 'role' => 'owner',
        ])->assertStatus(422)->assertJsonPath('error.code', 'owner_identity_in_use');
        $this->assertNull($c['driverUser']->fresh()->email);
    }

    public function test_turning_login_off_blocks_the_pin_the_old_password_and_live_sessions_in_that_company_only(): void
    {
        $a = $this->seedOperationalFleet('DA');
        $driver = $a['driverUser'];
        $driver->forceFill(['mobile' => '9822200001', 'password' => 'OldPassw0rd!'])->save();
        $password = fn () => $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => '9822200001', 'password' => 'OldPassw0rd!', 'device_uuid' => 'old-apk']);
        $old = $password()->assertOk()->json('data.token');
        $this->bearer($old, 'POST', '/api/v1/memberships/select', ['company_id' => $a['company']->id])->assertOk();
        $this->bearer($old, 'GET', '/api/v1/trips')->assertOk();

        $b = $this->seedOperationalFleet('DB');
        CompanyMembership::query()->create(['company_id' => $b['company']->id, 'user_id' => $driver->id, 'role' => 'office_staff', 'status' => 'active', 'accepted_at' => now()]);

        $device = $this->bearer($old, 'POST', '/api/v1/sync/devices', ['device_uuid' => '7a0c9c1e-bbbb-4bbb-8bbb-000000000009', 'platform' => 'android'])
            ->assertSuccessful()->json('data.device.id');

        $this->asOwnerJson($a, 'DELETE', "/api/v1/drivers/{$a['driver']->id}/pin")
            ->assertOk()->assertJsonPath('data.driver.login_state', 'disabled');
        // Entries waiting on that phone cannot be sent, and nothing is written.
        $this->bearer($old, 'POST', '/api/v1/sync/push', ['sync_device_id' => $device, 'operations' => [[
            'operation_uuid' => '7a0c9c1e-cccc-4ccc-8ccc-000000000009', 'operation_type' => 'trip.create',
            'client_entity_uuid' => '7a0c9c1e-dddd-4ddd-8ddd-000000000009', 'payload' => ['vehicle_id' => $a['vehicle']->id],
        ]]])->assertForbidden();
        $this->assertSame(0, Trip::withoutGlobalScopes()->where('company_id', $a['company']->id)->count());
        // The older app's token and sign-in no longer open company A, but still open company B.
        $this->bearer($old, 'GET', '/api/v1/trips')->assertForbidden();
        $token = $password()->assertOk()->assertJsonCount(1, 'data.memberships')->json('data.token');
        $this->bearer($token, 'POST', '/api/v1/memberships/select', ['company_id' => $a['company']->id])->assertForbidden();
        $this->bearer($token, 'POST', '/api/v1/memberships/select', ['company_id' => $b['company']->id])->assertOk();

        $this->asOwnerJson($a, 'POST', "/api/v1/drivers/{$a['driver']->id}/pin", ['pin' => '482615'])
            ->assertOk()->assertJsonPath('data.driver.login_state', 'pin');
        $this->pinLogin('9822200001', '482615')->assertOk();
        foreach (['membership.login_disabled', 'membership.login_enabled', 'membership.pin_set'] as $action) {
            $this->assertDatabaseHas('audit_events', ['action' => $action, 'company_id' => $a['company']->id]);
        }
    }

    public function test_password_and_four_digit_users_keep_working_until_their_first_six_digit_sign_in(): void
    {
        $ctx = $this->seedOperationalFleet('MG');
        $driver = $ctx['driverUser'];
        $driver->forceFill(['mobile' => '9833300001', 'password' => 'OldPassw0rd!'])->save();
        $membership = CompanyMembership::query()->where('user_id', $driver->id)->firstOrFail();
        // A 4-digit PIN stored before the policy.
        $membership->forceFill(['pin_length' => 4, 'pin_hash' => Hash::make(hash_hmac('sha256', $membership->id.'|4826', (string) config('app.key')))])->save();
        $login = fn () => $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => '9833300001', 'password' => 'OldPassw0rd!']);

        $this->pinLogin('9833300001', '4826')->assertOk();
        $login()->assertOk();
        $this->pinLogin('9833300001', '482600')->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '4826'])->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '482615'])->assertOk();
        // Not yet used on a phone: the old password still works.
        $old = $login()->assertOk()->json('data.token');
        $this->pinLogin('9833300001', '4826')->assertStatus(422);
        $this->pinLogin('9833300001', '482615')->assertOk();
        $login()->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
        $this->bearer($old, 'GET', '/api/v1/trips')->assertForbidden();
        $this->assertTrue(Hash::check('OldPassw0rd!', $driver->fresh()->password), 'The old password is kept, only refused.');
    }

    public function test_an_owner_on_a_password_verifies_email_and_chooses_a_pin(): void
    {
        $ctx = $this->seedOperationalFleet('MO');
        $owner = $ctx['owner'];
        $owner->forceFill(['mobile' => '9844400001', 'email' => 'legacy-owner@example.test', 'email_verified_at' => null, 'password' => 'OldPassw0rd!'])->save();
        $login = $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => 'legacy-owner@example.test', 'password' => 'OldPassw0rd!', 'device_uuid' => self::PHONE])->assertOk();
        $token = $login->json('data.token');
        $this->bearer($token, 'GET', '/api/v1/me')->assertJsonPath('data.pin_setup_required', true);
        // No PIN yet: the forgot-PIN request sends nothing to an unverified address.
        $this->guest('POST', '/api/v1/auth/mobile/pin/forgot', ['mobile' => '9844400001'])->assertOk();
        Mail::assertNothingSent();

        $this->bearer($token, 'POST', '/api/v1/me/pin/email-code')->assertOk();
        $this->bearer($token, 'POST', '/api/v1/me/pin', ['pin' => '482615', 'pin_confirmation' => '482615'])
            ->assertStatus(422)->assertJsonPath('error.code', 'code_invalid');
        $this->bearer($token, 'POST', '/api/v1/me/pin', ['pin' => '482615', 'pin_confirmation' => '482615', 'email_code' => $this->mailed('code')->code])->assertOk();
        $this->bearer($token, 'GET', '/api/v1/me')->assertOk()->assertJsonPath('data.pin_setup_required', false);

        $session = $this->ownerSignIn('9844400001', '482615');
        $this->guest('POST', '/api/v1/auth/mobile/login', ['login' => 'legacy-owner@example.test', 'password' => 'OldPassw0rd!'])
            ->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $owner->id)->whereNull('company_id')->count());

        // Changing the recovery email needs the PIN and a code at the new address.
        $this->guest('POST', '/api/v1/me/recovery-email', ['email' => 'new@example.test', 'current_pin' => '482615'])->assertUnauthorized();
        $this->bearer($session, 'POST', '/api/v1/me/recovery-email', ['email' => 'new@example.test', 'current_pin' => '000000'])->assertStatus(422);
        $this->bearer($session, 'POST', '/api/v1/me/recovery-email', ['email' => 'new@example.test', 'current_pin' => '482615'])->assertOk();
        $this->assertSame('legacy-owner@example.test', $owner->fresh()->email);
        $this->bearer($session, 'POST', '/api/v1/me/recovery-email/confirm', ['email_code' => $this->mailed('code', 'new@example.test')->code])->assertOk();
        $this->assertSame('new@example.test', $owner->fresh()->email);
        $this->mailed('email_changed', 'legacy-owner@example.test');
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.recovery_email_changed']);
    }

    public function test_a_code_is_never_written_to_a_log_when_mail_is_not_configured(): void
    {
        config(['mail.default' => 'log']);
        $this->register()->assertStatus(503)->assertJsonPath('error.code', 'mail_not_configured');
        $this->assertSame(0, DB::table('account_tokens')->count());
        $this->assertSame(0, User::query()->where('mobile', self::OWNER)->count());
    }

    public function test_the_emails_and_reset_page_speak_the_owners_language(): void
    {
        foreach (['en' => 'Choose a new PIN', 'hi' => 'नया पिन चुनें', 'gu' => 'નવો પિન પસંદ કરો'] as $locale => $words) {
            $html = (new AccountSecurityMail('reset', 'Owner', url: 'https://example.test/account/pin#x', minutes: 15))->locale($locale)->render();
            $this->assertStringContainsString($words, $html);
            $this->get('/account/pin?lang='.$locale)->assertOk()->assertSee($words)->assertSee('inputmode="numeric"', false);
        }
    }
}
