<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_id
 * @property string $lender_name
 * @property string $original_principal
 * @property string $opening_outstanding_principal
 * @property string $outstanding_principal
 * @property string $status
 * @property bool $terms_complete
 * @property Carbon $start_date
 * @property-read Collection<int, LoanPayment> $payments
 */
class VehicleLoan extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'vehicle_id', 'lender_name', 'loan_reference', 'start_date', 'maturity_date',
        'original_principal', 'opening_outstanding_principal', 'outstanding_principal', 'interest_rate_percent',
        'emi_amount', 'installment_frequency', 'total_installments', 'status', 'terms_complete', 'notes',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'maturity_date' => 'date',
            'original_principal' => 'decimal:2',
            'opening_outstanding_principal' => 'decimal:2',
            'outstanding_principal' => 'decimal:2',
            'interest_rate_percent' => 'decimal:6',
            'emi_amount' => 'decimal:2',
            'terms_complete' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleLoan $loan): void {
            if (empty($loan->uuid)) {
                $loan->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return HasMany<LoanInstallment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class);
    }

    /** @return HasMany<LoanPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }
}
