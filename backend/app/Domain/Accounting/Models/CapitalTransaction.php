<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\CapitalTransactionType;
use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $amount
 * @property CapitalTransactionType $transaction_type
 * @property DocumentStatus $status
 * @property Carbon|string $transaction_date
 */
class CapitalTransaction extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'partner_capital_account_id', 'partner_id', 'vehicle_id',
        'transaction_type', 'transaction_date', 'amount', 'payment_account_id', 'status',
        'journal_entry_id', 'reversed_by_journal_entry_id', 'reversal_reason', 'notes',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => CapitalTransactionType::class,
            'transaction_date' => 'date',
            'amount' => 'decimal:2',
            'status' => DocumentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CapitalTransaction $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function capitalAccount(): BelongsTo
    {
        return $this->belongsTo(PartnerCapitalAccount::class, 'partner_capital_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }
}
