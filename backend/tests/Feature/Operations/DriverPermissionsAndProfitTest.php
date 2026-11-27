<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\DriverAssignmentService;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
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
            ->assertForbidden();
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/trip-expenses/{$expenseId}", ['amount' => '55.00'])->assertForbidden();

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

    public function test_driver_lists_details_and_counts_require_positive_scope(): void
    {
        $ctx = $this->seedOperationalFleet('SC');
        $other = $this->seedOperationalFleet('OUT');
        app(TenantContext::class)->set($ctx['company']->id);
        $base = ['company_id' => $ctx['company']->id, 'vehicle_id' => $ctx['vehicle']->id];
        $ownTrip = Trip::factory()->create($base + ['driver_id' => $ctx['driver']->id]);
        $unassigned = Trip::factory()->create($base);
        $diesel = DieselEntry::factory()->state($base + ['fuel_pump_id' => $ctx['pump']->id]);
        $own = $diesel->create(['driver_id' => $ctx['driver']->id, 'trip_id' => $ownTrip->id]);
        $standalone = $diesel->create(['driver_id' => $ctx['driver']->id]);
        $secondDriver = Driver::factory()->create(['company_id' => $ctx['company']->id]);
        $foreign = $diesel->create(['driver_id' => $secondDriver->id]);
        $noDriver = $diesel->create();
        $otherTrip = $diesel->create(['driver_id' => $ctx['driver']->id, 'trip_id' => $unassigned->id]);
        $otherVehicle = $diesel->create([
            'driver_id' => $ctx['driver']->id,
            'vehicle_id' => Vehicle::factory()->create(['company_id' => $ctx['company']->id])->id,
        ]);
        $expense = TripExpense::factory()->state(['company_id' => $ctx['company']->id, 'expense_category_id' => $ctx['category']->id]);
        $ownExpense = $expense->create(['trip_id' => $ownTrip->id, 'created_by' => $ctx['driverUser']->id]);
        $unassignedExpense = $expense->create(['trip_id' => $unassigned->id]);

        foreach (['/api/v1', '/api/v1/driver'] as $prefix) {
            $this->asDriverJson($ctx, 'GET', "$prefix/diesel-entries")->assertOk()
                ->assertJsonCount(2, 'data.diesel_entries')->assertJsonPath('meta.pagination.total', 2)
                ->assertJsonPath('data.diesel_entries.0.id', $standalone->id)->assertJsonPath('data.diesel_entries.1.id', $own->id);
            $this->asDriverJson($ctx, 'GET', "$prefix/trip-expenses")->assertOk()
                ->assertJsonCount(1, 'data.trip_expenses')->assertJsonPath('data.trip_expenses.0.id', $ownExpense->id);
        }
        $this->asDriverJson($ctx, 'GET', '/api/v1/diesel-entries?trip_id='.$unassigned->id)
            ->assertOk()->assertJsonPath('meta.pagination.total', 0);
        $this->asDriverJson($ctx, 'GET', '/api/v1/trip-expenses?trip_id='.$unassigned->id)
            ->assertOk()->assertJsonPath('meta.pagination.total', 0);
        foreach ([$own, $standalone] as $allowed) {
            $this->asDriverJson($ctx, 'GET', "/api/v1/diesel-entries/{$allowed->id}")
                ->assertOk()->assertJsonPath('data.diesel_entry.amount', '4500.00');
        }
        foreach ([$foreign, $noDriver, $otherVehicle, $otherTrip] as $denied) {
            $this->asDriverJson($ctx, 'GET', "/api/v1/diesel-entries/{$denied->id}")->assertForbidden();
        }
        foreach (['diesel-entries' => $own->id, 'trip-expenses' => $ownExpense->id] as $path => $id) {
            $this->asDriverJson($other, 'GET', "/api/v1/$path/$id")->assertNotFound();
            $this->asStaffJson($ctx, 'GET', "/api/v1/$path/$id")->assertOk();
        }

        // The membership remains active but the verified profile link is gone.
        $ctx['driver']->update(['user_id' => null]);
        foreach (['/api/v1', '/api/v1/driver'] as $prefix) {
            foreach (['diesel-entries' => 'diesel_entries', 'trip-expenses' => 'trip_expenses'] as $path => $key) {
                $this->asDriverJson($ctx, 'GET', "$prefix/$path")->assertOk()
                    ->assertJsonCount(0, "data.$key")->assertJsonPath('meta.pagination.total', 0);
            }
        }
        $this->asDriverJson($ctx, 'GET', "/api/v1/diesel-entries/{$noDriver->id}")->assertForbidden();
        $this->asDriverJson($ctx, 'GET', "/api/v1/trip-expenses/{$unassignedExpense->id}")->assertForbidden();
        $this->asDriverJson($ctx, 'GET', '/api/v1/dashboard/operations')->assertOk()
            ->assertJsonPath('data.operations.diesel_entries_today', 0)->assertJsonPath('data.operations.trip_expenses_today', 0);
    }

    public function test_historical_diesel_is_read_only_and_expenses_follow_author_and_current_trip(): void
    {
        $ctx = $this->seedOperationalFleet('HS');
        $driver = $ctx['driver'];
        $vehicle = $ctx['vehicle'];
        $trip = Trip::factory()->create(['company_id' => $ctx['company']->id, 'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id]);
        $payload = ['vehicle_id' => $vehicle->id, 'trip_id' => $trip->id, 'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '5.000', 'odometer_reading' => '1050.0'];
        $headers = ['Idempotency-Key' => 'driver-fill'];
        $entryId = $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $payload, $headers)
            ->assertCreated()->json('data.diesel_entry.id');
        $this->withoutHeader('Idempotency-Key');
        $detail = "/api/v1/diesel-entries/$entryId";
        $this->asDriverJson($ctx, 'PATCH', $detail, ['notes' => 'current'])->assertOk();
        $foreignVehicle = Vehicle::factory()->create(['company_id' => $ctx['company']->id]);
        $this->asDriverJson($ctx, 'POST', '/api/v1/diesel-entries', array_merge($payload, ['vehicle_id' => $foreignVehicle->id]))->assertForbidden();
        $this->asDriverJson($ctx, 'PATCH', $detail, ['vehicle_id' => $foreignVehicle->id])->assertForbidden();
        $this->asDriverJson($ctx, 'PATCH', $detail, ['driver_id' => 999999])->assertForbidden();
        $expense = ['trip_id' => $trip->id, 'expense_category_id' => $ctx['category']->id, 'amount' => '55.25', 'expense_date' => now()->toDateString()];
        $own = $this->asDriverJson($ctx, 'POST', '/api/v1/driver/trip-expenses', $expense)->assertCreated()->json('data.trip_expense.id');
        $office = $this->asStaffJson($ctx, 'POST', '/api/v1/trip-expenses', $expense)->assertCreated()->json('data.trip_expense.id');
        $this->asDriverJson($ctx, 'GET', "/api/v1/trip-expenses/$own")->assertOk()->assertJsonPath('data.trip_expense.amount', '55.25');
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/trip-expenses/$own", ['notes' => 'own'])->assertOk();
        foreach (['/api/v1', '/api/v1/driver'] as $prefix) {
            $this->asDriverJson($ctx, 'GET', "$prefix/trip-expenses")->assertJsonCount(1, 'data.trip_expenses')->assertJsonPath('data.trip_expenses.0.id', $own);
        }
        foreach (['asOwnerJson', 'asStaffJson'] as $request) {
            $this->$request($ctx, 'GET', '/api/v1/trip-expenses')->assertJsonCount(2, 'data.trip_expenses');
            $this->$request($ctx, 'GET', "/api/v1/trip-expenses/$office")->assertOk();
            $this->$request($ctx, 'GET', $detail)->assertOk();
        }
        $this->travel(1)->minutes();
        app(TenantContext::class)->set($ctx['company']->id);
        app(DriverAssignmentService::class)->unassign($vehicle);
        $this->asDriverJson($ctx, 'GET', $detail)->assertOk()->assertJsonPath('data.diesel_entry.amount', '450.00');
        $this->asDriverJson($ctx, 'PATCH', $detail, ['notes' => 'historical'])->assertForbidden();
        $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $payload, $headers)->assertForbidden();
        $this->withoutHeader('Idempotency-Key');
        $this->asDriverJson($ctx, 'POST', '/api/v1/diesel-entries', $payload)->assertForbidden();
        $this->asDriverJson($ctx, 'POST', '/api/v1/trip-expenses', $expense)->assertForbidden();
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/trip-expenses/$own", ['amount' => '5.00'])->assertForbidden();
        // A later assignment to the same vehicle cannot reopen an old fill for editing.
        $this->travel(1)->minutes();
        app(TenantContext::class)->set($ctx['company']->id);
        app(DriverAssignmentService::class)->assign($vehicle, $driver);
        $this->asDriverJson($ctx, 'PATCH', $detail, ['notes' => 'new assignment'])->assertForbidden();
        $this->asDriverJson($ctx, 'GET', $detail)->assertOk();
        $trip->update(['driver_id' => null]);
        $this->asDriverJson($ctx, 'GET', "/api/v1/trip-expenses/$own")->assertForbidden();
    }
}
