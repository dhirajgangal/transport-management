<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class FastagSyncRun extends CompanyScopedModel
{
    protected $table = 'fastag_sync_runs';

    protected $fillable = [
        'uuid', 'company_id', 'fastag_connection_id', 'run_type', 'status',
        'fetched_count', 'staged_count', 'duplicate_count', 'retry_count',
        'journal_created_count', 'cursor', 'next_cursor', 'summary',
        'error_code', 'error_message', 'idempotency_key',
        'started_at', 'finished_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'fetched_count' => 'integer',
            'staged_count' => 'integer',
            'duplicate_count' => 'integer',
            'retry_count' => 'integer',
            'journal_created_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagSyncRun $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
