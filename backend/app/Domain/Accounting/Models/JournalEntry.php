<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\JournalEntryStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property JournalEntryStatus $status
 * @property Carbon|string $accounting_date
 * @property-read Collection<int, JournalEntryLine> $lines
 */
class JournalEntry extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'uuid',
        'journal_number',
        'accounting_date',
        'posted_at',
        'accounting_period_id',
        'source_type',
        'source_id',
        'purpose',
        'description',
        'status',
        'reverses_journal_entry_id',
        'reversed_by_journal_entry_id',
        'reversal_reason',
        'currency',
        'total_debit',
        'total_credit',
        'created_by',
        'posted_by',
    ];

    protected function casts(): array
    {
        return [
            'accounting_date' => 'date',
            'posted_at' => 'datetime',
            'status' => JournalEntryStatus::class,
            'total_debit' => 'decimal:2',
            'total_credit' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (JournalEntry $entry): void {
            if (empty($entry->uuid)) {
                $entry->uuid = (string) Str::uuid();
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class)->orderBy('line_no');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_journal_entry_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_journal_entry_id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
