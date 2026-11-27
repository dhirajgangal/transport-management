<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\EntityIdentityMap;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EntityIdentityMap>
 */
class EntityIdentityMapFactory extends Factory
{
    protected $model = EntityIdentityMap::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'entity_type' => 'vehicle',
            'external_key' => fake()->unique()->bothify('GJ-##-??-####'),
            'external_display' => null,
            'source' => 'manual',
            'status' => 'unresolved',
            'do_not_merge' => false,
        ];
    }
}
