<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Material;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    protected $model = Material::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->word(),
            'unit' => 'ton',
            'description' => null,
            'status' => MasterStatus::Active,
        ];
    }
}
