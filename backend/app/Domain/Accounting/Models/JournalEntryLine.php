<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read JournalEntry|null $journalEntry
 */
class JournalEntryLine extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'journal_entry_id',
        'line_no',
        'account_id',
        'debit',
        'credit',
        'currency',
        'description',
        'vehicle_id',
        'vehicle_group_id',
        'party_id',
        'fuel_pump_id',
        'driver_id',
        'partner_id',
        'trip_id',
        'trip_load_id',
        'payment_account_id',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
