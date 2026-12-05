<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $driver_salary_advance_id
 * @property int $driver_salary_record_id
 * @property Carbon $allocation_date
 * @property string $amount
 * @property int|null $journal_entry_id
 */
class DriverSalaryAdvanceAllocation extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'driver_salary_advance_id', 'driver_salary_record_id', 'allocation_date',
        'amount', 'journal_entry_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['allocation_date' => 'date', 'amount' => 'decimal:2'];
    }
}
