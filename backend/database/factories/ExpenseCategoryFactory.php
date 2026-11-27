<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\ExpenseClassification;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExpenseCategory>
 */
class ExpenseCategoryFactory extends Factory
{
    protected $model = ExpenseCategory::class;

    public function definition(): array
    {
        $code = strtolower(fake()->unique()->lexify('custom_????'));

        return [
            'company_id' => Company::factory(),
            'name' => fake()->words(2, true),
            'code' => $code,
            'classification' => ExpenseClassification::Trip,
            'is_system' => false,
            'translation_key' => null,
            'status' => MasterStatus::Active,
        ];
    }
}
