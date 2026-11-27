<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Route;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Route>
 */
class RouteFactory extends Factory
{
    protected $model = Route::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->words(3, true),
            'origin_location_id' => Location::factory(),
            'destination_location_id' => Location::factory(),
            'estimated_distance_km' => null,
            'status' => MasterStatus::Active,
        ];
    }
}
