<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\VehicleGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class VehicleGroup extends CompanyScopedModel
{
    /** @use HasFactory<VehicleGroupFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'name',
        'code',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => MasterStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleGroup $group): void {
            if (empty($group->uuid)) {
                $group->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): VehicleGroupFactory
    {
        return VehicleGroupFactory::new();
    }

    public function members(): HasMany
    {
        return $this->hasMany(VehicleGroupMember::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
