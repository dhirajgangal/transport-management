<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\DriverDocumentType;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $driver_id
 * @property DriverDocumentType $document_type
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property int $attachment_id
 * @property bool $is_current
 * @property-read Driver|null $driver
 */
class DriverDocument extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'driver_id',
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
            'document_type' => DriverDocumentType::class,
            'issued_on' => 'date',
            'expires_on' => 'date',
            'is_current' => 'boolean',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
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
