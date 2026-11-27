<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fastag\Models\FastagConnection;
use App\Domain\Fastag\Models\FastagProvider;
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
 * @property int|null $vehicle_id
 * @property int|null $fastag_connection_id
 * @property string $provider_name
 * @property string $name
 * @property string $wallet_scope
 * @property string|null $opening_balance
 * @property bool $opening_balance_known
 * @property string|null $provider_verified_balance
 * @property Carbon|null $provider_verified_balance_at
 * @property string $status
 * @property-read Collection<int, FastagTransaction> $transactions
 */
class FastagAccount extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'vehicle_id', 'fastag_connection_id', 'fastag_provider_id',
        'provider_name', 'custom_provider_name', 'masked_tag_id', 'provider_account_ref',
        'name', 'wallet_scope', 'status',
        'opening_balance', 'opening_balance_known', 'opening_balance_date', 'opening_posted',
        'provider_verified_balance', 'provider_verified_balance_at',
        'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'opening_balance_date' => 'date',
            'opening_posted' => 'boolean',
            'opening_balance_known' => 'boolean',
            'provider_verified_balance' => 'decimal:2',
            'provider_verified_balance_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagAccount $account): void {
            if (empty($account->uuid)) {
                $account->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<FastagConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(FastagConnection::class, 'fastag_connection_id');
    }

    /** @return BelongsTo<FastagProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(FastagProvider::class, 'fastag_provider_id');
    }

    /** @return HasMany<FastagTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(FastagTransaction::class);
    }
}
