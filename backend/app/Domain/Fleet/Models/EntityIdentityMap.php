<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\EntityIdentityMapFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EntityIdentityMap extends CompanyScopedModel
{
    /** @use HasFactory<EntityIdentityMapFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id',
        'uuid',
        'entity_type',
        'canonical_entity_id',
        'external_key',
        'external_display',
        'source',
        'status',
        'do_not_merge',
        'meta',
        'notes',
        'resolved_by',
        'resolved_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'do_not_merge' => 'boolean',
            'meta' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EntityIdentityMap $map): void {
            if (empty($map->uuid)) {
                $map->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): EntityIdentityMapFactory
    {
        return EntityIdentityMapFactory::new();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
