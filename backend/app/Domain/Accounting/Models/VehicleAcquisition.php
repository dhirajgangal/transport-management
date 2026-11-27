<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\AcquisitionCapitalizationStatus;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Workbook investment basis capture — not automatic asset capitalization (ADR-025).
 *
 * @property string $investment_basis_amount
 * @property AcquisitionCapitalizationStatus $capitalization_status
 * @property Carbon|string $acquisition_date
 */
class VehicleAcquisition extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'vehicle_id', 'acquisition_date', 'investment_basis_amount',
        'purchase_price_amount', 'other_costs_amount', 'currency', 'capitalization_status',
        'capitalized_amount', 'capitalization_journal_entry_id', 'source_reference',
        'component_breakdown', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'investment_basis_amount' => 'decimal:2',
            'purchase_price_amount' => 'decimal:2',
            'other_costs_amount' => 'decimal:2',
            'capitalized_amount' => 'decimal:2',
            'capitalization_status' => AcquisitionCapitalizationStatus::class,
            'component_breakdown' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleAcquisition $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function capitalizationJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'capitalization_journal_entry_id');
    }
}
