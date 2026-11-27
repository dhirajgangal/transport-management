<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleGroup>
 */
class VehicleGroupFactory extends Factory
{
    protected $model = VehicleGroup::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Group '.fake()->unique()->bothify('??##'),
            'code' => fake()->unique()->bothify('VG-###'),
            'status' => MasterStatus::Active,
        ];
    }
}
