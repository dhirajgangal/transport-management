<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\VehicleOdometerLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class DieselAndOdometerTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_diesel_amount_is_litres_times_pump_rate_snapshot(): void
    {
        $ctx = $this->seedOperationalFleet('DM');

        $entry = $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '12.500',
            'odometer_reading' => '1010.0',
        ])
            ->assertCreated()
            ->json('data.diesel_entry');

        $this->assertSame('90.00', $entry['rate_per_litre']);
        $this->assertSame('1125.00', $entry['amount']);
        $this->assertFalse($entry['rate_overridden']);
    }

    /** Client UAT: the rate on the bill is saved as it is; no reason is asked. An older app's reason is still kept. */
    public function test_a_different_bill_rate_needs_no_reason(): void
    {
        $ctx = $this->seedOperationalFleet('DO');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '10.000',
            'rate_per_litre' => '95.00',
            'odometer_reading' => '1005.0',
        ])->assertCreated()->assertJsonPath('data.diesel_entry.rate_overridden', true);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '10.000',
            'rate_per_litre' => '95.00',
            'rate_override_reason' => 'Pump board rate differed',
            'odometer_reading' => '1010.0',
        ])
            ->assertCreated()
            ->assertJsonPath('data.diesel_entry.amount', '950.00')
            ->assertJsonPath('data.diesel_entry.rate_overridden', true);
    }

    public function test_odometer_rejects_decreasing_reading_without_correction(): void
    {
        $ctx = $this->seedOperationalFleet('OD');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '5.000',
            'odometer_reading' => '1050.0',
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '5.000',
            'odometer_reading' => '1040.0',
        ])->assertStatus(422);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/vehicles/'.$ctx['vehicle']->id.'/odometer-logs', [
            'reading' => '1030.0',
            'is_correction' => true,
            'correction_reason' => 'Meter rolled back after workshop',
        ])->assertCreated();

        $log = VehicleOdometerLog::query()->where('vehicle_id', $ctx['vehicle']->id)
            ->where('is_correction', true)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('1050.0', (string) $log->previous_reading);
        $this->assertSame('1030.0', (string) $log->reading);
    }

    public function test_full_tank_mileage_calculation(): void
    {
        $ctx = $this->seedOperationalFleet('FM');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '100.000',
            'odometer_reading' => '1000.0',
            'is_full_tank' => true,
            'filled_at' => now()->subDays(2)->toIso8601String(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '20.000',
            'odometer_reading' => '1200.0',
            'is_full_tank' => false,
            'filled_at' => now()->subDay()->toIso8601String(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '30.000',
            'odometer_reading' => '1500.0',
            'is_full_tank' => true,
            'filled_at' => now()->toIso8601String(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'GET', '/api/v1/vehicles/'.$ctx['vehicle']->id.'/fuel-mileage')
            ->assertOk()
            ->assertJsonPath('data.fuel_mileage.distance_km', '500.0')
            ->assertJsonPath('data.fuel_mileage.litres_consumed', '50.000')
            ->assertJsonPath('data.fuel_mileage.km_per_litre', '10.000');
    }
}
