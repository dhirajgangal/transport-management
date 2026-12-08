<?php

namespace Tests\Feature\Auth;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class PinSignInTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    private const MOBILE = '9812345670';

    protected function setUp(): void
    {
        parent::setUp();
        // The route throttle is covered on its own; here the per-number lock is what is tested.
        $this->withoutMiddleware(ThrottleRequests::class);
        RateLimiter::clear('pin-login');
    }

    private function pinLogin(string $pin, string $mobile = self::MOBILE, array $extra = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '', 'X-Company-Id' => ''])
            ->postJson('/api/v1/auth/mobile/pin-login', ['mobile' => $mobile, 'pin' => $pin] + $extra);
    }

    private function bearer(string $token, string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers + ['Authorization' => 'Bearer '.$token, 'X-Company-Id' => ''])->json($method, $uri, $data);
    }

    private function driverWithPin(string $prefix = 'PN', string $pin = '482615'): array
    {
        $ctx = $this->seedOperationalFleet($prefix);
        $ctx['driverUser']->forceFill(['mobile' => self::MOBILE])->save();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => $pin])
            ->assertOk()->assertJsonPath('data.driver.has_pin', true);

        return $ctx;
    }

    public function test_driver_signs_in_with_mobile_and_pin_and_the_pin_is_not_stored_readably(): void
    {
        $ctx = $this->driverWithPin();
        $membership = CompanyMembership::query()->where('user_id', $ctx['driverUser']->id)->first();
        $this->assertNotSame('482615', $membership->pin_hash);
        $this->assertStringStartsWith('$2y$', $membership->pin_hash);

        $login = $this->pinLogin('482615', '+91 98123 45670')->assertOk()
            ->assertJsonPath('data.memberships.0.role', 'driver')->assertJsonCount(1, 'data.memberships');
        $token = $login->json('data.token');
        $this->bearer($token, 'GET', '/api/v1/trips')->assertOk();
        $this->bearer($token, 'POST', '/api/v1/me/password', [
            'current_password' => 'x', 'password' => 'NewPassw0rd!', 'password_confirmation' => 'NewPassw0rd!',
        ])->assertForbidden();
        // Phones without a UUID generator send this form of device id.
        $this->pinLogin('482615', '+91 98123 45670', ['device_uuid' => 'device-1796716509478'])->assertOk();
        // The existing password sign-in is untouched.
        $this->assertSame($ctx['driverUser']->password, User::query()->find($ctx['driverUser']->id)->password);
    }

    public function test_wrong_unknown_and_locked_numbers_are_answered_alike(): void
    {
        $this->driverWithPin();
        foreach ([self::MOBILE, '9000000001'] as $mobile) {
            for ($i = 0; $i < 4; $i++) {
                $this->pinLogin('739158', $mobile)->assertStatus(422)->assertJsonPath('error.code', 'pin_invalid');
            }
            $this->pinLogin('739158', $mobile)->assertStatus(429)->assertJsonPath('error.code', 'pin_locked');
        }
        // Locked: even the right PIN waits.
        $this->pinLogin('482615')->assertStatus(429);
        $this->travel(16)->minutes();
        $this->pinLogin('482615')->assertOk();
    }

    public function test_pin_session_cannot_reach_another_company_of_the_same_person(): void
    {
        $a = $this->driverWithPin('PA', '482615');
        $b = $this->seedOperationalFleet('PB');
        CompanyMembership::query()->create([
            'company_id' => $b['company']->id, 'user_id' => $a['driverUser']->id,
            'role' => 'office_staff', 'status' => 'active', 'accepted_at' => now(),
        ]);

        $token = $this->pinLogin('482615')->assertOk()->json('data.token');
        $this->bearer($token, 'GET', '/api/v1/memberships')->assertOk()->assertJsonCount(1, 'data.memberships');
        $this->bearer($token, 'GET', '/api/v1/me')->assertOk()->assertJsonCount(1, 'data.memberships');
        $this->bearer($token, 'POST', '/api/v1/memberships/select', ['company_id' => $b['company']->id])->assertForbidden();
        $this->bearer($token, 'GET', '/api/v1/trips', [], ['X-Company-Id' => (string) $b['company']->id])->assertForbidden();
        $this->pinLogin('482615', self::MOBILE, ['company_id' => $b['company']->id])->assertStatus(422);
    }

    public function test_two_companies_with_the_same_pin_are_named_only_after_the_pin(): void
    {
        $a = $this->driverWithPin('PC');
        $b = $this->seedOperationalFleet('PD');
        $second = CompanyMembership::query()->create([
            'company_id' => $b['company']->id, 'user_id' => $a['driverUser']->id,
            'role' => 'office_staff', 'status' => 'active', 'accepted_at' => now(),
        ]);
        app(PinAccessService::class)->set($second, '482615', $b['owner']);

        $this->pinLogin('135790')->assertStatus(422)->assertJsonMissingPath('data.choose_company');
        $this->pinLogin('482615')->assertOk()->assertJsonCount(2, 'data.choose_company')->assertJsonMissingPath('data.token');
        $this->pinLogin('482615', self::MOBILE, ['company_id' => $b['company']->id])
            ->assertOk()->assertJsonPath('data.memberships.0.role', 'office_staff');
    }

    public function test_reset_removal_and_archiving_end_pin_sessions(): void
    {
        $ctx = $this->driverWithPin('PE');
        $token = $this->pinLogin('482615')->json('data.token');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '593704'])->assertOk();
        $this->bearer($token, 'GET', '/api/v1/trips')->assertUnauthorized();
        $this->pinLogin('482615')->assertStatus(422);

        $token = $this->pinLogin('593704')->assertOk()->json('data.token');
        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/drivers/{$ctx['driver']->id}/pin")
            ->assertOk()->assertJsonPath('data.driver.has_pin', false);
        $this->bearer($token, 'GET', '/api/v1/trips')->assertUnauthorized();
        $this->pinLogin('593704')->assertStatus(422);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '593704'])->assertOk();
        $token = $this->pinLogin('593704')->json('data.token');
        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/drivers/{$ctx['driver']->id}")->assertOk();
        $this->bearer($token, 'GET', '/api/v1/trips')->assertUnauthorized();
        $this->assertSame(0, PersonalAccessToken::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_owner_adds_staff_with_mobile_and_pin_only(): void
    {
        $ctx = $this->seedOperationalFleet('PF');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/memberships/invite', [
            'name' => 'Office QA', 'mobile' => '9876501234', 'role' => 'office_staff', 'pin' => '730592',
        ])->assertCreated();
        $this->assertNull(User::query()->where('mobile', '9876501234')->value('email'));
        $this->pinLogin('730592', '9876501234')->assertOk()->assertJsonPath('data.memberships.0.role', 'office_staff');
        $member = collect($this->asOwnerJson($ctx, 'GET', '/api/v1/memberships/team')->json('data.members'))
            ->firstWhere('mobile', '9876501234');
        $this->assertTrue($member['has_pin']);
        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/memberships/{$member['id']}")->assertOk();
        $this->pinLogin('730592', '9876501234')->assertStatus(422);
    }

    public function test_weak_pins_owners_and_unauthorised_callers_are_refused(): void
    {
        $ctx = $this->seedOperationalFleet('PG');
        $ctx['driverUser']->forceFill(['mobile' => self::MOBILE])->save();
        foreach (['000000', '123456', '654321', '121212', '112233', '123123', '981234', '345670'] as $weak) {
            $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => $weak])
                ->assertStatus(422)->assertJsonPath('error.code', 'pin_weak');
        }
        $this->asDriverJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '482615'])->assertForbidden();
        $owner = CompanyMembership::query()->where('company_id', $ctx['company']->id)->where('role', 'owner')->first();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/memberships/{$owner->id}/pin", ['pin' => '482615'])
            ->assertStatus(422)->assertJsonPath('error.code', 'pin_not_allowed');
        $staff = CompanyMembership::query()->where('company_id', $ctx['company']->id)->where('role', 'office_staff')->first();
        $this->asStaffJson($ctx, 'POST', "/api/v1/memberships/{$staff->id}/pin", ['pin' => '482615'])->assertForbidden();

        // Another company's owner cannot touch this company's driver or member.
        $other = $this->seedOperationalFleet('PH');
        $this->asOwnerJson($other, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '482615'])->assertNotFound();
        $this->asOwnerJson($other, 'POST', "/api/v1/memberships/{$staff->id}/pin", ['pin' => '482615'])->assertNotFound();
    }

    public function test_guessing_from_another_phone_does_not_lock_out_the_drivers_own_phone(): void
    {
        $ctx = $this->driverWithPin();
        $own = ['device_uuid' => '7a0c9c1e-1111-4111-8111-000000000001'];
        $this->pinLogin('482615', self::MOBILE, $own)->assertOk();

        // Someone else guesses on their own phone until the number is locked.
        $stranger = ['device_uuid' => '7a0c9c1e-2222-4222-8222-000000000002'];
        for ($i = 0; $i < 4; $i++) {
            $this->pinLogin('739158', self::MOBILE, $stranger)->assertStatus(422);
        }
        $this->pinLogin('739158', self::MOBILE, $stranger)->assertStatus(429);
        $this->pinLogin('482615', self::MOBILE, $stranger)->assertStatus(429);
        $this->pinLogin('482615')->assertStatus(429);

        // The driver's own phone still signs in, and the stranger stays locked.
        $this->pinLogin('482615', self::MOBILE, $own)->assertOk();
        $this->pinLogin('482615', self::MOBILE, $stranger)->assertStatus(429);

        // The known phone has its own limit, so guessing on it is capped as well.
        for ($i = 0; $i < 4; $i++) {
            $this->pinLogin('739158', self::MOBILE, $own)->assertStatus(422);
        }
        $this->pinLogin('739158', self::MOBILE, $own)->assertStatus(429);

        // A new PIN from the company forgets the known phones.
        $this->assertSame(1, DB::table('pin_known_devices')->count());
        $this->asOwnerJson($ctx, 'POST', "/api/v1/drivers/{$ctx['driver']->id}/pin", ['pin' => '593704'])->assertOk();
        $this->assertSame(0, DB::table('pin_known_devices')->count());
        $this->pinLogin('593704', self::MOBILE, $own)->assertOk();
    }

    public function test_pins_survive_an_application_key_rotation_and_move_to_a_pin_key(): void
    {
        $ctx = $this->driverWithPin();
        $oldKey = (string) config('app.key');
        $membership = CompanyMembership::query()->where('user_id', $ctx['driverUser']->id)->firstOrFail();
        $this->assertNull($membership->pin_key_id);

        // APP_KEY rotated with the old key kept in APP_PREVIOUS_KEYS: the PIN still works.
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$oldKey]]);
        $this->pinLogin('482615')->assertOk();

        // A dedicated PIN key is introduced: the next sign-in stores the PIN with it.
        config(['pin.keys' => ['p1' => str_repeat('a', 64)], 'pin.current' => 'p1']);
        $this->pinLogin('482615')->assertOk();
        $this->assertSame('p1', $membership->fresh()->pin_key_id);

        // From then on the application key can change freely.
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => []]);
        $this->pinLogin('482615')->assertOk();
        $this->pinLogin('739158')->assertStatus(422)->assertJsonPath('error.code', 'pin_invalid');
        $this->artisan('pin:keys')->assertSuccessful();
    }
}
