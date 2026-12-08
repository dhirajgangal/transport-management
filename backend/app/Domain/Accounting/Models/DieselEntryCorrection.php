<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;

/**
 * @property int $id
 * @property int $company_id
 * @property int $diesel_entry_id
 * @property int $payable_id
 * @property int $reversed_journal_entry_id
 * @property int|null $reversal_journal_entry_id
 * @property int|null $journal_entry_id
 * @property array<string, string|int|null> $before
 * @property array<string, string|int|null> $after
 * @property string $reason
 */
class DieselEntryCorrection extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'diesel_entry_id', 'payable_id', 'reversed_journal_entry_id',
        'reversal_journal_entry_id', 'journal_entry_id', 'before', 'after', 'reason', 'created_by',
    ];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
