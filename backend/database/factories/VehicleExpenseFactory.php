<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleExpense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleExpense>
 */
class VehicleExpenseFactory extends Factory
{
    protected $model = VehicleExpense::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'company_id' => fn (array $attrs) => Vehicle::query()->find($attrs['vehicle_id'])?->company_id,
            'expense_category_id' => ExpenseCategory::factory(),
            'amount' => '750.00',
            'expense_date' => now()->toDateString(),
        ];
    }
}
