<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\VehicleExpenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_id
 * @property int $expense_category_id
 * @property string $amount
 */
class VehicleExpense extends CompanyScopedModel
{
    /** @use HasFactory<VehicleExpenseFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'client_uuid',
        'vehicle_id',
        'expense_category_id',
        'amount',
        'expense_date',
        'notes',
        'receipt_attachment_id',
        'last_correction_reason',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleExpense $expense): void {
            if (empty($expense->uuid)) {
                $expense->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): VehicleExpenseFactory
    {
        return VehicleExpenseFactory::new();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'receipt_attachment_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
