<?php

namespace Tests\Feature\Auth;

use App\Domain\Fleet\Models\Partner;
use App\Domain\Tenancy\Mail\AccountSecurityMail;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** UAT-015: owner access is given from the partner record, without typing the person twice. */
class PartnerOwnerAccessTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;
    use TenantTestHelpers;

    private const OWNER = '9898022001';

    private const PARTNER = '9898022002';

    private Company $company;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->withoutDefer();
        Mail::fake();
        [$this->company, $this->token] = $this->company(self::OWNER, 'LINK1');
    }

    /** A registered company with its owner signed in. */
    private function company(string $mobile, string $code): array
    {
        $this->guest('POST', '/api/v1/auth/register-company', [
            'company_name' => 'Linked Roadlines '.$code, 'company_code' => $code, 'owner_name' => 'First Owner',
            'owner_email' => strtolower($code).'@example.test', 'owner_mobile' => $mobile, 'pin' => '482615', 'pin_confirmation' => '482615',
        ])->assertCreated();
        $company = Company::query()->where('code', $code)->firstOrFail();
        $company->forceFill(['subscription_enforcement' => false])->save();
        $login = ['mobile' => $mobile, 'pin' => '482615', 'device_uuid' => 'phone-'.$mobile];
        $this->guest('POST', '/api/v1/auth/mobile/pin-login', $login)->assertOk();
        $code = Mail::sent(AccountSecurityMail::class, fn ($m) => $m->type === 'code')->last()->code;

        return [$company, $this->guest('POST', '/api/v1/auth/mobile/pin-login', $login + ['email_code' => $code])->assertOk()->json('data.token')];
    }

    private function guest(string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '', 'X-Company-Id' => ''])->json($method, $uri, $data);
    }

    private function api(string $method, string $uri, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.($token ?? $this->token), 'X-Company-Id' => ''])->json($method, $uri, $data);
    }

    private function details(array $extra = []): array
    {
        return $extra + ['name' => 'Ramesh Patel', 'mobile' => self::PARTNER, 'email' => 'ramesh@example.test'];
    }

    private function owners(): int
    {
        return CompanyMembership::query()->where('company_id', $this->company->id)->where('role', 'owner')->where('status', 'active')->count();
    }

    private function choosePin(string $pin): void
    {
        $mail = Mail::sent(AccountSecurityMail::class, fn ($m) => $m->type === 'setup')->last();
        $this->app['auth']->forgetGuards();
        $this->post('/account/pin', ['token' => explode('#', (string) $mail->url)[1], 'pin' => $pin, 'pin_confirmation' => $pin])->assertOk();
    }

    public function test_a_new_partner_with_owner_login_is_one_person_on_both_screens(): void
    {
        // The acting owner's PIN is asked first, and a refused login saves no partner.
        $this->api('POST', '/api/v1/partners', $this->details(['enable_owner_login' => true]))
            ->assertStatus(422)->assertJsonPath('error.code', 'current_pin_invalid');
        $this->assertSame(0, Partner::withoutGlobalScopes()->count());

        $partner = $this->api('POST', '/api/v1/partners', $this->details(['enable_owner_login' => true, 'current_pin' => '482615']))
            ->assertCreated()->assertJsonPath('data.setup_email_sent', true)
            ->assertJsonPath('data.partner.owner_access.state', 'setup_pending')->json('data.partner');
        $membership = $partner['owner_access']['membership_id'];
        $this->assertSame(2, $this->owners());

        $row = collect($this->api('GET', '/api/v1/memberships/team')->assertOk()->json('data.members'))->firstWhere('id', $membership);
        $this->assertSame(['Ramesh Patel', self::PARTNER, 'owner', $partner['id']], [$row['name'], $row['mobile'], $row['role'], $row['partner_id']]);

        // The partner chooses their own PIN from the email and signs in.
        $this->choosePin('593704');
        $this->guest('POST', '/api/v1/auth/mobile/pin-login', ['mobile' => self::PARTNER, 'pin' => '593704', 'device_uuid' => 'p2'])->assertOk();
        $this->api('GET', "/api/v1/partners/{$partner['id']}")->assertJsonPath('data.partner.owner_access.state', 'active');

        // Asking again adds nothing.
        $this->api('POST', "/api/v1/partners/{$partner['id']}/owner-access", ['current_pin' => '482615'])->assertOk();
        $this->assertSame(2, $this->owners());
        $this->assertSame(1, User::query()->where('mobile', self::PARTNER)->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'partner.owner_access_enabled', 'company_id' => $this->company->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'membership.owner_added', 'company_id' => $this->company->id]);
    }

    public function test_editing_the_partner_cannot_take_over_the_owner_and_removal_comes_before_archiving(): void
    {
        $partner = $this->api('POST', '/api/v1/partners', $this->details(['enable_owner_login' => true, 'current_pin' => '482615']))
            ->assertCreated()->json('data.partner');
        $this->choosePin('593704');
        $url = "/api/v1/partners/{$partner['id']}";

        foreach ([['email' => 'mine@example.test'], ['mobile' => '9898022999'], ['email' => null]] as $change) {
            $this->api('PATCH', $url, $change)->assertStatus(422)->assertJsonPath('error.code', 'partner_identity_is_login');
        }
        // The same details sent back by the form, written differently, are not a change.
        $this->api('PATCH', $url, ['name' => 'Ramesh K Patel', 'mobile' => '+91 '.self::PARTNER, 'email' => 'Ramesh@example.test', 'address' => 'Rajkot'])->assertOk();
        $this->assertSame('Ramesh K Patel', User::query()->where('email', 'ramesh@example.test')->value('name'));

        $this->api('DELETE', $url)->assertStatus(422)->assertJsonPath('error.code', 'partner_has_access');
        // Removal is the team's own action, with its PIN check and last-owner rule; the partner follows.
        $this->api('DELETE', "/api/v1/memberships/{$partner['owner_access']['membership_id']}", ['current_pin' => '482615'])->assertOk();
        $this->api('GET', $url)->assertJsonPath('data.partner.owner_access.state', 'off');
        $this->guest('POST', '/api/v1/auth/mobile/pin-login', ['mobile' => self::PARTNER, 'pin' => '593704', 'device_uuid' => 'p2'])->assertStatus(422);

        $this->api('POST', "$url/owner-access", ['current_pin' => '482615'])->assertOk()
            ->assertJsonPath('data.partner.owner_access.membership_id', $partner['owner_access']['membership_id'])
            ->assertJsonPath('data.partner.owner_access.state', 'active');
        $this->api('DELETE', "/api/v1/memberships/{$partner['owner_access']['membership_id']}", ['current_pin' => '482615'])->assertOk();
        $this->api('DELETE', $url)->assertOk();
    }

    public function test_an_existing_owner_is_linked_and_other_accounts_are_not_taken(): void
    {
        $this->api('POST', '/api/v1/memberships/invite', $this->details(['role' => 'owner', 'current_pin' => '482615']))->assertCreated();
        $users = User::query()->count();
        $id = $this->api('POST', '/api/v1/partners', $this->details())->assertCreated()
            ->assertJsonPath('data.partner.owner_access.state', 'none')->json('data.partner.id');
        $this->api('POST', "/api/v1/partners/$id/owner-access", ['current_pin' => '482615'])->assertOk()
            ->assertJsonPath('data.partner.owner_access.state', 'setup_pending');
        $this->assertSame([2, $users], [$this->owners(), User::query()->count()]);

        $refused = function (array $details, string $code): void {
            $id = $this->api('POST', '/api/v1/partners', $details)->assertCreated()->json('data.partner.id');
            $this->api('POST', "/api/v1/partners/$id/owner-access", ['current_pin' => '482615'])
                ->assertStatus(422)->assertJsonPath('error.code', $code);
        };
        $refused($this->details(['name' => 'Second record']), 'partner_already_linked');
        $refused(['name' => 'No number', 'email' => 'x@example.test'], 'pin_needs_mobile');
        $refused(['name' => 'No email', 'mobile' => '9898022003'], 'owner_needs_email');
        $refused(['name' => 'Two people', 'mobile' => self::PARTNER, 'email' => 'link1@example.test'], 'partner_identity_conflict');

        // A staff member becomes an owner only by an explicit role change.
        $this->api('POST', '/api/v1/memberships/invite', ['name' => 'Staff', 'mobile' => '9898022004', 'role' => 'office_staff', 'pin' => '615937'])->assertCreated();
        $refused(['name' => 'Staff partner', 'mobile' => '9898022004', 'email' => 'staff@example.test'], 'partner_member_other_role');

        // Another company's owner who has not proved their email cannot be attached here by number.
        [$elsewhere] = $this->company('9898022005', 'LINK2');
        User::query()->where('mobile', '9898022005')->update(['email_verified_at' => null]);
        $refused(['name' => 'Elsewhere', 'mobile' => '9898022005'], 'owner_identity_in_use');
        $this->assertSame(1, CompanyMembership::query()->where('company_id', $elsewhere->id)->count());
    }

    public function test_only_owners_see_or_give_access_and_the_user_limit_applies(): void
    {
        $id = $this->api('POST', '/api/v1/partners', $this->details())->assertCreated()->json('data.partner.id');
        $this->api('POST', '/api/v1/memberships/invite', ['name' => 'Staff', 'mobile' => '9898022006', 'role' => 'office_staff', 'pin' => '615937'])->assertCreated();
        $staff = $this->guest('POST', '/api/v1/auth/mobile/pin-login', ['mobile' => '9898022006', 'pin' => '615937', 'device_uuid' => 's'])->assertOk()->json('data.token');

        $this->api('GET', "/api/v1/partners/$id", token: $staff)->assertOk()->assertJsonMissingPath('data.partner.owner_access');
        $this->api('POST', "/api/v1/partners/$id/owner-access", token: $staff)->assertStatus(403);
        $this->api('PATCH', "/api/v1/partners/$id", ['enable_owner_login' => true], $staff)->assertStatus(403);

        // Another company cannot reach this partner.
        [, $other] = $this->company('9898022007', 'LINK3');
        $this->api('POST', "/api/v1/partners/$id/owner-access", ['current_pin' => '482615'], $other)->assertNotFound();

        $admin = User::factory()->platformAdmin()->create();
        $seeded = $this->seedSaasPlan($admin, features: ['capital.partners'], limits: ['limit_vehicles' => 2, 'limit_drivers' => 2, 'limit_users' => 2, 'limit_storage_bytes' => 1000]);
        $this->enableCompanyEnforcement($this->company);
        $this->seedPaidSubscription($this->company->id, $seeded['plan']->id, $admin);
        $this->api('POST', "/api/v1/partners/$id/owner-access", ['current_pin' => '482615'])
            ->assertStatus(422)->assertJsonPath('error.code', 'subscription_quota_exceeded');
        $this->assertSame(1, $this->owners());
        $this->assertNull(Partner::withoutGlobalScopes()->findOrFail($id)->membership_id);
    }
}
