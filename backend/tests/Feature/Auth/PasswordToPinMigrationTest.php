<?php

namespace Tests\Feature\Auth;

use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Trips\Models\Trip;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** The one-time move of an existing email and password account to mobile number + 6-digit PIN. */
class PasswordToPinMigrationTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    private const PHONE = '7a0c9c1e-aaaa-4aaa-8aaa-000000000009';

    private const PASSWORD = 'OldPassw0rd!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->withoutDefer();
        Mail::fake();
    }

    private function guest(string $uri, array $data): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '', 'X-Company-Id' => ''])->postJson($uri, $data);
    }

    private function bearer(string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Company-Id' => ''])->json($method, $uri, $data);
    }

    private function passwordLogin(User $user, string $device = self::PHONE): TestResponse
    {
        return $this->guest('/api/v1/auth/mobile/login', ['login' => $user->email, 'password' => self::PASSWORD, 'device_uuid' => $device]);
    }

    private function migratePin(string $token, int $companyId, array $extra = []): TestResponse
    {
        return $this->bearer($token, 'POST', '/api/v1/me/pin/migrate', $extra + [
            'password' => self::PASSWORD, 'pin' => '482615', 'pin_confirmation' => '482615', 'company_id' => $companyId,
        ]);
    }

    private function pinLogin(string $mobile, string $device = self::PHONE, string $pin = '482615'): TestResponse
    {
        return $this->guest('/api/v1/auth/mobile/pin-login', ['mobile' => $mobile, 'pin' => $pin, 'device_uuid' => $device]);
    }

    private function legacy(User $user, ?string $mobile): User
    {
        $user->forceFill(['mobile' => $mobile, 'email_verified_at' => null, 'password' => self::PASSWORD])->save();

        return $user;
    }

    public function test_an_existing_owner_moves_to_a_pin_without_any_email_and_keeps_everything(): void
    {
        config(['mail.default' => 'log']);
        $ctx = $this->seedOperationalFleet('MG');
        $company = $ctx['company'];
        $owner = $this->legacy($ctx['owner'], '+919844400011');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['party_id' => $ctx['party']->id, 'freight_amount' => '23100'])
            ->assertCreated()->json('data.trip.id');
        $membership = CompanyMembership::query()->where('user_id', $owner->id)->firstOrFail();
        $before = [User::query()->count(), CompanyMembership::query()->count(), Trip::withoutGlobalScopes()->count()];

        $token = $this->passwordLogin($owner)->assertOk()->assertJsonPath('data.pin_setup_required', true)->json('data.token');
        $this->bearer($token, 'GET', '/api/v1/me')->assertJsonPath('data.pin_setup_required', true);

        // The password is asked again, and a weak PIN is refused.
        $this->migratePin($token, $company->id, ['password' => 'wrong-password'])->assertStatus(422)->assertJsonPath('error.code', 'password_invalid');
        $this->migratePin($token, $company->id, ['pin' => '123456', 'pin_confirmation' => '123456'])->assertStatus(422)->assertJsonPath('error.code', 'pin_weak');
        $this->assertNull($owner->fresh()->pin_hash);

        // A number typed here never replaces the registered one.
        $this->migratePin($token, $company->id, ['mobile' => '9000000000'])->assertOk()->assertJsonPath('data.mobile', '9844400011');

        $after = $owner->fresh();
        $this->assertSame('+919844400011', $after->mobile);
        $this->assertNull($after->email_verified_at);
        $this->assertNotNull($after->pin_hash);
        $this->assertTrue(Hash::check(self::PASSWORD, $after->password), 'The password is kept, only refused.');
        $this->assertNotNull($membership->fresh()->pin_migrated_at);
        $this->assertSame(TenantRole::Owner, $membership->fresh()->role);
        $this->assertSame($before, [User::query()->count(), CompanyMembership::query()->count(), Trip::withoutGlobalScopes()->count()]);
        Mail::assertNothingSent();

        // The session in use carries on as a PIN session of the same company.
        $this->bearer($token, 'GET', '/api/v1/me')->assertOk()
            ->assertJsonPath('data.pin_session', true)->assertJsonPath('data.pin_setup_required', false)
            ->assertJsonPath('data.memberships.0.company.id', $company->id);
        $this->bearer($token, 'GET', '/api/v1/trips/'.$trip)->assertOk();
        $this->assertSame($company->id, PersonalAccessToken::query()->where('tokenable_id', $owner->id)->value('company_id'));

        // The old way is refused from now on, and a second migration is not possible.
        $this->passwordLogin($owner)->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
        $this->migratePin($token, $company->id)->assertForbidden();

        // Sign out, then number + PIN on the same phone, still with no email. Another phone is checked.
        $this->bearer($token, 'POST', '/api/v1/auth/mobile/logout')->assertOk();
        $this->pinLogin('9844400011')->assertOk()->assertJsonPath('data.memberships.0.company.id', $company->id)->assertJsonStructure(['data' => ['token']]);
        $this->pinLogin('9844400011', 'another-phone')->assertStatus(503)->assertJsonPath('error.code', 'mail_not_configured');
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.pin_migrated', 'company_id' => $company->id]);
    }

    public function test_a_number_is_enrolled_only_when_missing_and_never_taken_from_someone_else(): void
    {
        $ctx = $this->seedOperationalFleet('MN');
        $owner = $this->legacy($ctx['owner'], null);
        User::factory()->create(['mobile' => '+919844400022']);
        $token = $this->passwordLogin($owner)->json('data.token');

        $this->migratePin($token, $ctx['company']->id)->assertStatus(422)->assertJsonPath('error.code', 'pin_needs_mobile');
        $this->migratePin($token, $ctx['company']->id, ['mobile' => '9844400022'])->assertStatus(422)->assertJsonPath('error.code', 'mobile_in_use');
        $this->assertNull($owner->fresh()->mobile);
        $this->migratePin($token, $ctx['company']->id, ['mobile' => '+91 98444 00033'])->assertOk();
        $this->assertSame('9844400033', $owner->fresh()->mobile);
        $this->pinLogin('9844400033')->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_staff_and_drivers_move_with_their_password_and_a_turned_off_login_cannot(): void
    {
        $ctx = $this->seedOperationalFleet('MS');
        foreach (['staff' => '9844400044', 'driverUser' => '9844400055'] as $who => $mobile) {
            $user = $this->legacy($ctx[$who], $mobile);
            $token = $this->passwordLogin($user, $who)->assertOk()->assertJsonPath('data.pin_setup_required', true)->json('data.token');
            $this->migratePin($token, $ctx['company']->id)->assertOk();
            $this->pinLogin($mobile, $who)->assertOk()->assertJsonStructure(['data' => ['token']]);
            $this->passwordLogin($user, $who)->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
            $this->assertNull($user->fresh()->pin_hash, 'Their PIN belongs to the company, not to an owner account.');
        }

        $other = $this->seedOperationalFleet('MD');
        $driver = $this->legacy($other['driverUser'], '9844400066');
        $token = $this->passwordLogin($driver, 'off')->json('data.token');
        CompanyMembership::query()->where('user_id', $driver->id)->update(['login_disabled_at' => now()]);
        $this->migratePin($token, $other['company']->id)->assertStatus(422)->assertJsonPath('error.code', 'pin_already_set');
        $this->passwordLogin($driver, 'off')->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
        $this->assertSame(0, CompanyMembership::query()->where('user_id', $driver->id)->whereNotNull('pin_hash')->count());
    }
}
