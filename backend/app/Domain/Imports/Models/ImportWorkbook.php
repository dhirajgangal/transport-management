<?php

namespace App\Domain\Imports\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property string $uuid
 * @property string $original_filename
 * @property string $safe_filename
 * @property string $disk
 * @property string $storage_path
 * @property string|null $mime_type
 * @property int $byte_size
 * @property string $content_sha256
 * @property list<string>|null $sheet_names
 */
class ImportWorkbook extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'import_batch_id', 'uuid', 'original_filename', 'safe_filename',
        'disk', 'storage_path', 'mime_type', 'byte_size', 'content_sha256', 'sheet_names',
    ];

    protected function casts(): array
    {
        return [
            'sheet_names' => 'array',
            'byte_size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ImportWorkbook $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /** @return HasMany<ImportSheet, $this> */
    public function sheets(): HasMany
    {
        return $this->hasMany(ImportSheet::class);
    }
}
