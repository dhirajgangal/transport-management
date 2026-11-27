<?php

namespace Database\Factories;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'code' => strtoupper(Str::slug(Str::limit($name, 20, ''), '_')).'_'.fake()->unique()->numerify('###'),
            'status' => CompanyStatus::Active,
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'contact_name' => fake()->name(),
            'contact_mobile' => '9'.fake()->unique()->numerify('#########'),
            'contact_email' => fake()->unique()->safeEmail(),
            'city' => fake()->city(),
        ];
    }
}
