<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class DriverPermissionsAndProfitTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_driver_cannot_see_freight_or_profit_preview(): void
    {
        $ctx = $this->seedOperationalFleet('DP');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'party_id' => $ctx['party']->id,
            'freight_amount' => '15000.00',
        ])
            ->assertCreated()
            ->json('data.trip.id');

        $trip = $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}")
            ->assertOk()
            ->json('data.trip');

        $this->assertArrayNotHasKey('freight_amount', $trip);

        $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}/profit-preview")
            ->assertForbidden();

        $this->asDriverJson($ctx, 'GET', '/api/v1/driver/trips')
            ->assertOk()
            ->assertJsonCount(1, 'data.trips');
    }

    public function test_owner_profit_preview_formula(): void
    {
        $ctx = $this->seedOperationalFleet('PP');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '10000.00',
        ])->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '10.000',
            'odometer_reading' => '1010.0',
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '500.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/profit-preview")
            ->assertOk()
            ->assertJsonPath('data.profit_preview.freight_amount', '10000.00')
            ->assertJsonPath('data.profit_preview.diesel_amount', '900.00')
            ->assertJsonPath('data.profit_preview.expense_amount', '500.00')
            ->assertJsonPath('data.profit_preview.profit_amount', '8600.00');

        $this->asStaffJson($ctx, 'GET', "/api/v1/trips/{$tripId}/profit-preview")
            ->assertForbidden();
    }

    public function test_cross_company_trip_isolation(): void
    {
        $a = $this->seedOperationalFleet('IA');
        $b = $this->seedOperationalFleet('IB');

        app(TenantContext::class)->set($a['company']->id);
        $trip = Trip::factory()->create([
            'company_id' => $a['company']->id,
            'freight_amount' => '100.00',
        ]);

        $this->actingAsMobile($b['owner'], $b['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $b['company']->id)
            ->getJson('/api/v1/trips/'.$trip->id)
            ->assertNotFound();
    }

    public function test_driver_cannot_open_another_drivers_trip_expense(): void
    {
        $ctx = $this->seedOperationalFleet('EX');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->json('data.trip.id');

        $expenseId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '125.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip_expense.id');

        $this->asDriverJson($ctx, 'GET', "/api/v1/trip-expenses/{$expenseId}")
            ->assertOk()
            ->assertJsonPath('data.trip_expense.amount', '125.00');

        $otherUser = User::factory()->create();
        CompanyMembership::factory()->create([
            'company_id' => $ctx['company']->id,
            'user_id' => $otherUser->id,
            'role' => TenantRole::Driver,
            'status' => MembershipStatus::Active,
        ]);
        Driver::factory()->create([
            'company_id' => $ctx['company']->id,
            'user_id' => $otherUser->id,
        ]);

        $this->actingAsMobile($otherUser, $ctx['company'], TenantRole::Driver);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->json('GET', "/api/v1/trip-expenses/{$expenseId}")
            ->assertForbidden();
    }
}
