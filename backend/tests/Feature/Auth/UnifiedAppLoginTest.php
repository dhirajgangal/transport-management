<?php

namespace Tests\Feature\Auth;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** One driver, one mobile number, one PIN: app login is set on the driver form and the details card. */
class UnifiedAppLoginTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        RateLimiter::clear('pin-login');
    }

    private function pinLogin(string $mobile, string $pin): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '', 'X-Company-Id' => ''])
            ->postJson('/api/v1/auth/mobile/pin-login', ['mobile' => $mobile, 'pin' => $pin, 'device_uuid' => 'unified-test-phone']);
    }

    /** @param  array<string, mixed>  $extra */
    private function driverBody(string $name, string $mobile, array $extra = []): array
    {
        return ['name' => $name, 'mobile' => $mobile] + $extra;
    }

    public function test_a_driver_is_created_with_or_without_app_login_on_one_form(): void
    {
        $ctx = $this->seedOperationalFleet('UAL');
        $users = User::query()->count();

        // Without app login: a driver record only.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('No Login Driver', '9811100001'))
            ->assertCreated()->assertJsonPath('data.driver.user_id', null)->assertJsonPath('data.driver.has_pin', false);
        $this->assertSame($users, User::query()->count());

        // A PIN typed twice differently, or an easy PIN, saves nothing at all.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('Pin Driver', '9811100002', ['pin' => '482615', 'pin_confirmation' => '486215']))
            ->assertStatus(422)->assertJsonValidationErrors('pin_confirmation');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('Pin Driver', '9811100002', ['pin' => '123456', 'pin_confirmation' => '123456']))
            ->assertStatus(422)->assertJsonPath('error.code', 'pin_weak');
        $this->assertFalse(Driver::query()->where('mobile', '9811100002')->exists());
        $this->assertSame($users, User::query()->count());

        // With app login: the driver's own number signs in with the PIN; no email or password asked.
        $created = $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('Pin Driver', '9811100002', ['pin' => '482615', 'pin_confirmation' => '482615']))
            ->assertCreated()->assertJsonPath('data.driver.has_pin', true)->assertJsonPath('data.driver.login_mobile', '9811100002');
        $this->assertSame($users + 1, User::query()->count());
        $this->assertNull(User::query()->where('mobile', '9811100002')->value('email'));
        $this->pinLogin('9811100002', '482615')->assertOk()->assertJsonPath('data.memberships.0.role', 'driver');

        // Enabling login later for a driver made without it.
        $later = (int) Driver::query()->where('mobile', '9811100001')->value('id');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/drivers/{$later}", ['pin' => '593704', 'pin_confirmation' => '593704'])
            ->assertOk()->assertJsonPath('data.driver.has_pin', true);
        $this->pinLogin('9811100001', '593704')->assertOk();

        // Editing other details leaves the login and its sessions alone.
        $id = (int) $created->json('data.driver.id');
        $tokens = PersonalAccessToken::query()->count();
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/drivers/{$id}", ['address' => 'Rajkot'])->assertOk()->assertJsonPath('data.driver.has_pin', true);
        $this->pinLogin('9811100002', '482615')->assertOk();
        $this->assertGreaterThan($tokens - 1, PersonalAccessToken::query()->count());

        // A driver cannot give anyone a PIN.
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/drivers/{$id}", ['pin' => '739158', 'pin_confirmation' => '739158'])->assertForbidden();
    }

    public function test_a_new_number_moves_the_login_and_ends_its_sessions(): void
    {
        $ctx = $this->seedOperationalFleet('UAM');
        $id = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('Moving Driver', '9811100010', ['pin' => '482615', 'pin_confirmation' => '482615']))
            ->assertCreated()->json('data.driver.id');
        $userId = (int) Driver::query()->findOrFail($id)->user_id;
        $this->pinLogin('9811100010', '482615')->assertOk();
        $this->assertTrue(PersonalAccessToken::query()->where('tokenable_id', $userId)->exists());

        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/drivers/{$id}", ['mobile' => '9811100011'])->assertOk()
            ->assertJsonPath('data.driver.login_mobile', '9811100011')->assertJsonPath('data.driver.has_pin', true);
        $this->assertFalse(PersonalAccessToken::query()->where('tokenable_id', $userId)->exists());
        $this->pinLogin('9811100010', '482615')->assertStatus(422)->assertJsonPath('error.code', 'pin_invalid');
        $this->pinLogin('9811100011', '482615')->assertOk();

        // A number another login already has is refused, and nothing changes.
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/drivers/{$id}", ['mobile' => (string) $ctx['staff']->mobile])
            ->assertStatus(422)->assertJsonPath('error.code', 'mobile_in_use');
        $this->assertSame('9811100011', Driver::query()->findOrFail($id)->mobile);
    }

    public function test_one_person_driving_for_two_companies_keeps_one_login(): void
    {
        $first = $this->seedOperationalFleet('UA1');
        $second = $this->seedOperationalFleet('UA2');
        $this->asOwnerJson($first, 'POST', '/api/v1/drivers', $this->driverBody('Shared Driver', '9811100020', ['pin' => '482615', 'pin_confirmation' => '482615']))->assertCreated();
        $users = User::query()->count();
        $id = (int) $this->asOwnerJson($second, 'POST', '/api/v1/drivers', $this->driverBody('Shared Driver', '9811100020', ['pin' => '615937', 'pin_confirmation' => '615937']))
            ->assertCreated()->json('data.driver.id');

        $this->assertSame($users, User::query()->count(), 'The same number is the same login, never a duplicate user.');
        $this->assertSame(2, CompanyMembership::query()->where('user_id', User::query()->where('mobile', '9811100020')->value('id'))->count());
        $this->pinLogin('9811100020', '615937')->assertOk()->assertJsonCount(1, 'data.memberships')
            ->assertJsonPath('data.memberships.0.company.id', $second['company']->id);

        // Its number cannot be moved from one company alone.
        $this->asOwnerJson($second, 'PATCH', "/api/v1/drivers/{$id}", ['mobile' => '9811100021'])
            ->assertStatus(422)->assertJsonPath('error.code', 'login_mobile_shared');
    }

    public function test_disabling_login_ends_sessions_and_a_staff_pin_is_confirmed(): void
    {
        $ctx = $this->seedOperationalFleet('UAD');
        $id = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('Disable Driver', '9811100030', ['pin' => '482615', 'pin_confirmation' => '482615']))
            ->assertCreated()->json('data.driver.id');
        $token = (string) $this->pinLogin('9811100030', '482615')->assertOk()->json('data.token');

        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/drivers/{$id}/pin")->assertOk()->assertJsonPath('data.driver.has_pin', false);
        $this->assertNull(PersonalAccessToken::findToken($token));
        $this->pinLogin('9811100030', '482615')->assertStatus(422)->assertJsonPath('error.code', 'pin_invalid');
        // Older apps send the PIN once; a confirmation that differs is refused.
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$id}/pin", ['pin' => '739158', 'pin_confirmation' => '739258'])->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$id}/pin", ['pin' => '739158'])->assertOk()->assertJsonPath('data.driver.has_pin', true);

        // Staff: mobile and PIN, typed twice.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/memberships/invite', [
            'name' => 'Pin Staff', 'role' => 'office_staff', 'mobile' => '9811100040', 'pin' => '593704', 'pin_confirmation' => '597304',
        ])->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/memberships/invite', [
            'name' => 'Pin Staff', 'role' => 'office_staff', 'mobile' => '9811100040', 'pin' => '593704', 'pin_confirmation' => '593704',
        ])->assertSuccessful();
        $this->pinLogin('9811100040', '593704')->assertOk()->assertJsonPath('data.memberships.0.role', 'office_staff');
    }

    /** The installed app still uses create-login, a single PIN and a pump rate: those requests keep working. */
    public function test_requests_from_the_installed_app_still_work(): void
    {
        $ctx = $this->seedOperationalFleet('UAO');
        $users = User::query()->count();
        $id = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', $this->driverBody('Old App Driver', '9811100050'))
            ->assertCreated()->json('data.driver.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$id}/create-login", ['password' => 'Old-App-Pass-1'])->assertSuccessful();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$id}/pin", ['pin' => '628419'])->assertOk()->assertJsonPath('data.driver.has_pin', true);
        $this->assertSame($users + 1, User::query()->count(), 'One login for the driver, not two.');
        $this->pinLogin('9811100050', '628419')->assertOk();

        // Enabling login again from the new form reuses that login.
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/drivers/{$id}", ['pin' => '815026', 'pin_confirmation' => '815026'])->assertOk();
        $this->assertSame($users + 1, User::query()->count());
        $this->pinLogin('9811100050', '815026')->assertOk();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-pumps', ['name' => 'Old App Pump', 'current_diesel_rate' => '93.40'])
            ->assertCreated()->assertJsonPath('data.fuel_pump.current_diesel_rate', '93.40');
    }
}
