<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * Money given to a driver against salary. Trip advances (TripAdvance) are a separate thing.
 *
 * @property int $id
 * @property int $company_id
 * @property int $driver_id
 * @property Carbon $advance_date
 * @property string $amount
 * @property string $allocated_amount
 * @property int $payment_account_id
 * @property int|null $journal_entry_id
 * @property string|null $notes
 * @property string|null $client_uuid
 */
class DriverSalaryAdvance extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'client_uuid', 'driver_id', 'advance_date', 'amount', 'allocated_amount',
        'payment_account_id', 'journal_entry_id', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['advance_date' => 'date', 'amount' => 'decimal:2', 'allocated_amount' => 'decimal:2'];
    }
}
