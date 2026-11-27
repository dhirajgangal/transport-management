<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property AccountingPeriodStatus $status
 * @property Carbon|string $starts_on
 * @property Carbon|string $ends_on
 */
class AccountingPeriod extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'uuid',
        'code',
        'year',
        'month',
        'starts_on',
        'ends_on',
        'status',
        'locked_at',
        'locked_by',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => AccountingPeriodStatus::class,
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AccountingPeriod $period): void {
            if (empty($period->uuid)) {
                $period->uuid = (string) Str::uuid();
            }
        });
    }

    public function isWritable(): bool
    {
        return $this->status === AccountingPeriodStatus::Open;
    }

    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'accounting_period_id');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
