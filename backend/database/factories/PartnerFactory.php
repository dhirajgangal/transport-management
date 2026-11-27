<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\PartnerType;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->name(),
            'partner_type' => PartnerType::Individual,
            'mobile' => '9'.fake()->numerify('#########'),
            'joined_on' => now()->toDateString(),
            'status' => MasterStatus::Active,
        ];
    }
}
