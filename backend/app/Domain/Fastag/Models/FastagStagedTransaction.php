<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Accounting\Models\FastagTransaction;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $amount
 * @property string $reconciliation_status
 * @property string $transaction_type
 * @property bool $journal_created
 * @property Carbon|null $transaction_at
 */
class FastagStagedTransaction extends CompanyScopedModel
{
    protected $table = 'fastag_staged_transactions';

    protected $fillable = [
        'uuid', 'company_id', 'statement_import_id', 'fastag_sync_run_id', 'fastag_connection_id',
        'fastag_account_id', 'channel', 'provider_code', 'provider_account_ref',
        'external_transaction_id', 'external_tag_id', 'vehicle_registration_raw',
        'vehicle_registration_normalized', 'matched_vehicle_id', 'suggested_trip_id',
        'vehicle_match_status', 'plaza_id', 'plaza_name', 'transaction_type',
        'amount', 'currency', 'debit_credit', 'transaction_at', 'provider_posted_at',
        'accounting_date', 'original_reference', 'provider_status', 'source_evidence_ref',
        'source_row', 'worksheet_name', 'row_fingerprint', 'raw_values', 'normalized',
        'validation_status', 'reconciliation_status', 'journal_created',
        'posted_fastag_transaction_id', 'issues',
    ];

    protected function casts(): array
    {
        return [
            'raw_values' => 'array',
            'normalized' => 'array',
            'issues' => 'array',
            'journal_created' => 'boolean',
            'transaction_at' => 'datetime',
            'provider_posted_at' => 'datetime',
            'accounting_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagStagedTransaction $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function allocation(): HasOne
    {
        return $this->hasOne(FastagReconciliationAllocation::class, 'staged_transaction_id');
    }

    public function postedTransaction(): BelongsTo
    {
        return $this->belongsTo(FastagTransaction::class, 'posted_fastag_transaction_id');
    }
}
