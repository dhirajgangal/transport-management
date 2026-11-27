<?php

namespace Database\Factories;

use App\Domain\Trips\Enums\TripStopType;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripStop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TripStop>
 */
class TripStopFactory extends Factory
{
    protected $model = TripStop::class;

    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'company_id' => fn (array $attrs) => Trip::query()->find($attrs['trip_id'])?->company_id,
            'sequence' => 1,
            'stop_type' => TripStopType::Load,
            'location_name_snapshot' => fake()->city(),
        ];
    }
}
