<?php

namespace App\Domain\Fleet\Services;

use App\Domain\Fleet\Enums\ExpenseClassification;
use App\Domain\Fleet\Enums\ExpenseEntryMode;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Tenancy\Services\TenantContext;

final class ExpenseCategorySeederService
{
    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     classification: ExpenseClassification,
     *     entry_mode?: ExpenseEntryMode,
     *     requires_description?: bool,
     *     requires_custom_name?: bool,
     *     is_compensation_related?: bool
     * }>
     */
    public static function defaults(): array
    {
        return [
            // Legacy Phase 2 defaults (preserved)
            ['code' => 'toll', 'name' => 'Toll', 'classification' => ExpenseClassification::Trip],
            ['code' => 'parking', 'name' => 'Parking', 'classification' => ExpenseClassification::Trip],
            ['code' => 'loading', 'name' => 'Loading', 'classification' => ExpenseClassification::Trip],
            ['code' => 'unloading', 'name' => 'Unloading', 'classification' => ExpenseClassification::Trip],
            ['code' => 'hamali', 'name' => 'Hamali', 'classification' => ExpenseClassification::Trip],
            ['code' => 'food', 'name' => 'Food', 'classification' => ExpenseClassification::Trip],
            ['code' => 'other_trip', 'name' => 'Other trip expenses', 'classification' => ExpenseClassification::Trip],
            ['code' => 'driver_salary', 'name' => 'Driver salary', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'loan_emi', 'name' => 'Loan EMI', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'insurance', 'name' => 'Insurance', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'maintenance', 'name' => 'Maintenance', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'tyres', 'name' => 'Tyres', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'permit', 'name' => 'Permit', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'fitness', 'name' => 'Fitness', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'puc', 'name' => 'PUC', 'classification' => ExpenseClassification::VehicleFixed],
            ['code' => 'other_vehicle', 'name' => 'Other vehicle expenses', 'classification' => ExpenseClassification::VehicleFixed],

            // Client driver document categories (Phase 3.1B)
            ['code' => 'loading_labour', 'name' => 'Loading labour', 'classification' => ExpenseClassification::Trip],
            ['code' => 'unloading_labour', 'name' => 'Unloading labour', 'classification' => ExpenseClassification::Trip],
            ['code' => 'entry_fee', 'name' => 'Entry fee', 'classification' => ExpenseClassification::Trip],
            ['code' => 'gate_pass_fee', 'name' => 'Gate pass fee', 'classification' => ExpenseClassification::Trip],
            ['code' => 'pan_mava', 'name' => 'Pan and mava expense', 'classification' => ExpenseClassification::Trip],
            [
                'code' => 'daily_driver_allowance',
                'name' => 'Daily driver allowance',
                'classification' => ExpenseClassification::Trip,
                'is_compensation_related' => true,
            ],
            [
                'code' => 'daily_rate_driver_wages',
                'name' => 'Daily-rate driver wages',
                'classification' => ExpenseClassification::Trip,
                'is_compensation_related' => true,
            ],
            ['code' => 'greasing', 'name' => 'Greasing expense', 'classification' => ExpenseClassification::Trip],
            // Code retained as ticket_fare (alias: driver_travel_fare) — home-to-truck travel, not toll/freight.
            [
                'code' => 'ticket_fare',
                'name' => 'Driver Home-to-Truck Travel Fare',
                'classification' => ExpenseClassification::Trip,
            ],
            ['code' => 'weighbridge', 'name' => 'Weighbridge expense', 'classification' => ExpenseClassification::Trip],
            [
                'code' => 'roadside_garage',
                'name' => 'Roadside garage expense',
                'classification' => ExpenseClassification::Trip,
                'entry_mode' => ExpenseEntryMode::DescriptionAndAmount,
                'requires_description' => true,
            ],
            [
                'code' => 'other_driver',
                'name' => 'Other expense',
                'classification' => ExpenseClassification::Trip,
                'entry_mode' => ExpenseEntryMode::NameAndAmount,
                'requires_custom_name' => true,
            ],
        ];
    }

    public function seedDefaultsForCompany(int $companyId): void
    {
        $context = app(TenantContext::class);
        $previousCompanyId = $context->companyId();
        $previousMembershipId = $context->membershipId();
        $previousRole = $context->role();

        $context->set($companyId);

        try {
            foreach (self::defaults() as $row) {
                ExpenseCategory::withoutGlobalScopes()->updateOrCreate(
                    [
                        'company_id' => $companyId,
                        'code' => $row['code'],
                    ],
                    [
                        'name' => $row['name'],
                        'classification' => $row['classification']->value,
                        'entry_mode' => ($row['entry_mode'] ?? ExpenseEntryMode::AmountOnly)->value,
                        'requires_description' => (bool) ($row['requires_description'] ?? false),
                        'requires_custom_name' => (bool) ($row['requires_custom_name'] ?? false),
                        'is_compensation_related' => (bool) ($row['is_compensation_related'] ?? false),
                        'is_system' => true,
                        'translation_key' => 'expense_categories.'.$row['code'],
                        'status' => MasterStatus::Active->value,
                    ],
                );
            }
        } finally {
            $context->set($previousCompanyId, $previousMembershipId, $previousRole);
        }
    }
}
