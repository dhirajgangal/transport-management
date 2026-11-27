<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property int $import_sheet_id
 * @property int $row_number
 * @property string|null $fingerprint
 * @property string|null $row_type
 * @property string $status
 * @property array<string, mixed>|null $raw_values
 * @property array<string, mixed>|null $normalized_values
 * @property bool $is_blank
 */
class ImportRow extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'import_sheet_id', 'row_number', 'fingerprint',
        'row_type', 'status', 'raw_values', 'normalized_values', 'is_blank',
    ];

    protected function casts(): array
    {
        return [
            'raw_values' => 'array',
            'normalized_values' => 'array',
            'is_blank' => 'boolean',
            'row_number' => 'integer',
        ];
    }

    /** @return BelongsTo<ImportSheet, $this> */
    public function sheet(): BelongsTo
    {
        return $this->belongsTo(ImportSheet::class, 'import_sheet_id');
    }

    /** @return HasMany<ImportCell, $this> */
    public function cells(): HasMany
    {
        return $this->hasMany(ImportCell::class);
    }
}
