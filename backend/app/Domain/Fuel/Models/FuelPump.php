<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Fleet\Models\Location;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\FuelPumpFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property string $name
 * @property string|null $current_diesel_rate
 * @property string|null $credit_limit
 * @property string $opening_payable_balance
 * @property Carbon|null $opening_balance_date
 * @property MasterStatus $status
 */
class FuelPump extends CompanyScopedModel
{
    /** @use HasFactory<FuelPumpFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'name',
        'contact_person',
        'mobile',
        'address',
        'city',
        'state',
        'pin_code',
        'location_id',
        'current_diesel_rate',
        'credit_limit',
        'opening_payable_balance',
        'opening_balance_date',
        'payment_terms_days',
        'notes',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'current_diesel_rate' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'opening_payable_balance' => 'decimal:2',
            'opening_balance_date' => 'date',
            'payment_terms_days' => 'integer',
            'status' => MasterStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FuelPump $pump): void {
            if (empty($pump->uuid)) {
                $pump->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): FuelPumpFactory
    {
        return FuelPumpFactory::new();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(FuelPumpRate::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
