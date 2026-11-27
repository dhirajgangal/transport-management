<?php

namespace App\Domain\Parties\Models;

use App\Domain\Parties\Enums\OpeningBalanceType;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\PartyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property string $name
 * @property string|null $credit_limit
 * @property string $opening_balance
 * @property OpeningBalanceType $opening_balance_type
 * @property Carbon|null $opening_balance_date
 * @property MasterStatus $status
 */
class Party extends CompanyScopedModel
{
    /** @use HasFactory<PartyFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'name',
        'contact_person',
        'mobile',
        'email',
        'billing_address',
        'city',
        'state',
        'pin_code',
        'gstin',
        'credit_limit',
        'payment_terms_days',
        'opening_balance',
        'opening_balance_type',
        'opening_balance_date',
        'notes',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'opening_balance' => 'decimal:2',
            'opening_balance_type' => OpeningBalanceType::class,
            'opening_balance_date' => 'date',
            'payment_terms_days' => 'integer',
            'status' => MasterStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Party $party): void {
            if (empty($party->uuid)) {
                $party->uuid = (string) Str::uuid();
            }

            if (filled($party->gstin)) {
                $party->gstin = strtoupper((string) $party->gstin);
            }
        });

        static::updating(function (Party $party): void {
            if ($party->isDirty('gstin') && filled($party->gstin)) {
                $party->gstin = strtoupper((string) $party->gstin);
            }
        });
    }

    protected static function newFactory(): PartyFactory
    {
        return PartyFactory::new();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
