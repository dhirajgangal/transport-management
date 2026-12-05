<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $driver_id
 * @property string $period_label
 * @property string $gross_amount
 * @property string $payable_amount
 * @property string $paid_amount
 * @property string|null $advance_allocated_amount
 * @property string $outstanding_amount
 * @property string $status
 * @property int|null $accrual_journal_entry_id
 */
class DriverSalaryRecord extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'driver_id', 'salary_history_id', 'period_label',
        'period_start', 'period_end', 'gross_amount', 'adjustment_amount', 'payable_amount',
        'paid_amount', 'advance_allocated_amount', 'outstanding_amount', 'status', 'accrual_journal_entry_id', 'notes',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'gross_amount' => 'decimal:2',
            'adjustment_amount' => 'decimal:2',
            'payable_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'advance_allocated_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverSalaryRecord $row): void {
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

    /** @return HasMany<DriverSalaryPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(DriverSalaryPayment::class);
    }
}
