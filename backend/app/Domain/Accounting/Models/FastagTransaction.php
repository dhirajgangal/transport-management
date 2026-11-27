<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\FastagTransactionType;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $fastag_account_id
 * @property FastagTransactionType $transaction_type
 * @property string $amount
 * @property string $status
 * @property string|null $source
 * @property string|null $granularity
 * @property string|null $funding_source
 * @property int|null $journal_entry_id
 * @property int|null $vehicle_id
 * @property int|null $trip_id
 * @property Carbon|null $transaction_date
 * @property Carbon|null $accounting_date
 * @property Carbon|null $transaction_at
 * @property string|null $external_transaction_id
 */
class FastagTransaction extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'external_transaction_id', 'payment_reference',
        'fastag_account_id', 'fastag_connection_id', 'transaction_type', 'source', 'granularity',
        'transaction_date', 'accounting_date', 'transaction_at', 'amount',
        'payment_account_id', 'funding_source', 'trip_id', 'trip_expense_id', 'vehicle_id',
        'plaza_id', 'plaza_name', 'evidence_path', 'status', 'journal_entry_id',
        'reversed_by_journal_entry_id', 'reversal_reason', 'notes', 'meta',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => FastagTransactionType::class,
            'transaction_date' => 'date',
            'accounting_date' => 'date',
            'transaction_at' => 'datetime',
            'amount' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagTransaction $txn): void {
            if (empty($txn->uuid)) {
                $txn->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<FastagAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(FastagAccount::class, 'fastag_account_id');
    }
}
