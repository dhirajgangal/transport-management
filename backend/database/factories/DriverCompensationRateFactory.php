<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Models\DriverCompensationRate;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DriverCompensationRate>
 */
class DriverCompensationRateFactory extends Factory
{
    protected $model = DriverCompensationRate::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'driver_id' => null,
            'compensation_type' => DriverCompensationType::SalariedDriver,
            'daily_allowance_amount' => '900.00',
            'daily_wage_amount' => null,
            'max_selectable_days' => null,
            'effective_from' => '2020-01-01',
            'status' => PartnershipStatus::Active,
            'is_company_default' => true,
        ];
    }
}
