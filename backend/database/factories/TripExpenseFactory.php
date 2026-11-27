<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TripExpense>
 */
class TripExpenseFactory extends Factory
{
    protected $model = TripExpense::class;

    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'company_id' => fn (array $attrs) => Trip::query()->find($attrs['trip_id'])?->company_id,
            'expense_category_id' => ExpenseCategory::factory(),
            'amount' => '500.00',
            'expense_date' => now()->toDateString(),
        ];
    }
}
