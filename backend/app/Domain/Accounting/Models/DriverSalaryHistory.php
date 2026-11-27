<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $driver_id
 * @property DriverCompensationType $compensation_type
 * @property string|null $monthly_salary_amount
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 */
class DriverSalaryHistory extends CompanyScopedModel
{
    use SoftDeletes;

    protected $table = 'driver_salary_history';

    protected $fillable = [
        'company_id', 'uuid', 'driver_id', 'compensation_type', 'monthly_salary_amount',
        'daily_allowance_amount', 'daily_wage_amount', 'effective_from', 'effective_to',
        'status', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'compensation_type' => DriverCompensationType::class,
            'monthly_salary_amount' => 'decimal:2',
            'daily_allowance_amount' => 'decimal:2',
            'daily_wage_amount' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverSalaryHistory $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
