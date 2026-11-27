<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $vehicle_loan_id
 * @property int $sequence_number
 * @property string|null $scheduled_amount
 * @property string $paid_amount
 * @property string $status
 */
class LoanInstallment extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'vehicle_loan_id', 'sequence_number', 'due_date', 'scheduled_amount',
        'scheduled_principal', 'scheduled_interest', 'paid_amount', 'status',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'scheduled_amount' => 'decimal:2',
            'scheduled_principal' => 'decimal:2',
            'scheduled_interest' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<VehicleLoan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(VehicleLoan::class, 'vehicle_loan_id');
    }
}
