<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property int|null $import_sheet_id
 * @property int|null $import_row_id
 * @property string $severity
 * @property string $code
 * @property string $message
 * @property string|null $cell_ref
 * @property array<string, mixed>|null $meta
 */
class ImportIssue extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'import_sheet_id', 'import_row_id',
        'severity', 'code', 'message', 'cell_ref', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
