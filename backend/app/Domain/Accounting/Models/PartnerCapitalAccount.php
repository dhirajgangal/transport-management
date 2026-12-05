<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $opening_balance
 * @property string $scope_key
 * @property Carbon|string|null $opening_balance_date
 */
class PartnerCapitalAccount extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'partner_id', 'vehicle_id', 'scope_key', 'name', 'status',
        'opening_balance', 'opening_balance_date', 'opening_posted', 'notes',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'opening_balance_date' => 'date',
            'opening_posted' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PartnerCapitalAccount $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
            if (empty($model->scope_key)) {
                $model->scope_key = $model->vehicle_id ? 'v'.$model->vehicle_id : 'general';
            }
        });
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CapitalTransaction::class);
    }
}
