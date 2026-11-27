<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\ReportSnapshotStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class FinancialReportSnapshot extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'uuid',
        'monthly_closing_id',
        'accounting_period_id',
        'report_type',
        'period_code',
        'from_date',
        'to_date',
        'status',
        'is_immutable',
        'input_hash',
        'payload',
        'supersedes_snapshot_id',
        'created_by',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'status' => ReportSnapshotStatus::class,
            'is_immutable' => 'boolean',
            'payload' => 'array',
            'finalized_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FinancialReportSnapshot $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });

        static::updating(function (FinancialReportSnapshot $row): void {
            if ($row->getOriginal('is_immutable') && $row->is_immutable) {
                throw new \RuntimeException('Immutable financial report snapshots cannot be modified.');
            }
        });
    }

    public function closing(): BelongsTo
    {
        return $this->belongsTo(MonthlyClosing::class, 'monthly_closing_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }
}
