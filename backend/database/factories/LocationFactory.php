<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Location;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->city(),
            'city' => fake()->city(),
            'state' => 'Gujarat',
            'pin_code' => fake()->numerify('######'),
            'status' => MasterStatus::Active,
        ];
    }
}
