<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Material extends CompanyScopedModel
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'unit',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => MasterStatus::class,
        ];
    }

    protected static function newFactory(): MaterialFactory
    {
        return MaterialFactory::new();
    }
}
