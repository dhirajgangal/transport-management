<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property string $external_key
 * @property string|null $external_display
 * @property string $entity_type
 * @property int|null $entity_id
 * @property string $status
 * @property bool $do_not_merge
 * @property array<string, mixed>|null $meta
 */
class ImportMapping extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'external_key', 'external_display', 'entity_type',
        'entity_id', 'status', 'do_not_merge', 'meta', 'mapped_by',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'do_not_merge' => 'boolean',
        ];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
