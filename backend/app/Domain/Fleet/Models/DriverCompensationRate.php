<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\DriverCompensationRateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverCompensationRate extends CompanyScopedModel
{
    /** @use HasFactory<DriverCompensationRateFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id',
        'driver_id',
        'compensation_type',
        'daily_allowance_amount',
        'daily_wage_amount',
        'max_selectable_days',
        'effective_from',
        'effective_to',
        'status',
        'is_company_default',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'compensation_type' => DriverCompensationType::class,
            'daily_allowance_amount' => 'decimal:2',
            'daily_wage_amount' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'status' => PartnershipStatus::class,
            'is_company_default' => 'boolean',
        ];
    }

    protected static function newFactory(): DriverCompensationRateFactory
    {
        return DriverCompensationRateFactory::new();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
