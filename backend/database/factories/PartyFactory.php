<?php

namespace Database\Factories;

use App\Domain\Parties\Enums\OpeningBalanceType;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    protected $model = Party::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->company(),
            'contact_person' => fake()->name(),
            'mobile' => '9'.fake()->numerify('#########'),
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'opening_balance' => '0.00',
            'opening_balance_type' => OpeningBalanceType::Receivable,
            'status' => MasterStatus::Active,
        ];
    }
}
