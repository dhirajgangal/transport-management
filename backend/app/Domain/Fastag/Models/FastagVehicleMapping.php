<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $fastag_account_id
 * @property int $vehicle_id
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property string|null $external_tag_id
 * @property bool $is_primary
 * @property string $source
 */
class FastagVehicleMapping extends CompanyScopedModel
{
    protected $table = 'fastag_vehicle_mappings';

    protected $fillable = [
        'uuid', 'company_id', 'fastag_account_id', 'vehicle_id', 'external_tag_id', 'masked_tag_id',
        'effective_from', 'effective_to', 'is_primary', 'source', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagVehicleMapping $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<FastagAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(FastagAccount::class, 'fastag_account_id');
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
