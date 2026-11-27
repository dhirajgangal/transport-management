<?php

namespace App\Domain\Trips\Models;

use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\AllocationScope;
use App\Models\User;
use Database\Factories\TripExpenseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $trip_id
 * @property int $expense_category_id
 * @property string $amount
 */
class TripExpense extends CompanyScopedModel
{
    /** @use HasFactory<TripExpenseFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'client_uuid',
        'trip_id',
        'trip_load_id',
        'allocation_scope',
        'expense_category_id',
        'amount',
        'expense_name',
        'expense_description',
        'expense_date',
        'notes',
        'receipt_attachment_id',
        'last_correction_reason',
        'posting_status',
        'journal_entry_id',
        'settled_against_advance',
        'advance_settlement_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'allocation_scope' => AllocationScope::class,
            'settled_against_advance' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TripExpense $expense): void {
            if (empty($expense->uuid)) {
                $expense->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): TripExpenseFactory
    {
        return TripExpenseFactory::new();
    }

    /** @return Builder<static> */
    public static function visibleToDriver(User $user, ?int $driverId): Builder
    {
        return static::query()->where('created_by', $user->id)
            ->whereHas('trip', fn ($trip) => $trip->whereNotNull('driver_id')->where('driver_id', $driverId));
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function tripLoad(): BelongsTo
    {
        return $this->belongsTo(TripLoad::class, 'trip_load_id');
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
