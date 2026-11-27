<?php

namespace Database\Factories;

use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FuelPump>
 */
class FuelPumpFactory extends Factory
{
    protected $model = FuelPump::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->company().' Pump',
            'contact_person' => fake()->name(),
            'mobile' => '9'.fake()->numerify('#########'),
            'city' => 'Ahmedabad',
            'current_diesel_rate' => '82.00',
            'opening_payable_balance' => '0.00',
            'status' => MasterStatus::Active,
        ];
    }
}
