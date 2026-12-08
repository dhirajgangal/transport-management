<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\TenantRole;

/**
 * Canonical permission map for tenant roles. Database role_permissions mirrors this for auditability.
 */
final class RolePermissionRegistry
{
    /**
     * @return array<string, list<string>>
     */
    public static function map(): array
    {
        return [
            TenantRole::Owner->value => [
                'company.settings.manage',
                'company.team.manage',
                'company.activity.read',
                'company.team.read',
                'masters.manage',
                'masters.read',
                'trips.manage',
                'trips.read',
                'trips.commercial.read',
                'trips.loads.manage',
                'vehicle_groups.manage',
                'diesel.manage',
                'expenses.manage',
                'ledger.party.manage',
                'ledger.pump.manage',
                'reports.profit.read',
                'reports.read',
                'reports.export',
                'partners.distribute',
                'period.lock',
                'accounting.read',
                'accounting.manage',
                'accounting.reverse',
                'accounting.reconcile',
                'accounting.close',
                'accounting.review',
                'accounting.reopen',
                'capital.read',
                'capital.manage',
                'distribution.schemes.read',
                'distribution.schemes.manage',
                'distribution.runs.finalize',
                'loans.read',
                'loans.manage',
                'cash_credit.read',
                'cash_credit.manage',
                'fastag.read',
                'fastag.manage',
                'fastag.import',
                'fastag.reconcile',
                'online_toll.manage',
                'expenses.enter',
                'expenses.post',
                'driver_salary.read',
                'driver_salary.manage',
                'driver_compensation.manage',
                'driver_advances.read',
                'driver_advances.manage',
                'driver_settlements.manage',
                'import.preview',
                'import.approve_post',
                'import.operational_commit',
                'subscription.read',
                'subscription.manage',
                'gps.read',
                'gps.track',
                'gps.history',
                'gps.manage',
            ],
            TenantRole::OfficeStaff->value => [
                'company.team.read',
                'masters.manage',
                'masters.read',
                'trips.manage',
                'trips.read',
                'trips.commercial.read',
                'trips.loads.manage',
                'vehicle_groups.manage',
                'diesel.manage',
                'expenses.manage',
                'expenses.enter',
                'ledger.party.manage',
                'ledger.pump.manage',
                'accounting.read',
                'reports.read',
                'capital.read',
                'loans.read',
                'cash_credit.read',
                'fastag.read',
                'fastag.import',
                'driver_salary.read',
                'driver_advances.read',
                'import.preview',
                'subscription.read',
            ],
            TenantRole::Driver->value => [
                'trips.read.own',
                'trips.status.update.own',
                'diesel.manage.own',
                'expenses.manage.own',
                'masters.pumps.read',
                'masters.vehicles.read.own',
                'masters.drivers.read.own',
                'masters.documents.read.own',
                // Drivers may consent, start/stop own session, and submit locations — no fleet history.
                'gps.track',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function forRole(TenantRole|string $role): array
    {
        $key = $role instanceof TenantRole ? $role->value : $role;

        return self::map()[$key] ?? [];
    }

    public static function roleCan(TenantRole|string $role, string $permission): bool
    {
        return in_array($permission, self::forRole($role), true);
    }

    /**
     * Commercial fields drivers must never receive.
     *
     * @return list<string>
     */
    public static function driverHiddenFields(): array
    {
        return [
            'freight_amount',
            'freight',
            'advance_amount',
            'profit',
            'profit_amount',
            'contribution_amount',
            'party_balance',
            'pump_balance',
            'partner_distribution',
            'distribution_run',
            'distribution_scheme',
            'beneficiary_totals',
            'revenue',
            'net_profit',
            'salary_amount',
            'salary_type',
            'credit_limit',
            'opening_balance',
            'opening_payable_balance',
            'opening_balance_type',
            'opening_balance_date',
            'share_percent',
            'ownership_percent',
            'total_advance_amount',
            'reimbursement_payable_amount',
            'outstanding_amount',
        ];
    }
}
