<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\ReportExportStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Shared\Support\DateValue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ReportExport extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'uuid',
        'report_type',
        'format',
        'status',
        'locale',
        'from_date',
        'to_date',
        'period_code',
        'scope_type',
        'scope_id',
        'filters',
        'disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'byte_size',
        'checksum_sha256',
        'idempotency_key',
        'financial_report_snapshot_id',
        'expires_at',
        'downloaded_at',
        'download_count',
        'error_message',
        'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'status' => ReportExportStatus::class,
            'filters' => 'array',
            'expires_at' => 'datetime',
            'downloaded_at' => 'datetime',
            'download_count' => 'integer',
            'byte_size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReportExport $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(FinancialReportSnapshot::class, 'financial_report_snapshot_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isDownloadable(): bool
    {
        if ($this->status !== ReportExportStatus::Ready || $this->storage_path === null) {
            return false;
        }

        if ($this->expires_at !== null) {
            $expires = $this->expires_at instanceof \DateTimeInterface
                ? CarbonImmutable::instance($this->expires_at)
                : CarbonImmutable::parse((string) $this->expires_at);
            if ($expires->isPast()) {
                return false;
            }
        }

        return true;
    }

    public function fromDateString(): ?string
    {
        return DateValue::toDateString($this->from_date);
    }

    public function toDateString(): ?string
    {
        return DateValue::toDateString($this->to_date);
    }
}
