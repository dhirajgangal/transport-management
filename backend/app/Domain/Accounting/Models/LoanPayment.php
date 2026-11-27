<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\LoanPaymentBreakdownStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_loan_id
 * @property string $amount
 * @property string|null $principal_amount
 * @property string|null $interest_amount
 * @property LoanPaymentBreakdownStatus $breakdown_status
 * @property string $status
 * @property int|null $journal_entry_id
 * @property Carbon $payment_date
 */
class LoanPayment extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'vehicle_loan_id', 'loan_installment_id', 'payment_date',
        'amount', 'principal_amount', 'interest_amount', 'fee_amount', 'breakdown_status', 'funding_source',
        'partner_id', 'partner_funding_classification', 'payment_account_id', 'payment_reference',
        'status', 'journal_entry_id', 'reversed_by_journal_entry_id', 'reversal_reason', 'notes',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'principal_amount' => 'decimal:2',
            'interest_amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'breakdown_status' => LoanPaymentBreakdownStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (LoanPayment $payment): void {
            if (empty($payment->uuid)) {
                $payment->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<VehicleLoan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(VehicleLoan::class, 'vehicle_loan_id');
    }
}
