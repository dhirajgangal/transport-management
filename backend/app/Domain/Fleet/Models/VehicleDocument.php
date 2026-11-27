<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\VehicleDocumentType;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $vehicle_id
 * @property VehicleDocumentType $document_type
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property int $attachment_id
 * @property bool $is_current
 * @property-read Vehicle|null $vehicle
 */
class VehicleDocument extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'vehicle_id',
        'document_type',
        'title',
        'document_number',
        'issued_on',
        'expires_on',
        'attachment_id',
        'replaces_document_id',
        'is_current',
        'uploaded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => VehicleDocumentType::class,
            'issued_on' => 'date',
            'expires_on' => 'date',
            'is_current' => 'boolean',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
