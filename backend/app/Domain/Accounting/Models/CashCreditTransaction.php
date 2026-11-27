<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\CashCreditTransactionType;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $cash_credit_facility_id
 * @property CashCreditTransactionType $transaction_type
 * @property string $amount
 * @property int|null $journal_entry_id
 */
class CashCreditTransaction extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'cash_credit_facility_id', 'transaction_type',
        'transaction_date', 'amount', 'payment_account_id', 'status', 'journal_entry_id',
        'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => CashCreditTransactionType::class,
            'transaction_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CashCreditTransaction $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<CashCreditFacility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(CashCreditFacility::class, 'cash_credit_facility_id');
    }
}
