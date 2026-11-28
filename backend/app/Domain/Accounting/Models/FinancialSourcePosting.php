<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialSourcePosting extends CompanyScopedModel
{
    /** The source was closed before posting. It has no journal and holds its unique key for good. */
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'company_id',
        'source_type',
        'source_id',
        'purpose',
        'operation_key',
        'journal_entry_id',
        'status',
        'payload_hash',
    ];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
