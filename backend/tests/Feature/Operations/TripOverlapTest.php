<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\DriverAssignmentService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Services\TripOverlapGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TripOverlapTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_multiple_draft_trips_allowed_for_same_vehicle(): void
    {
        $ctx = $this->seedOperationalFleet('OD');

        $a = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip');

        $b = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '200.00',
        ])->assertCreated()->json('data.trip');

        $this->assertSame('assigned', $a['status']);
        $this->assertSame('assigned', $b['status']);
    }

    public function test_multiple_loads_allowed_on_one_active_trip(): void
    {
        $ctx = $this->seedOperationalFleet('OL');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'party_id' => $ctx['party']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '1000.0',
        ])->assertOk()->assertJsonPath('data.trip.status', 'in_progress');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'freight_basis' => 'fixed',
            'freight_amount' => '2500.00',
            'party_id' => $ctx['party']->id,
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/loads")
            ->assertOk()
            ->assertJsonCount(2, 'data.loads');
    }

    public function test_second_active_trip_rejected(): void
    {
        $ctx = $this->seedOperationalFleet('OR');

        $firstId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$firstId}/start", [
            'odometer_start' => '1000.0',
        ])->assertOk();

        $secondId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '200.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$secondId}/start", [
            'odometer_start' => '1000.0',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'trip_overlap_conflict')
            ->assertJsonPath('error.details.active_trip_id', $firstId);
    }

    public function test_start_allowed_after_completion(): void
    {
        $ctx = $this->seedOperationalFleet('OC');

        $firstId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$firstId}/start", ['odometer_start' => '1000.0'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$firstId}/complete", ['odometer_end' => '1100.0'])->assertOk();

        $secondId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '200.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$secondId}/start", ['odometer_start' => '1100.0'])
            ->assertOk()
            ->assertJsonPath('data.trip.status', 'in_progress');
    }

    public function test_start_allowed_after_cancellation(): void
    {
        $ctx = $this->seedOperationalFleet('OX');

        $firstId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$firstId}/start", ['odometer_start' => '1000.0'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$firstId}/cancel", ['reason' => 'Weather'])->assertOk();

        $secondId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '200.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$secondId}/start", ['odometer_start' => '1000.0'])
            ->assertOk();
    }

    public function test_concurrent_start_requests_serialize_with_lock(): void
    {
        $ctx = $this->seedOperationalFleet('OQ');

        $firstId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $secondId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '200.00',
        ])->assertCreated()->json('data.trip.id');

        // Simulate a race: hold the vehicle lock while starting the first trip, then assert the second start fails.
        DB::transaction(function () use ($ctx, $firstId): void {
            DB::table('vehicles')->where('id', $ctx['vehicle']->id)->lockForUpdate()->first();
            $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$firstId}/start", [
                'odometer_start' => '1000.0',
            ])->assertOk();
        });

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$secondId}/start", [
            'odometer_start' => '1000.0',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'trip_overlap_conflict');

        $this->assertSame(1, Trip::query()
            ->where('vehicle_id', $ctx['vehicle']->id)
            ->where('status', TripStatus::InProgress)
            ->count());
    }

    public function test_different_vehicles_can_be_in_progress_independently(): void
    {
        $ctx = $this->seedOperationalFleet('OV');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        $vehicle2 = Vehicle::factory()->create([
            'company_id' => $ctx['company']->id,
            'opening_odometer' => '500.0',
            'current_odometer' => '500.0',
        ]);
        $driver2 = Driver::factory()->create(['company_id' => $ctx['company']->id]);
        app(DriverAssignmentService::class)->assign($vehicle2, $driver2, $ctx['owner']);

        $trip1 = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $trip2 = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $vehicle2->id,
            'driver_id' => $driver2->id,
            'freight_amount' => '200.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip1}/start", ['odometer_start' => '1000.0'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip2}/start", ['odometer_start' => '500.0'])->assertOk();
    }

    public function test_overlap_guard_is_tenant_isolated(): void
    {
        $a = $this->seedOperationalFleet('OA');
        $b = $this->seedOperationalFleet('OB');

        $tripA = $this->asOwnerJson($a, 'POST', '/api/v1/trips', [
            'vehicle_id' => $a['vehicle']->id,
            'driver_id' => $a['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($a, 'POST', "/api/v1/trips/{$tripA}/start", ['odometer_start' => '1000.0'])->assertOk();

        $tripB = $this->asOwnerJson($b, 'POST', '/api/v1/trips', [
            'vehicle_id' => $b['vehicle']->id,
            'driver_id' => $b['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($b, 'POST', "/api/v1/trips/{$tripB}/start", ['odometer_start' => '1000.0'])->assertOk();

        $this->assertSame([], app(TripOverlapGuard::class)->findViolations());
    }
}
