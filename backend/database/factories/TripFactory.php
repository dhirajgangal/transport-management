<?php

namespace Database\Factories;

use App\Domain\Tenancy\Models\Company;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    protected $model = Trip::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'trip_number' => 'T'.fake()->unique()->numerify('######'),
            'status' => TripStatus::Draft,
            'freight_amount' => '0.00',
            'planned_start_date' => now()->toDateString(),
        ];
    }
}
