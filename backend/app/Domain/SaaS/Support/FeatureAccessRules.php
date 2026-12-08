<?php

namespace App\Domain\SaaS\Support;

use App\Domain\Sync\Enums\SyncOperationType;

/**
 * Which subscription features open which company API actions. One table for REST and offline sync.
 *
 * A rule lists alternatives: the company needs at least one of them. Records that several modules
 * use (parties, pumps, payment accounts) open with any of those modules.
 *
 * Reading existing records is never listed, except reports and export files. Finishing what already
 * exists (completing a trip, verifying, approving, paying, reversing) is listed in OPEN_ACTIONS.
 * Every changing company route is in RULES, in OPEN_ACTIONS, or carries `subscription:` middleware.
 * Limits (vehicles, drivers, users) are separate and stay with UsageLimitService.
 */
final class FeatureAccessRules
{
    private const VEHICLES = ['vehicles.manage'];

    private const DRIVERS = ['drivers.manage'];

    private const TRIPS = ['trips.manage'];

    private const DIESEL = ['diesel.manage'];

    private const EXPENSES = ['expenses.manage'];

    private const PARTIES = ['trips.manage', 'ledger.party', 'accounting.core'];

    private const PUMPS = ['diesel.manage', 'ledger.pump'];

    private const PARTNERS = ['capital.partners', 'distribution'];

    private const EXPENSE_SETUP = ['expenses.manage', 'accounting.core'];

    private const ODOMETER = ['vehicles.manage', 'trips.manage', 'diesel.manage', 'mileage.trip'];

    private const ACCOUNTING = ['accounting.core'];

    private const BOOKS = ['accounting.core', 'ledger.party', 'ledger.pump', 'loans', 'cash_credit', 'capital.partners'];

    private const FASTAG = ['fastag', 'fastag.statement_import', 'fastag.multi_provider', 'fastag.sync.synthetic'];

    private const MILEAGE = ['mileage.trip'];

    private const REPORTS = ['reports'];

