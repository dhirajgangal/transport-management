<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property int $import_workbook_id
 * @property int $sheet_index
 * @property string $sheet_name
 * @property string|null $detected_profile
 * @property int $header_row
 * @property list<string>|null $headers
 * @property int $row_count
 * @property string $status
 */
class ImportSheet extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'import_workbook_id', 'sheet_index', 'sheet_name',
        'detected_profile', 'header_row', 'headers', 'row_count', 'status',
    ];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'header_row' => 'integer',
            'row_count' => 'integer',
            'sheet_index' => 'integer',
        ];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }
}
