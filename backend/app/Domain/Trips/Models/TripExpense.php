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
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_reason',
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

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** Only approved expenses are actual expenses: totals, profit and settlement use this. */
    public function scopeApproved(Builder $query): void
    {
        $query->where('approval_status', self::APPROVED);
    }

    /** A posted or settled expense is accounting history and is never changed in place. */
    public function isLocked(): bool
    {
        return $this->journal_entry_id !== null || $this->settled_against_advance
            || in_array((string) $this->posting_status, ['posted', 'posted_via_fastag'], true);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'allocation_scope' => AllocationScope::class,
            'settled_against_advance' => 'boolean',
            'approved_at' => 'datetime',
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

    /** @return BelongsTo<Trip, $this> */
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
