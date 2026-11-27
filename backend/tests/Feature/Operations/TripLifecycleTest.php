<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TripLifecycleTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_full_lifecycle_draft_to_verified(): void
    {
        $ctx = $this->seedOperationalFleet('TL');

        $create = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '10000.00',
            'planned_start_date' => now()->toDateString(),
        ])
            ->assertCreated()
            ->json('data.trip');

        $this->assertSame('draft', $create['status']);
        $tripId = $create['id'];

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/assign", [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.trip.status', 'assigned')
            ->assertJsonPath('data.trip.vehicle_registration_snapshot', $ctx['vehicle']->registration_number);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '1000.0',
        ])
            ->assertOk()
            ->assertJsonPath('data.trip.status', 'in_progress');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '1120.0',
        ])
            ->assertOk()
            ->assertJsonPath('data.trip.status', 'completed');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/verify")
            ->assertOk()
            ->assertJsonPath('data.trip.status', 'verified');

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/status-history")
            ->assertOk()
            ->assertJsonCount(5, 'data.status_history');
    }

    public function test_invalid_transition_rejected(): void
    {
        $ctx = $this->seedOperationalFleet('TI');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['freight_amount' => '100.00'])
            ->assertCreated()
            ->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", ['odometer_end' => '1100'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');
    }

    public function test_cancel_preserves_diesel_and_expenses(): void
    {
        $ctx = $this->seedOperationalFleet('TC');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '5000.00',
        ])
            ->assertCreated()
            ->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '10.000',
            'odometer_reading' => '1005.0',
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '200.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/cancel", [
            'reason' => 'Customer cancelled load',
        ])
            ->assertOk()
            ->assertJsonPath('data.trip.status', 'cancelled');

        $this->assertSame(1, DieselEntry::query()->where('trip_id', $tripId)->count());
        $this->assertSame(1, TripExpense::query()->where('trip_id', $tripId)->count());
        $this->assertSame(TripStatus::Cancelled, Trip::query()->find($tripId)?->status);
    }

    public function test_assign_requires_open_driver_vehicle_assignment(): void
    {
        $ctx = $this->seedOperationalFleet('TA');
        $otherVehicle = Vehicle::factory()->create([
            'company_id' => $ctx['company']->id,
            'current_odometer' => '500.0',
        ]);

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['freight_amount' => '100.00'])
            ->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/assign", [
            'vehicle_id' => $otherVehicle->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertStatus(422);
    }
}
