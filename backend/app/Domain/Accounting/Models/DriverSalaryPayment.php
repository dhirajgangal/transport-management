<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $driver_salary_record_id
 * @property string $amount
 * @property int|null $journal_entry_id
 * @property string $status
 */
class DriverSalaryPayment extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'driver_salary_record_id', 'payment_date', 'amount',
        'payment_account_id', 'status', 'journal_entry_id', 'reversed_by_journal_entry_id',
        'reversal_reason', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverSalaryPayment $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<DriverSalaryRecord, $this> */
    public function salaryRecord(): BelongsTo
    {
        return $this->belongsTo(DriverSalaryRecord::class, 'driver_salary_record_id');
    }
}
