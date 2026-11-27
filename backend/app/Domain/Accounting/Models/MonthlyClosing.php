<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\MonthlyClosingStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MonthlyClosing extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'uuid',
        'accounting_period_id',
        'period_code',
        'year',
        'month',
        'status',
        'scope_type',
        'scope_id',
        'readiness_payload',
        'preview_payload',
        'has_blocking_issues',
        'final_close_blocked',
        'final_close_block_code',
        'prepared_at',
        'prepared_by',
        'validated_at',
        'validated_by',
        'calculated_at',
        'calculated_by',
        'reviewed_at',
        'reviewed_by',
        'approved_at',
        'approved_by',
        'closed_at',
        'closed_by',
        'report_snapshot_id',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'status' => MonthlyClosingStatus::class,
            'readiness_payload' => 'array',
            'preview_payload' => 'array',
            'has_blocking_issues' => 'boolean',
            'final_close_blocked' => 'boolean',
            'prepared_at' => 'datetime',
            'validated_at' => 'datetime',
            'calculated_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MonthlyClosing $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    /** @return HasMany<MonthlyClosingCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(MonthlyClosingCheck::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(FinancialReportSnapshot::class, 'report_snapshot_id');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }
}
