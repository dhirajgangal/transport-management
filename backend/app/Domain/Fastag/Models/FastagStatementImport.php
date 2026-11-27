<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $status
 * @property string $content_sha256
 * @property bool $financial_posting_blocked
 */
class FastagStatementImport extends CompanyScopedModel
{
    protected $table = 'fastag_statement_imports';

    protected $fillable = [
        'uuid', 'company_id', 'fastag_account_id', 'fastag_connection_id', 'mapping_profile_id',
        'status', 'original_filename', 'safe_filename', 'disk', 'storage_path', 'mime_type',
        'byte_size', 'content_sha256', 'file_format', 'idempotency_key',
        'statement_from', 'statement_to', 'row_count', 'staged_count', 'issue_count',
        'duplicate_content', 'overlapping_range', 'financial_posting_blocked',
        'preview', 'issues', 'summary', 'requested_by', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'preview' => 'array',
            'issues' => 'array',
            'summary' => 'array',
            'duplicate_content' => 'boolean',
            'overlapping_range' => 'boolean',
            'financial_posting_blocked' => 'boolean',
            'statement_from' => 'date',
            'statement_to' => 'date',
            'byte_size' => 'integer',
            'row_count' => 'integer',
            'staged_count' => 'integer',
            'issue_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagStatementImport $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function mappingProfile(): BelongsTo
    {
        return $this->belongsTo(FastagStatementMappingProfile::class, 'mapping_profile_id');
    }

    public function stagedTransactions(): HasMany
    {
        return $this->hasMany(FastagStagedTransaction::class, 'statement_import_id');
    }
}
