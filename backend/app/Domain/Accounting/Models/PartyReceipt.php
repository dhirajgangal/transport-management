<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\ReceiptKind;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $amount
 * @property string $allocated_amount
 * @property string $unallocated_amount
 * @property Carbon|string $receipt_date
 * @property DocumentStatus $status
 * @property ReceiptKind $receipt_kind
 * @property-read JournalEntry|null $journalEntry
 */
class PartyReceipt extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'party_id', 'payment_account_id',
        'receipt_date', 'amount', 'allocated_amount', 'unallocated_amount',
        'receipt_kind', 'payment_method', 'transaction_reference', 'status',
        'journal_entry_id', 'reversed_by_journal_entry_id', 'reversal_reason',
        'receipt_attachment_id', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'unallocated_amount' => 'decimal:2',
            'receipt_kind' => ReceiptKind::class,
            'status' => DocumentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PartyReceipt $model): void {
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

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'source_id')
            ->where('source_type', 'party_receipt');
    }
}
