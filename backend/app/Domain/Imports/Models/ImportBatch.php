<?php

namespace App\Domain\Imports\Models;

use App\Domain\Imports\Enums\ImportBatchStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property ImportBatchStatus $status
 * @property string|null $source_label
 * @property string|null $content_sha256
 * @property int $sheet_count
 * @property int $row_count
 * @property int $issue_count
 * @property bool $financial_posting_blocked
 * @property string|null $financial_posting_block_code
 * @property array<string, mixed>|null $summary
 */
class ImportBatch extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'uuid', 'status', 'source_label', 'idempotency_key', 'content_sha256',
        'sheet_count', 'row_count', 'issue_count', 'financial_posting_blocked',
        'financial_posting_block_code', 'summary', 'parsed_at', 'validated_at', 'previewed_at',
        'approved_at', 'approved_by', 'operational_committed_at', 'operational_committed_by',
        'operational_commit_summary', 'applied_at', 'requested_by', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ImportBatchStatus::class,
            'summary' => 'array',
            'operational_commit_summary' => 'array',
            'financial_posting_blocked' => 'boolean',
            'parsed_at' => 'datetime',
            'validated_at' => 'datetime',
            'previewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'operational_committed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ImportBatch $batch): void {
            if (empty($batch->uuid)) {
                $batch->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return HasMany<ImportWorkbook, $this> */
    public function workbooks(): HasMany
    {
        return $this->hasMany(ImportWorkbook::class);
    }

    /** @return HasMany<ImportSheet, $this> */
    public function sheets(): HasMany
    {
        return $this->hasMany(ImportSheet::class);
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }

    /** @return HasMany<ImportIssue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(ImportIssue::class);
    }

    /** @return HasMany<ImportMapping, $this> */
    public function mappings(): HasMany
    {
        return $this->hasMany(ImportMapping::class);
    }

    /** @return HasOne<ImportPostingPlan, $this> */
    public function postingPlan(): HasOne
    {
        return $this->hasOne(ImportPostingPlan::class)->latestOfMany();
    }
}
