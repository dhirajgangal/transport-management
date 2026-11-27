<?php

namespace App\Domain\Fastag\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $company_id
 * @property string $code
 * @property string $name
 * @property int $version
 * @property array<string, mixed> $column_map
 */
class FastagStatementMappingProfile extends Model
{
    protected $table = 'fastag_statement_mapping_profiles';

    protected $fillable = [
        'uuid', 'company_id', 'code', 'name', 'version', 'provider_hint',
        'column_map', 'locale_labels', 'timezone', 'amount_mode',
        'is_system', 'is_active', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'column_map' => 'array',
            'locale_labels' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagStatementMappingProfile $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
