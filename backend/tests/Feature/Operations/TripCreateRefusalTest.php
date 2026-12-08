<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** UAT-020: a new trip must save, and a refusal must say which field and why. */
class TripCreateRefusalTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    private const NOTES = "૫૦ કિલોની ૨૦૦ બેગ\n૨૫ કિલોની ૧૦૦ બેગ\nવજન 12.5 ટન";

    public function test_the_installed_apps_request_saves_with_a_typed_amount_and_gujarati_notes(): void
    {
        $ctx = $this->seedOperationalFleet('TRIP');
        // Exactly what the distributed APK sends: ids as strings, no loading or unloading details.
        foreach (['23100', '23,100', '₹ 23,100.00', '૨૩૧૦૦', '23100.'] as $typed) {
            $id = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
                'vehicle_id' => (string) $ctx['vehicle']->id, 'driver_id' => (string) $ctx['driver']->id,
                'party_id' => (string) $ctx['party']->id, 'freight_amount' => $typed, 'notes' => self::NOTES,
                'client_uuid' => (string) Str::uuid(),
            ])->assertCreated()
                ->assertJsonPath('data.trip.freight_amount', '23100.00')
                ->assertJsonPath('data.trip.notes', self::NOTES)
                ->json('data.trip.id');
            $this->assertSame(1, TripLoad::query()->where('trip_id', $id)->count());
        }
    }

    public function test_a_refusal_names_the_field_leaves_nothing_behind_and_can_be_retried(): void
    {
        $ctx = $this->seedOperationalFleet('REFUSE');
        $driver = Driver::factory()->create(['company_id' => $ctx['company']->id]);
        $vehicle = Vehicle::factory()->create(['company_id' => $ctx['company']->id]);
        $base = ['party_id' => $ctx['party']->id, 'freight_amount' => '23100'];
        $post = fn (array $body, string $key) => $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', $body + $base, ['Idempotency-Key' => $key]);

        // Neither is linked to anyone.
        $post(['vehicle_id' => $vehicle->id, 'driver_id' => $driver->id], 'k1')->assertStatus(422)
            ->assertJsonPath('error.code', 'driver_not_linked')->assertJsonStructure(['error' => ['details' => ['driver_id']]]);
        // The vehicle already has another driver.
        $post(['vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $driver->id], 'k2')->assertStatus(422)
            ->assertJsonPath('error.code', 'assignment_conflict')->assertJsonStructure(['error' => ['details' => ['driver_id']]]);
        $post(['freight_amount' => '12,5'], 'k3')->assertStatus(422)->assertJsonValidationErrorFor('freight_amount');

        $elsewhere = $this->seedOperationalFleet('OTHER');
        $foreign = Location::factory()->create(['company_id' => $elsewhere['company']->id]);
        $post(['origin_location_id' => $foreign->id], 'k4')->assertStatus(422)
            ->assertJsonPath('error.code', 'choice_missing')->assertJsonStructure(['error' => ['details' => ['origin_location_id']]]);

        $this->assertSame(0, Trip::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, TripLoad::query()->withoutGlobalScopes()->count());

        // Link them, then save once; pressing Save again returns the same trip.
        $this->asOwnerJson($ctx, 'POST', "/api/v1/vehicles/{$vehicle->id}/assign-driver", ['driver_id' => $driver->id])->assertCreated();
        $good = ['vehicle_id' => $vehicle->id, 'driver_id' => $driver->id];
        $first = $post($good, 'k5')->assertCreated()->json('data.trip.id');
        $post($good, 'k5')->assertCreated()->assertJsonPath('data.trip.id', $first);
        $this->assertSame(1, Trip::query()->withoutGlobalScopes()->count());
    }

    public function test_loads_of_a_round_trip_save_by_every_basis_and_name_the_wrong_field(): void
    {
        $ctx = $this->seedOperationalFleet('LOADS');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [])->assertCreated()->json('data.trip.id');
        $add = fn (array $load) => $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/$trip/loads", $load + [
            'origin_name_snapshot' => 'A', 'destination_name_snapshot' => 'B',
        ]);

        $add(['freight_basis' => 'fixed', 'freight_amount' => '23,100'])->assertCreated()->assertJsonPath('data.load.freight_amount', '23100.00');
        $add(['freight_basis' => 'quantity_rate', 'quantity' => '12.5', 'rate' => '1,000'])->assertCreated()->assertJsonPath('data.load.freight_amount', '12500.00');
        $add(['freight_basis' => 'distance_rate', 'distance_km' => '450', 'rate' => '40'])->assertCreated()->assertJsonPath('data.load.freight_amount', '18000.00');
        $add(['is_empty_travel' => true])->assertCreated();

        $add(['freight_basis' => 'quantity_rate', 'rate' => '10'])->assertStatus(422)->assertJsonPath('error.code', 'freight_inputs_missing')->assertJsonStructure(['error' => ['details' => ['quantity']]]);
        $add(['freight_basis' => 'fixed', 'freight_amount' => 'abc'])->assertStatus(422)->assertJsonValidationErrorFor('freight_amount');
        $add(['freight_basis' => 'fixed', 'freight_amount' => '1', 'quantity' => '1.23456'])->assertStatus(422)->assertJsonValidationErrorFor('quantity');

        $this->assertSame([1, 2, 3, 4], TripLoad::query()->where('trip_id', $trip)->orderBy('sequence')->pluck('sequence')->map(fn ($s) => (int) $s)->all());
        $this->assertSame('53600.00', (string) Trip::query()->findOrFail($trip)->freight_amount);
    }
}
