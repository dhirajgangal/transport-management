<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportCell extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'import_row_id', 'column_letter', 'column_index',
        'header_key', 'raw_value', 'formula', 'cached_value', 'formula_cached_mismatch',
        'is_blank', 'is_zero',
    ];

    protected function casts(): array
    {
        return [
            'formula_cached_mismatch' => 'boolean',
            'is_blank' => 'boolean',
            'is_zero' => 'boolean',
            'column_index' => 'integer',
        ];
    }

    public function row(): BelongsTo
    {
        return $this->belongsTo(ImportRow::class, 'import_row_id');
    }
}
