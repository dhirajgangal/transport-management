<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $staged_transaction_id
 * @property string $allocated_amount
 * @property string $status
 */
class FastagReconciliationAllocation extends CompanyScopedModel
{
    protected $table = 'fastag_reconciliation_allocations';

    protected $fillable = [
        'uuid', 'company_id', 'reconciliation_link_id', 'staged_transaction_id',
        'manual_fastag_transaction_id', 'online_toll_payment_id',
        'allocated_amount', 'currency', 'status', 'evidence', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'allocated_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagReconciliationAllocation $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function staged(): BelongsTo
    {
        return $this->belongsTo(FastagStagedTransaction::class, 'staged_transaction_id');
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(FastagReconciliationLink::class, 'reconciliation_link_id');
    }
}