    /** @var array<string, list<string>> "METHOD path" without the api/v1 prefix. */
    public const RULES = [
        // Fleet
        'PATCH vehicles/{vehicle}' => self::VEHICLES,
        'POST vehicles/{vehicle}/documents' => self::VEHICLES,
        'POST vehicles/{vehicle}/assign-driver' => ['vehicles.manage', 'drivers.manage', 'trips.manage'],
        'POST vehicle-types' => self::VEHICLES,
        'PATCH vehicle-types/{vehicleType}' => self::VEHICLES,
        'POST vehicle-types/{vehicleType}/restore' => self::VEHICLES,
        'POST vehicle-groups' => self::VEHICLES,
        'PATCH vehicle-groups/{vehicleGroup}' => self::VEHICLES,
        'POST vehicle-groups/{vehicleGroup}/restore' => self::VEHICLES,
        'POST vehicle-groups/{vehicleGroup}/members' => self::VEHICLES,
        'POST vehicles/{vehicle}/odometer-logs' => self::ODOMETER,
        'PATCH drivers/{driver}' => self::DRIVERS,
        'POST drivers/{driver}/documents' => self::DRIVERS,
        'POST drivers/{driver}/create-login' => self::DRIVERS,

        // Parties, pumps, partners, supporting lists
        'POST parties' => self::PARTIES,
        'PATCH parties/{party}' => self::PARTIES,
        'POST parties/{party}/restore' => self::PARTIES,
        'POST fuel-pumps' => self::PUMPS,
        'PATCH fuel-pumps/{fuelPump}' => self::PUMPS,
        'POST fuel-pumps/{fuelPump}/restore' => self::PUMPS,
        'POST fuel-pumps/{fuelPump}/rates' => self::PUMPS,
        'POST partners' => self::PARTNERS,
        'PATCH partners/{partner}' => self::PARTNERS,
        'POST partners/{partner}/restore' => self::PARTNERS,
        'POST vehicles/{vehicle}/partnerships' => self::PARTNERS,
        'POST entity-identity-maps' => ['accounting.core', 'capital.partners', 'imports'],
        'POST expense-categories' => self::EXPENSE_SETUP,
        'PATCH expense-categories/{expenseCategory}' => self::EXPENSE_SETUP,
        'POST expense-categories/{expenseCategory}/restore' => self::EXPENSE_SETUP,
        'POST locations' => self::TRIPS,
        'PATCH locations/{location}' => self::TRIPS,
        'POST locations/{location}/restore' => self::TRIPS,
        'POST routes' => self::TRIPS,
        'PATCH routes/{route}' => self::TRIPS,
        'POST routes/{route}/restore' => self::TRIPS,
        'POST materials' => self::TRIPS,
        'PATCH materials/{material}' => self::TRIPS,
        'POST materials/{material}/restore' => self::TRIPS,

        // Trips
        'POST trips' => self::TRIPS,
        'PATCH trips/{trip}' => self::TRIPS,
        'DELETE trips/{trip}' => self::TRIPS,
        'POST trips/{trip}/assign' => self::TRIPS,
        'POST trips/{trip}/advances' => self::TRIPS,
        'POST trips/{trip}/loads' => self::TRIPS,
        'DELETE trips/{trip}/loads/{load}' => self::TRIPS,
        'POST trips/{trip}/stops' => self::TRIPS,
        'PATCH trips/{trip}/stops/{stop}' => self::TRIPS,
        'DELETE trips/{trip}/stops/{stop}' => self::TRIPS,
        'POST driver-compensation/rates' => ['trips.manage', 'accounting.core'],

        // Mileage (the services check it too)
        'POST trips/{trip}/fuel-mileage/calculate' => self::MILEAGE,
        'POST trips/{trip}/fuel-readings' => self::MILEAGE,
        'POST fuel-tank-movements' => self::MILEAGE,
        'PUT vehicles/{vehicle}/mileage-settings' => self::MILEAGE,

        // Diesel and expenses
        'POST diesel-entries' => self::DIESEL,
        'POST driver/diesel-entries' => self::DIESEL,
        'PATCH diesel-entries/{dieselEntry}' => self::DIESEL,
        'DELETE diesel-entries/{dieselEntry}' => self::DIESEL,
        'POST trip-expenses' => self::EXPENSES,
        'POST driver/trip-expenses' => self::EXPENSES,
        'PATCH trip-expenses/{tripExpense}' => self::EXPENSES,
        'DELETE trip-expenses/{tripExpense}' => self::EXPENSES,
        'POST vehicle-expenses' => self::EXPENSES,
        'PATCH vehicle-expenses/{vehicleExpense}' => self::EXPENSES,
        'DELETE vehicle-expenses/{vehicleExpense}' => self::EXPENSES,
        'POST attachments' => ['trips.manage', 'diesel.manage', 'expenses.manage'],

        // Accounting
        'POST accounting/accounts' => self::BOOKS,
        'POST accounting/accounts/seed' => self::BOOKS,
        'PATCH accounting/accounts/{account}' => self::BOOKS,
        'DELETE accounting/accounts/{account}' => self::BOOKS,
        'POST accounting/accounts/{account}/cash-kind' => self::BOOKS,
        'POST accounting/periods/ensure' => self::BOOKS,
        'POST accounting/payment-accounts' => self::BOOKS,
        'PATCH accounting/payment-accounts/{paymentAccount}' => self::BOOKS,
        'POST accounting/payment-account-transfers' => self::BOOKS,
        'POST accounting/parties/{party}/opening-balance/post' => ['ledger.party'],
        'POST accounting/fuel-pumps/{fuelPump}/opening-balance/post' => ['ledger.pump'],
        'POST accounting/party-receipts' => ['ledger.party', 'accounting.core'],
        'POST accounting/pump-payments' => ['ledger.pump', 'accounting.core'],
        'POST accounting/capital-transactions' => ['capital.partners'],
        'POST accounting/partner-capital-accounts/ensure' => ['capital.partners'],
        'POST accounting/partner-current-accounts/ensure' => ['capital.partners'],
        'POST accounting/partner-current-transactions' => ['capital.partners'],
        'POST accounting/vehicle-acquisitions' => self::ACCOUNTING,
        'POST accounting/distribution-schemes' => ['distribution'],
        'POST accounting/distribution-schemes/{distributionScheme}/versions' => ['distribution'],
        'PUT accounting/distribution-scheme-versions/{distributionSchemeVersion}/stages' => ['distribution'],
        'POST accounting/distribution-scheme-versions/{distributionSchemeVersion}/activate' => ['distribution'],
        'POST accounting/distribution-runs/calculate' => ['distribution'],
        'POST accounting/vehicle-loans' => ['loans'],
        'POST accounting/vehicle-loans/{vehicleLoan}/disburse' => ['loans'],
        'POST accounting/cash-credit-facilities' => ['cash_credit'],
        'POST accounting/cash-credit-facilities/{cashCreditFacility}/drawdowns' => ['cash_credit'],
        'POST accounting/drivers/{driver}/salary-history' => self::ACCOUNTING,
        'POST accounting/driver-salary-records' => self::ACCOUNTING,
        'POST accounting/drivers/{driver}/salary-advances' => self::ACCOUNTING,
        'POST accounting/vehicle-fixed-expenses' => self::EXPENSE_SETUP,
        'POST accounting/vehicle-fixed-expenses/enter' => self::EXPENSE_SETUP,
        'POST accounting/online-toll-payments' => self::EXPENSE_SETUP,
        'POST monthly-closings' => self::ACCOUNTING,

        // FASTag
        'POST accounting/fastag-accounts' => self::FASTAG,
        'PATCH accounting/fastag-accounts/{fastagAccount}' => self::FASTAG,
        'POST accounting/fastag-accounts/{fastagAccount}/recharges' => self::FASTAG,
        'POST accounting/fastag-accounts/{fastagAccount}/toll-transactions' => self::FASTAG,
        'POST accounting/fastag-accounts/{fastagAccount}/aggregate-tolls' => self::FASTAG,
        'POST accounting/fastag-accounts/{fastagAccount}/balance-checks' => self::FASTAG,
        'POST accounting/fastag/connections' => self::FASTAG,
        'POST accounting/fastag/connections/{connection}/verify' => self::FASTAG,
        'POST accounting/fastag/connections/{connection}/retrieve-transactions' => self::FASTAG,
        'POST accounting/fastag/connections/{connection}/sync' => self::FASTAG,
        'POST accounting/fastag/vehicle-mappings' => self::FASTAG,
        'POST accounting/fastag/statement-imports' => ['fastag.statement_import'],
        'POST accounting/fastag/statement-imports/{statementImport}/preview' => ['fastag.statement_import'],
        'POST accounting/fastag/statement-imports/{statementImport}/validate' => ['fastag.statement_import'],
        'POST accounting/fastag/reconciliation/suggest-individual/{staged}' => ['fastag.trip_matching'],
        'POST accounting/fastag/reconciliation/allocate-aggregate' => self::FASTAG,

        // Reports. Lists a ledger screen needs also open with that ledger.
        'GET reports/tables/{type}' => self::REPORTS,
        'GET reports/monthly-vehicle-profit' => self::REPORTS,
        'GET reports/monthly-group-profit' => self::REPORTS,
        'GET reports/monthly-company-profit' => self::REPORTS,
        'GET reports/annual-profit' => self::REPORTS,
        'GET reports/annual-distribution' => self::REPORTS,
        'GET reports/cash-flow' => self::REPORTS,
        'GET reports/trial-balance' => self::REPORTS,
        'GET reports/balance-sheet' => self::REPORTS,
        'GET reports/monthly-readiness' => ['reports', 'accounting.core'],
        'GET accounting/reports/financial-readiness' => ['reports', 'accounting.core'],
        'GET accounting/reports/receivables' => ['reports', 'ledger.party'],
        'GET accounting/reports/receivable-ageing' => ['reports', 'ledger.party'],
        'GET accounting/reports/payables' => ['reports', 'ledger.pump'],
        'GET accounting/reports/payable-ageing' => ['reports', 'ledger.pump'],
        'GET accounting/reports/unallocated' => ['reports', 'ledger.party', 'ledger.pump'],
        'GET accounting/fastag/vehicle-toll-report' => self::REPORTS,
        'GET trips/{trip}/round-trip-report' => self::REPORTS,
        'GET mileage-reports/fleet' => ['reports', 'mileage.trip'],
        'GET vehicles/{vehicle}/mileage-report' => ['reports', 'mileage.trip'],
        'GET vehicles/{vehicle}/mileage-report/monthly' => ['reports', 'mileage.trip'],
        'GET vehicles/{vehicle}/mileage-report/yearly' => ['reports', 'mileage.trip'],
        'GET drivers/{driver}/mileage-report' => ['reports', 'mileage.trip'],

        // Exports, imports, offline
        'POST report-exports' => ['exports'],
        'GET report-exports/{reportExport}/download' => ['exports'],
        'POST import-batches' => ['imports'],
        'POST import-batches/{importBatch}/validate' => ['imports'],
        'POST import-batches/{importBatch}/preview' => ['imports'],
        'POST import-batches/{importBatch}/mappings' => ['imports'],
        'POST import-batches/{importBatch}/approve' => ['imports'],
        'POST import-batches/{importBatch}/commit-operational' => ['imports'],
        'POST import-batches/{importBatch}/attempt-apply' => ['imports'],
        'POST sync/attachments' => ['sync.offline'],
    ];

