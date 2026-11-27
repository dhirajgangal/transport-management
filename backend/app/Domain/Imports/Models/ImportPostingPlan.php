<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property string $uuid
 * @property string $status
 * @property array<string, mixed>|null $plan_payload
 * @property bool $creates_journals
 * @property bool $journal_posting_blocked
 * @property string|null $journal_posting_block_code
 */
class ImportPostingPlan extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'uuid', 'status', 'plan_payload',
        'creates_journals', 'journal_posting_blocked', 'journal_posting_block_code',
        'approved_at', 'approved_by', 'applied_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'plan_payload' => 'array',
            'creates_journals' => 'boolean',
            'journal_posting_blocked' => 'boolean',
            'approved_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ImportPostingPlan $plan): void {
            if (empty($plan->uuid)) {
                $plan->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
