<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Enums\SalaryType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Driver>
 */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->name(),
            'mobile' => '9'.fake()->unique()->numerify('#########'),
            'address' => fake()->address(),
            'licence_number' => strtoupper(fake()->bothify('GJ##????????####')),
            'licence_type' => 'LMV',
            'salary_type' => SalaryType::Monthly,
            'salary_amount' => '15000.00',
            'employment_status' => DriverEmploymentStatus::Active,
        ];
    }
}
