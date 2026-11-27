<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property string $name
 * @property string $lender_name
 * @property string|null $facility_reference
 * @property int|null $vehicle_id
 * @property int|null $vehicle_group_id
 * @property string $credit_limit
 * @property string $opening_utilized_balance
 * @property string $outstanding_utilized
 * @property bool $opening_posted
 * @property string $status
 */
class CashCreditFacility extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'uuid', 'name', 'lender_name', 'facility_reference',
        'vehicle_id', 'vehicle_group_id', 'credit_limit', 'opening_utilized_balance',
        'opening_balance_date', 'opening_posted', 'outstanding_utilized', 'status',
        'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'opening_utilized_balance' => 'decimal:2',
            'outstanding_utilized' => 'decimal:2',
            'opening_posted' => 'boolean',
            'opening_balance_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CashCreditFacility $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return HasMany<CashCreditTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(CashCreditTransaction::class);
    }
}