    /**
     * Money still owed can be collected or paid after the ledger feature is switched off.
     *
     * @var array<string, string> rule => request field naming the party or pump
     */
    public const SETTLES_OUTSTANDING = [
        'POST accounting/party-receipts' => 'party_id',
        'POST accounting/pump-payments' => 'fuel_pump_id',
    ];

    /** Changing routes that need no feature: account upkeep and finishing what already exists. */
    public const OPEN_ACTIONS = [
        // Account, team and support
        'PATCH company', 'POST company/logo', 'PUT company/settings',
        'POST company/branches', 'PATCH company/branches/{branch}', 'DELETE company/branches/{branch}',
        'POST memberships/invite', 'PATCH memberships/{membership}', 'DELETE memberships/{membership}',
        // Resetting or removing a sign-in PIN is account safety, never a paid feature.
        'POST memberships/{membership}/pin', 'DELETE memberships/{membership}/pin',
        'POST drivers/{driver}/pin', 'DELETE drivers/{driver}/pin',
        'POST partners/{partner}/owner-access',
        'POST support/tickets', 'POST support/tickets/{ticket}/replies',
        'POST notifications/read-all', 'POST notifications/{notification}/read',
        'POST subscription/trial', 'POST subscription/plan-change-requests', 'POST subscription/checkout', 'POST subscription/renew',

        // Archiving removes nothing and frees a limit; unassigning closes an assignment.
        'DELETE vehicle-types/{vehicleType}', 'DELETE vehicles/{vehicle}', 'DELETE drivers/{driver}',
        'DELETE parties/{party}', 'DELETE fuel-pumps/{fuelPump}', 'DELETE partners/{partner}',
        'DELETE vehicle-groups/{vehicleGroup}', 'DELETE expense-categories/{expenseCategory}',
        'DELETE locations/{location}', 'DELETE routes/{route}', 'DELETE materials/{material}',
        'POST vehicles/{vehicle}/unassign-driver', 'POST vehicle-groups/{vehicleGroup}/members/{member}/end',

        // Finishing existing trips
        'POST trips/{trip}/start', 'POST trips/{trip}/complete', 'POST trips/{trip}/verify', 'POST trips/{trip}/cancel',
        'POST driver/trips/{trip}/start', 'POST driver/trips/{trip}/complete',
        'PATCH trips/{trip}/loads/{load}', 'POST trips/{trip}/stops/{stop}/progress', 'POST trips/{trip}/stops/{stop}/evidence',
        'POST trips/{trip}/advance-returns', 'POST trips/{trip}/compensation-entries',
        'POST freight/quote', 'POST driver-compensation/quote',
        'POST diesel-entries/{dieselEntry}/verify',
        'POST trip-expenses/{tripExpense}/approve', 'POST trip-expenses/{tripExpense}/reject',

        // Settling, correcting and closing existing accounting
        'POST accounting/journal-entries/{journalEntry}/reverse',
        'POST accounting/periods/{period}/lock',
        'POST accounting/payment-account-transfers/{clientUuid}/cancel',
        'POST accounting/trip-loads/{tripLoad}/recognize',
        'POST accounting/trip-loads/{tripLoad}/attempt-automatic-recognition',
        'POST accounting/diesel-entries/{dieselEntry}/post',
        'POST accounting/party-receipts/{clientUuid}/cancel',
        'POST accounting/party-receipts/{partyReceipt}/allocate',
        'POST accounting/party-receipts/{partyReceipt}/reverse',
        'POST accounting/pump-payments/{clientUuid}/cancel',
        'POST accounting/pump-payments/{pumpPayment}/allocate',
        'POST accounting/pump-payments/{pumpPayment}/reverse',
        'POST accounting/capital-transactions/{capitalTransaction}/reverse',
        'POST accounting/partner-current-transactions/{partnerCurrentTransaction}/reverse',
        'POST accounting/vehicle-acquisitions/{vehicleAcquisition}/attempt-capitalize',
        'POST accounting/vehicle-acquisitions/{vehicleAcquisition}/mark-pending-mapping',
        'POST accounting/distribution-runs/{distributionRun}/lock-snapshot',
        'POST accounting/distribution-runs/{distributionRun}/attempt-post',
        'POST accounting/vehicle-loans/{vehicleLoan}/payments',
        'POST accounting/loan-payments/{loanPayment}/classify',
        'POST accounting/cash-credit-facilities/{cashCreditFacility}/principal-repayments',
        'POST accounting/cash-credit-facilities/{cashCreditFacility}/interest-charges',
        'POST accounting/fastag-accounts/{fastagAccount}/recharges/{clientUuid}/cancel',
        'POST accounting/fastag-accounts/{fastagAccount}/refunds',
        'POST accounting/fastag/connections/{connection}/disconnect',
        'POST accounting/fastag/reconciliation/{reconciliation}/review',
        'POST accounting/fastag/reconciliation/{reconciliation}/approve',
        'POST accounting/driver-salary-advances/{driverSalaryAdvance}/allocate',
        'POST accounting/driver-salary-records/{driverSalaryRecord}/payments',
        'POST accounting/driver-compensation-entries/{compensationEntry}/accrue',
        'POST accounting/driver-compensation-entries/{compensationEntry}/payments',
        'POST accounting/trip-advances/{tripAdvance}/post',
        'POST accounting/trips/{trip}/advance-settlements/post',
        'POST accounting/driver-advance-settlements/{driverAdvanceSettlement}/reverse',
        'POST accounting/driver-advance-settlements/{driverAdvanceSettlement}/reimbursement-payments',
        'POST accounting/vehicle-fixed-expenses/{vehicleFixedExpense}/post',
        'POST monthly-closings/{monthlyClosing}/validate', 'POST monthly-closings/{monthlyClosing}/calculate',
        'POST monthly-closings/{monthlyClosing}/review', 'POST monthly-closings/{monthlyClosing}/finalize',
        'POST submissions/{key}/cancel',

        // Offline: a push is checked per entry; the rest keeps waiting entries recoverable.
        'POST sync/push', 'POST sync/devices', 'DELETE sync/devices/{device}',
        'POST sync/conflicts/{conflict}/resolve', 'DELETE sync/attachments/{clientUuid}',
    ];

    /**
     * Empty means the entry finishes something that already exists.
     *
     * @return list<string>
     */
    public static function forSyncOperation(SyncOperationType $type): array
    {
        return match ($type) {
            SyncOperationType::TripCreate, SyncOperationType::TripLoadCreate, SyncOperationType::TripAdvanceCreate => self::TRIPS,
            SyncOperationType::TripStart, SyncOperationType::TripComplete, SyncOperationType::TripCancel => [],
            SyncOperationType::DieselCreate => self::DIESEL,
            SyncOperationType::TripExpenseCreate => self::EXPENSES,
            SyncOperationType::VehicleExpenseEnter => self::EXPENSE_SETUP,
            SyncOperationType::OdometerCreate => self::ODOMETER,
        };
    }
}
