<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $amount
 * @property string $allocated_amount
 * @property string $unallocated_amount
 * @property Carbon|string $payment_date
 * @property DocumentStatus $status
 * @property-read JournalEntry|null $journalEntry
 */
class PumpPayment extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'fuel_pump_id', 'payment_account_id',
        'payment_date', 'amount', 'allocated_amount', 'unallocated_amount',
        'payment_kind', 'payment_method', 'transaction_reference', 'status',
        'journal_entry_id', 'reversed_by_journal_entry_id', 'reversal_reason',
        'receipt_attachment_id', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'unallocated_amount' => 'decimal:2',
            'status' => DocumentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PumpPayment $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
