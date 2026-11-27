<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\ExpenseClassification;
use App\Domain\Fleet\Enums\ExpenseEntryMode;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Database\Factories\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $code
 * @property ExpenseClassification $classification
 * @property bool $is_system
 * @property string|null $translation_key
 * @property MasterStatus $status
 */
class ExpenseCategory extends CompanyScopedModel
{
    /** @use HasFactory<ExpenseCategoryFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'classification',
        'entry_mode',
        'requires_description',
        'requires_custom_name',
        'is_compensation_related',
        'is_system',
        'translation_key',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'classification' => ExpenseClassification::class,
            'entry_mode' => ExpenseEntryMode::class,
            'requires_description' => 'boolean',
            'requires_custom_name' => 'boolean',
            'is_compensation_related' => 'boolean',
            'is_system' => 'boolean',
            'status' => MasterStatus::class,
        ];
    }

    protected static function newFactory(): ExpenseCategoryFactory
    {
        return ExpenseCategoryFactory::new();
    }
}
