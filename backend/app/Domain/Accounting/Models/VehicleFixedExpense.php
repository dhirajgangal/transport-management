<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $vehicle_id
 * @property string $expense_code
 * @property string $amount
 * @property string $classification
 * @property int|null $journal_entry_id
 * @property string|null $payment_date
 * @property string $entry_source
 */
class VehicleFixedExpense extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'vehicle_id', 'expense_category_id', 'expense_code',
        'expense_date', 'payment_date', 'amount', 'classification', 'payment_account_id', 'status',
        'entry_source', 'submitted_by', 'approved_by', 'approved_at', 'journal_entry_id',
        'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'payment_date' => 'date',
            'approved_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleFixedExpense $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
