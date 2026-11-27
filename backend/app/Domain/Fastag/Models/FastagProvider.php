<?php

namespace App\Domain\Fastag\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $status
 * @property bool $supports_live_api
 */
class FastagProvider extends Model
{
    protected $table = 'fastag_providers';

    protected $fillable = [
        'code', 'name', 'status', 'supports_live_api', 'capabilities', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'supports_live_api' => 'boolean',
            'capabilities' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function isOperationalCatalog(): bool
    {
        return $this->status === 'available';
    }
}
