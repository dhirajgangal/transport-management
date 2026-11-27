<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\VehicleOwnershipType;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Support\RegistrationNumberNormalizer;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        $reg = 'GJ'.fake()->numerify('##').strtoupper(fake()->lexify('??')).fake()->numerify('####');

        return [
            'company_id' => Company::factory(),
            'registration_number' => $reg,
            'registration_number_normalized' => RegistrationNumberNormalizer::normalize($reg),
            'brand' => 'Tata',
            'model' => '407',
            'manufacturing_year' => 2020,
            'ownership_type' => VehicleOwnershipType::Owned,
            'loading_capacity' => '7.000',
            'capacity_unit' => 'ton',
            'fuel_type' => 'diesel',
            'opening_odometer' => '0.0',
            'current_odometer' => '0.0',
            'status' => MasterStatus::Active,
        ];
    }
}
