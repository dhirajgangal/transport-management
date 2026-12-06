<?php

namespace Tests\Feature\Masters;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class DriverLoginAndBusinessDateTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    /**
     * @param  array<string, mixed>  $tenant
     */
    private function owner(array $tenant): static
    {
        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);

        return $this->withHeader('X-Company-Id', (string) $tenant['company']->id);
    }

    public function test_driver_with_login_and_email_is_created_atomically(): void
    {
        $tenant = $this->createTenantWithRoles('DL');

        $this->owner($tenant)->postJson('/api/v1/drivers', [
            'name' => 'Ramesh', 'mobile' => '9000011111', 'email' => 'ramesh@example.test',
            'create_login' => true, 'password' => 'Secret123!',
        ])->assertCreated();

        $user = User::query()->where('mobile', '9000011111')->firstOrFail();
        $this->assertSame('ramesh@example.test', $user->email);
        $driver = Driver::withoutGlobalScopes()->where('mobile', '9000011111')->firstOrFail();
        $this->assertSame($user->id, $driver->user_id);
        $this->assertSame($tenant['company']->id, $driver->company_id);
        $this->assertSame(1, CompanyMembership::query()->where('user_id', $user->id)
            ->where('company_id', $tenant['company']->id)->where('role', TenantRole::Driver)->count());
    }

    public function test_duplicate_email_is_rejected_without_orphans(): void
    {
        $tenant = $this->createTenantWithRoles('DE');
        User::factory()->create(['email' => 'taken@example.test']);

        $this->owner($tenant)->postJson('/api/v1/drivers', [
            'name' => 'Ramesh', 'mobile' => '9000022222', 'email' => 'taken@example.test',
            'create_login' => true, 'password' => 'Secret123!',
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertNull(User::query()->where('mobile', '9000022222')->first());
        $this->assertSame(0, Driver::withoutGlobalScopes()->where('mobile', '9000022222')->count());
    }

    public function test_login_for_a_non_driver_member_or_foreign_user_id_is_refused(): void
    {
        $tenant = $this->createTenantWithRoles('DN');
        $stranger = User::factory()->create();

        $this->owner($tenant)->postJson('/api/v1/drivers', [
            'name' => 'Clash', 'mobile' => (string) $tenant['staff']->mobile,
            'create_login' => true, 'password' => 'Secret123!',
        ])->assertStatus(422)->assertJsonValidationErrors('mobile');

        $this->owner($tenant)->postJson('/api/v1/drivers', [
            'name' => 'Linked', 'mobile' => '9000033333', 'user_id' => $stranger->id,
        ])->assertStatus(422)->assertJsonValidationErrors('user_id');

        $this->assertSame(0, Driver::withoutGlobalScopes()->whereIn('mobile', [(string) $tenant['staff']->mobile, '9000033333'])->count());
    }

    public function test_business_date_uses_the_company_timezone_at_indian_midnight(): void
    {
        $tenant = $this->createTenantWithRoles('BD');
        $tenant['company']->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        app(TenantContext::class)->set($tenant['company']->id);

        // 18:29 UTC is 23:59 on the same Indian day; 18:30 UTC is already the next day.
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(18, 29, 0)->utc());
        $this->assertSame('2026-12-05', BusinessDate::today());
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(18, 30, 0)->utc());
        $this->assertSame('2026-12-06', BusinessDate::today());

        // Month boundary: 30 Nov 19:00 UTC is 1 Dec in India.
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(19, 0, 0)->utc());
        $this->assertSame('2026-12-01', BusinessDate::today());
        $this->assertSame('2026-12-01', BusinessDate::monthStart());
        $this->assertSame('2026-12-31', BusinessDate::monthEnd());

        // A company in another timezone reads its own day.
        $tenant['company']->forceFill(['timezone' => 'America/New_York'])->save();
        $this->assertSame('2026-11-30', BusinessDate::today());
    }

    public function test_dashboard_today_and_month_counts_follow_indian_dates(): void
    {
        $tenant = $this->createTenantWithRoles('DB');
        $tenant['company']->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        app(TenantContext::class)->set($tenant['company']->id);
        $vehicle = Vehicle::factory()->create(['company_id' => $tenant['company']->id]);

        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(19, 0, 0)->utc());
        DieselEntry::factory()->create(['vehicle_id' => $vehicle->id, 'company_id' => $tenant['company']->id, 'filled_on' => '2026-12-01', 'amount' => '1000.00']);
        DieselEntry::factory()->create(['vehicle_id' => $vehicle->id, 'company_id' => $tenant['company']->id, 'filled_on' => '2026-11-30', 'amount' => '500.00']);

        $this->owner($tenant)->getJson('/api/v1/dashboard/operations')->assertOk()
            ->assertJsonPath('data.operations.diesel_entries_today', 1)
            ->assertJsonPath('data.operations.diesel_amount_mtd', '1000.00');
    }

    public function test_payables_as_of_defaults_to_the_indian_date(): void
    {
        $tenant = $this->createTenantWithRoles('PA');
        $tenant['company']->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(19, 0, 0)->utc());

        $response = $this->owner($tenant)->getJson('/api/v1/accounting/reports/payables')->assertOk();
        $this->assertSame('2026-12-01', $response->json('data.payables_report.as_of'));

        $this->owner($tenant)->getJson('/api/v1/accounting/reports/payables?as_of=2026-11-30')->assertOk();
    }
}
