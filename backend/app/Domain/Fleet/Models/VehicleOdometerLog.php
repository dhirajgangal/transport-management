<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\VehicleOdometerLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_id
 * @property string $reading
 * @property string|null $previous_reading
 * @property OdometerSource $source
 * @property bool $is_correction
 */
class VehicleOdometerLog extends CompanyScopedModel
{
    /** @use HasFactory<VehicleOdometerLogFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id',
        'vehicle_id',
        'reading',
        'previous_reading',
        'recorded_at',
        'source',
        'source_ref_type',
        'source_ref_id',
        'is_correction',
        'correction_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'reading' => 'decimal:1',
            'previous_reading' => 'decimal:1',
            'recorded_at' => 'datetime',
            'source' => OdometerSource::class,
            'is_correction' => 'boolean',
        ];
    }

    protected static function newFactory(): VehicleOdometerLogFactory
    {
        return VehicleOdometerLogFactory::new();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function sourceRef(): MorphTo
    {
        return $this->morphTo();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
