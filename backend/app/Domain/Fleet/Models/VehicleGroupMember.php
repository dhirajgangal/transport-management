<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\VehicleGroupMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleGroupMember extends CompanyScopedModel
{
    /** @use HasFactory<VehicleGroupMemberFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id',
        'vehicle_group_id',
        'vehicle_id',
        'effective_from',
        'effective_to',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'status' => PartnershipStatus::class,
        ];
    }

    protected static function newFactory(): VehicleGroupMemberFactory
    {
        return VehicleGroupMemberFactory::new();
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(VehicleGroup::class, 'vehicle_group_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
