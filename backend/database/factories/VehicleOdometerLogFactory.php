<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleOdometerLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleOdometerLog>
 */
class VehicleOdometerLogFactory extends Factory
{
    protected $model = VehicleOdometerLog::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'company_id' => fn (array $attrs) => Vehicle::query()->find($attrs['vehicle_id'])?->company_id,
            'reading' => '1000.0',
            'previous_reading' => '900.0',
            'recorded_at' => now(),
            'source' => OdometerSource::Manual,
            'is_correction' => false,
        ];
    }
}
