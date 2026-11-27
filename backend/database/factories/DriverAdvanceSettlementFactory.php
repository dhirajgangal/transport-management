<?php

namespace Database\Factories;

use App\Domain\Trips\Enums\DriverAdvanceSettlementStatus;
use App\Domain\Trips\Models\DriverAdvanceSettlement;
use App\Domain\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DriverAdvanceSettlement>
 */
class DriverAdvanceSettlementFactory extends Factory
{
    protected $model = DriverAdvanceSettlement::class;

    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'company_id' => fn (array $attrs) => Trip::query()->find($attrs['trip_id'])?->company_id,
            'total_advance_amount' => '0.00',
            'total_actual_expense_amount' => '0.00',
            'utilized_amount' => '0.00',
            'returned_amount' => '0.00',
            'reimbursement_payable_amount' => '0.00',
            'outstanding_amount' => '0.00',
            'status' => DriverAdvanceSettlementStatus::Open,
            'missing_settlement_evidence' => false,
        ];
    }
}
