<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\VehicleType;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleType>
 */
class VehicleTypeFactory extends Factory
{
    protected $model = VehicleType::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->words(2, true),
            'code' => strtoupper(fake()->unique()->lexify('VT???')),
            'description' => null,
            'status' => MasterStatus::Active,
        ];
    }
}
