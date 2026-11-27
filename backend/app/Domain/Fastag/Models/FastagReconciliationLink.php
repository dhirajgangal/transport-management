<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Reconciliation evidence link — never silently posts journals.
 */
class FastagReconciliationLink extends CompanyScopedModel
{
    protected $table = 'fastag_reconciliation_links';

    protected $fillable = [
        'uuid', 'company_id', 'manual_fastag_transaction_id', 'staged_transaction_id',
        'online_toll_payment_id', 'provider_external_transaction_id', 'fastag_connection_id',
        'fastag_account_id', 'link_type', 'match_status', 'match_method',
        'manual_amount', 'staged_total', 'difference_amount',
        'expense_already_recognized', 'journal_created_on_approve',
        'evidence', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'approval_status',
    ];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'expense_already_recognized' => 'boolean',
            'journal_created_on_approve' => 'boolean',
            'manual_amount' => 'decimal:2',
            'staged_total' => 'decimal:2',
            'difference_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagReconciliationLink $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FastagReconciliationAllocation::class, 'reconciliation_link_id');
    }
}
