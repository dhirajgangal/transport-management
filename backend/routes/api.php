<?php

use App\Http\Controllers\Api\V1\Accounting\AccountController;
use App\Http\Controllers\Api\V1\Accounting\AccountingPeriodController;
use App\Http\Controllers\Api\V1\Accounting\AccountingReportController;
use App\Http\Controllers\Api\V1\Accounting\DistributionController;
use App\Http\Controllers\Api\V1\Accounting\FastagIntegrationController;
use App\Http\Controllers\Api\V1\Accounting\FastagReconciliationController;
use App\Http\Controllers\Api\V1\Accounting\FastagStatementController;
use App\Http\Controllers\Api\V1\Accounting\FreightReceivableController;
use App\Http\Controllers\Api\V1\Accounting\JournalEntryController;
use App\Http\Controllers\Api\V1\Accounting\PartnerCapitalController;
use App\Http\Controllers\Api\V1\Accounting\PartnerCurrentController;
use App\Http\Controllers\Api\V1\Accounting\PartyAccountingController;
use App\Http\Controllers\Api\V1\Accounting\PaymentAccountController;
use App\Http\Controllers\Api\V1\Accounting\Phase4EController;
use App\Http\Controllers\Api\V1\Accounting\Phase4FReportController;
use App\Http\Controllers\Api\V1\Accounting\Phase4G1Controller;
use App\Http\Controllers\Api\V1\Accounting\PumpAccountingController;
use App\Http\Controllers\Api\V1\Accounting\ReconciliationController;
use App\Http\Controllers\Api\V1\Accounting\VehicleAcquisitionController;
use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\Auth\AccountPinController;
use App\Http\Controllers\Api\V1\Auth\MfaController;
use App\Http\Controllers\Api\V1\Auth\MobileAuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\PlatformAuthController;
use App\Http\Controllers\Api\V1\Auth\PlatformInvitationAcceptController;
use App\Http\Controllers\Api\V1\Auth\RegisterCompanyController;
use App\Http\Controllers\Api\V1\CompanyBranchController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CompanySettingController;
use App\Http\Controllers\Api\V1\Gps\GpsController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Imports\ExcelImportController;
use App\Http\Controllers\Api\V1\Masters\DocumentController;
use App\Http\Controllers\Api\V1\Masters\DriverController;
use App\Http\Controllers\Api\V1\Masters\EntityIdentityMapController;
use App\Http\Controllers\Api\V1\Masters\FuelPumpController;
use App\Http\Controllers\Api\V1\Masters\PartnerController;
use App\Http\Controllers\Api\V1\Masters\PartyController;
use App\Http\Controllers\Api\V1\Masters\SupportingMasterController;
use App\Http\Controllers\Api\V1\Masters\VehicleController;
use App\Http\Controllers\Api\V1\Masters\VehicleGroupController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Operations\AttachmentController;
use App\Http\Controllers\Api\V1\Operations\DashboardController;
use App\Http\Controllers\Api\V1\Operations\DieselEntryController;
use App\Http\Controllers\Api\V1\Operations\DriverCompensationController;
use App\Http\Controllers\Api\V1\Operations\DriverOperationsController;
use App\Http\Controllers\Api\V1\Operations\DriverPayController;
use App\Http\Controllers\Api\V1\Operations\FreightQuoteController;
use App\Http\Controllers\Api\V1\Operations\OdometerLogController;
use App\Http\Controllers\Api\V1\Operations\TripController;
use App\Http\Controllers\Api\V1\Operations\TripExpenseController;
use App\Http\Controllers\Api\V1\Operations\TripLoadController;
use App\Http\Controllers\Api\V1\Operations\TripMileageController;
use App\Http\Controllers\Api\V1\Operations\TripStopController;
use App\Http\Controllers\Api\V1\Operations\VehicleExpenseController;
use App\Http\Controllers\Api\V1\Platform\AuditEventController;
use App\Http\Controllers\Api\V1\Platform\CompanyController as PlatformCompanyController;
use App\Http\Controllers\Api\V1\Platform\ComplimentaryAccessController;
use App\Http\Controllers\Api\V1\Platform\MemberAccessController;
use App\Http\Controllers\Api\V1\Platform\PlatformAnalyticsController;
use App\Http\Controllers\Api\V1\Platform\PlatformBillingController;
use App\Http\Controllers\Api\V1\Platform\PlatformInvitationController;
use App\Http\Controllers\Api\V1\Platform\PlatformNotificationController;
use App\Http\Controllers\Api\V1\Platform\PlatformSettingsController;
use App\Http\Controllers\Api\V1\Platform\PlatformUserController;
use App\Http\Controllers\Api\V1\Platform\SaasPlatformController;
use App\Http\Controllers\Api\V1\Platform\SupportTicketController;
use App\Http\Controllers\Api\V1\SaaS\CompanySubscriptionController;
use App\Http\Controllers\Api\V1\SaaS\PaymentWebhookController;
use App\Http\Controllers\Api\V1\Sync\SyncController;
use App\Http\Middleware\EnsureApiSession;
use Illuminate\Support\Facades\Route;

$platformSessionStack = [
    EnsureApiSession::class,
];

Route::prefix('v1')->group(function () use ($platformSessionStack): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::prefix('auth')->group(function () use ($platformSessionStack): void {
        Route::post('/register-company', RegisterCompanyController::class)
            ->middleware('throttle:10,1');

        Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])
            ->middleware('throttle:5,1');
        Route::post('/password/reset', [PasswordResetController::class, 'reset'])
            ->middleware('throttle:5,1');

        Route::prefix('platform')->middleware($platformSessionStack)->group(function (): void {
            Route::post('/login', [PlatformAuthController::class, 'login'])
                ->middleware('throttle:10,1');

            // Public: possession of the emailed token is the credential.
            Route::middleware('throttle:10,1,platform-invitation')->group(function (): void {
                Route::post('/invitations/inspect', [PlatformInvitationAcceptController::class, 'inspect']);
                Route::post('/invitations/accept', [PlatformInvitationAcceptController::class, 'accept']);
            });

            Route::middleware(['auth:sanctum', 'account.active', 'platform'])->group(function (): void {
                Route::post('/logout', [PlatformAuthController::class, 'logout']);
                Route::get('/session', [PlatformAuthController::class, 'session']);

                Route::middleware('throttle:10,1,platform-mfa')->group(function (): void {
                    Route::post('/mfa/setup', [MfaController::class, 'setup']);
                    Route::post('/mfa/confirm', [MfaController::class, 'confirm']);
                    Route::post('/mfa/verify', [MfaController::class, 'verify']);
                    Route::post('/mfa/recovery', [MfaController::class, 'recover']);
                });

                Route::middleware('platform.mfa')->group(function (): void {
                    Route::get('/mfa/recovery-codes', [MfaController::class, 'recoveryStatus']);
                    Route::post('/mfa/recovery-codes', [MfaController::class, 'regenerateRecoveryCodes'])
                        ->middleware('throttle:5,1,platform-stepup');
                });
            });
        });

        Route::prefix('mobile')->group(function (): void {
            Route::post('/login', [MobileAuthController::class, 'login'])
                ->middleware('throttle:10,1');
            Route::post('/pin-login', [MobileAuthController::class, 'pinLogin'])
                ->middleware('throttle:10,1,pin-login');
            Route::post('/pin/forgot', [AccountPinController::class, 'forgot'])
                ->middleware('throttle:5,1,pin-forgot');

            Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
                Route::post('/logout', [MobileAuthController::class, 'logout']);
                Route::get('/devices', [MobileAuthController::class, 'devices']);
                Route::delete('/devices/{tokenId}', [MobileAuthController::class, 'revokeDevice'])
                    ->whereNumber('tokenId');
            });
        });
    });

    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me/preferences', [MeController::class, 'updatePreferences']);
        Route::post('/me/password', [MeController::class, 'changePassword'])
            ->middleware('throttle:5,1');

        // An owner's own PIN and recovery email.
        Route::middleware('throttle:10,1,account-pin')->group(function (): void {
            Route::post('/me/pin/email-code', [AccountPinController::class, 'emailCode']);
            Route::post('/me/pin', [AccountPinController::class, 'setPin']);
            Route::post('/me/pin/migrate', [AccountPinController::class, 'migrate']);
            Route::post('/me/recovery-email', [AccountPinController::class, 'changeEmail']);
            Route::post('/me/recovery-email/confirm', [AccountPinController::class, 'confirmEmail']);
        });

        Route::get('/memberships', [MembershipController::class, 'index']);
        Route::post('/memberships/select', [MembershipController::class, 'select']);
        Route::get('/memberships/invitations', [MembershipController::class, 'invitations']);
        Route::post('/memberships/invitations/{membership}/accept', [MembershipController::class, 'accept'])->whereNumber('membership');
        Route::post('/memberships/invitations/{membership}/decline', [MembershipController::class, 'decline'])->whereNumber('membership');
    });

    Route::middleware(['auth:sanctum', 'account.active', 'tenant', 'subscription.records', 'subscription.features'])->group(function (): void {
        Route::get('/activity', [ActivityController::class, 'index']);
        Route::post('/memberships/invite', [MembershipController::class, 'invite'])
            ->middleware('subscription:,users');

        Route::get('/memberships/team', [MembershipController::class, 'team']);
        Route::patch('/memberships/{membership}', [MembershipController::class, 'changeRole'])->whereNumber('membership');
        Route::delete('/memberships/{membership}', [MembershipController::class, 'revoke'])->whereNumber('membership');
        Route::post('/memberships/{membership}/pin', [MembershipController::class, 'setPin'])->whereNumber('membership');
        Route::delete('/memberships/{membership}/pin', [MembershipController::class, 'removePin'])->whereNumber('membership');
        Route::post('/drivers/{driver}/pin', [DriverController::class, 'setPin'])->whereNumber('driver');
        Route::delete('/drivers/{driver}/pin', [DriverController::class, 'removePin'])->whereNumber('driver');

        Route::get('/company', [CompanyController::class, 'show']);
        Route::patch('/company', [CompanyController::class, 'update']);
        Route::post('/company/logo', [CompanyController::class, 'uploadLogo']);
        Route::get('/company/logo', [CompanyController::class, 'downloadLogo']);

        Route::get('/company/settings', [CompanySettingController::class, 'index']);
        Route::put('/company/settings', [CompanySettingController::class, 'upsert']);
        Route::get('/company/settings/{key}', [CompanySettingController::class, 'show']);

        Route::get('/company/branches', [CompanyBranchController::class, 'index']);
        Route::post('/company/branches', [CompanyBranchController::class, 'store']);
        Route::patch('/company/branches/{branch}', [CompanyBranchController::class, 'update'])
            ->whereNumber('branch');
        Route::delete('/company/branches/{branch}', [CompanyBranchController::class, 'destroy'])
            ->whereNumber('branch');

        // —— Phase 2: Master data ——
        Route::get('/masters/dropdowns', [SupportingMasterController::class, 'dropdowns']);
        Route::get('/documents/expirations', [DocumentController::class, 'expirations']);
        Route::get('/attachments/{attachment}/download', [DocumentController::class, 'downloadAttachment'])
            ->whereNumber('attachment');

        Route::get('/vehicle-types', [SupportingMasterController::class, 'vehicleTypesIndex']);
        Route::post('/vehicle-types', [SupportingMasterController::class, 'vehicleTypesStore']);
        Route::patch('/vehicle-types/{vehicleType}', [SupportingMasterController::class, 'vehicleTypesUpdate'])
            ->whereNumber('vehicleType');
        Route::post('/vehicle-types/{vehicleType}/restore', [SupportingMasterController::class, 'vehicleTypesRestore'])->whereNumber('vehicleType');
        Route::delete('/vehicle-types/{vehicleType}', [SupportingMasterController::class, 'vehicleTypesArchive'])
            ->whereNumber('vehicleType');

        Route::get('/vehicles', [VehicleController::class, 'index']);
        Route::post('/vehicles', [VehicleController::class, 'store'])
            ->middleware('subscription:vehicles.manage,vehicles');
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->whereNumber('vehicle');
        Route::patch('/vehicles/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle');
        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'archive'])->whereNumber('vehicle');
        Route::post('/vehicles/{vehicle}/restore', [VehicleController::class, 'restore'])
            ->middleware('subscription:vehicles.manage,vehicles')->whereNumber('vehicle');
        Route::post('/vehicles/{vehicle}/assign-driver', [VehicleController::class, 'assignDriver'])->whereNumber('vehicle');
        Route::post('/vehicles/{vehicle}/unassign-driver', [VehicleController::class, 'unassignDriver'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/assignments', [VehicleController::class, 'assignmentHistory'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/documents', [DocumentController::class, 'listVehicleDocuments'])->whereNumber('vehicle');
        Route::post('/vehicles/{vehicle}/documents', [DocumentController::class, 'uploadVehicleDocument'])->whereNumber('vehicle');
        Route::post('/vehicles/{vehicle}/partnerships', [PartnerController::class, 'configureVehiclePartnership'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/partnerships', [PartnerController::class, 'vehiclePartnershipHistory'])->whereNumber('vehicle');

        Route::get('/drivers', [DriverController::class, 'index']);
        Route::post('/drivers', [DriverController::class, 'store'])
            ->middleware('subscription:drivers.manage,drivers');
        Route::get('/drivers/{driver}', [DriverController::class, 'show'])->whereNumber('driver');
        Route::patch('/drivers/{driver}', [DriverController::class, 'update'])->whereNumber('driver');
        Route::delete('/drivers/{driver}', [DriverController::class, 'archive'])->whereNumber('driver');
        Route::post('/drivers/{driver}/restore', [DriverController::class, 'restore'])
            ->middleware('subscription:drivers.manage,drivers')->whereNumber('driver');
        Route::post('/drivers/{driver}/create-login', [DriverController::class, 'createLogin'])->whereNumber('driver');
        Route::get('/drivers/{driver}/documents', [DocumentController::class, 'listDriverDocuments'])->whereNumber('driver');
        Route::post('/drivers/{driver}/documents', [DocumentController::class, 'uploadDriverDocument'])->whereNumber('driver');

        Route::get('/parties', [PartyController::class, 'index']);
        Route::post('/parties', [PartyController::class, 'store']);
        Route::get('/parties/{party}', [PartyController::class, 'show'])->whereNumber('party');
        Route::patch('/parties/{party}', [PartyController::class, 'update'])->whereNumber('party');
        Route::post('/parties/{party}/restore', [PartyController::class, 'restore'])->whereNumber('party');
        Route::delete('/parties/{party}', [PartyController::class, 'archive'])->whereNumber('party');

        Route::get('/fuel-pumps', [FuelPumpController::class, 'index']);
        Route::post('/fuel-pumps', [FuelPumpController::class, 'store']);
        Route::get('/fuel-pumps/{fuelPump}', [FuelPumpController::class, 'show'])->whereNumber('fuelPump');
        Route::patch('/fuel-pumps/{fuelPump}', [FuelPumpController::class, 'update'])->whereNumber('fuelPump');
        Route::post('/fuel-pumps/{fuelPump}/restore', [FuelPumpController::class, 'restore'])->whereNumber('fuelPump');
        Route::delete('/fuel-pumps/{fuelPump}', [FuelPumpController::class, 'archive'])->whereNumber('fuelPump');
        Route::get('/fuel-pumps/{fuelPump}/rates', [FuelPumpController::class, 'rates'])->whereNumber('fuelPump');
        Route::post('/fuel-pumps/{fuelPump}/rates', [FuelPumpController::class, 'storeRate'])->whereNumber('fuelPump');
        Route::get('/fuel-pumps/{fuelPump}/applicable-rate', [FuelPumpController::class, 'applicableRate'])->whereNumber('fuelPump');

        Route::get('/partners', [PartnerController::class, 'index']);
        Route::post('/partners', [PartnerController::class, 'store']);
        Route::get('/partners/{partner}', [PartnerController::class, 'show'])->whereNumber('partner');
        Route::patch('/partners/{partner}', [PartnerController::class, 'update'])->whereNumber('partner');
        Route::post('/partners/{partner}/restore', [PartnerController::class, 'restore'])->whereNumber('partner');
        Route::delete('/partners/{partner}', [PartnerController::class, 'archive'])->whereNumber('partner');
        Route::post('/partners/{partner}/owner-access', [PartnerController::class, 'enableOwnerAccess'])
            ->whereNumber('partner')->middleware('throttle:10,1,partner-owner-access');

        Route::get('/vehicle-groups', [VehicleGroupController::class, 'index']);
        Route::post('/vehicle-groups', [VehicleGroupController::class, 'store']);
        Route::get('/vehicle-groups/{vehicleGroup}', [VehicleGroupController::class, 'show'])->whereNumber('vehicleGroup');
        Route::patch('/vehicle-groups/{vehicleGroup}', [VehicleGroupController::class, 'update'])->whereNumber('vehicleGroup');
        Route::post('/vehicle-groups/{vehicleGroup}/restore', [VehicleGroupController::class, 'restore'])->whereNumber('vehicleGroup');
        Route::delete('/vehicle-groups/{vehicleGroup}', [VehicleGroupController::class, 'archive'])->whereNumber('vehicleGroup');
        Route::post('/vehicle-groups/{vehicleGroup}/members', [VehicleGroupController::class, 'addMember'])->whereNumber('vehicleGroup');
        Route::post('/vehicle-groups/{vehicleGroup}/members/{member}/end', [VehicleGroupController::class, 'endMember'])
            ->whereNumber('vehicleGroup')->whereNumber('member');

        Route::get('/entity-identity-maps', [EntityIdentityMapController::class, 'index']);
        Route::post('/entity-identity-maps', [EntityIdentityMapController::class, 'store']);

        Route::get('/expense-categories', [SupportingMasterController::class, 'expenseCategoriesIndex']);
        Route::post('/expense-categories', [SupportingMasterController::class, 'expenseCategoriesStore']);
        Route::patch('/expense-categories/{expenseCategory}', [SupportingMasterController::class, 'expenseCategoriesUpdate'])
            ->whereNumber('expenseCategory');
        Route::post('/expense-categories/{expenseCategory}/restore', [SupportingMasterController::class, 'expenseCategoriesRestore'])->whereNumber('expenseCategory');
        Route::delete('/expense-categories/{expenseCategory}', [SupportingMasterController::class, 'expenseCategoriesArchive'])
            ->whereNumber('expenseCategory');

        Route::get('/locations', [SupportingMasterController::class, 'locationsIndex']);
        Route::post('/locations', [SupportingMasterController::class, 'locationsStore']);
        Route::patch('/locations/{location}', [SupportingMasterController::class, 'locationsUpdate'])->whereNumber('location');
        Route::post('/locations/{location}/restore', [SupportingMasterController::class, 'locationsRestore'])->whereNumber('location');
        Route::delete('/locations/{location}', [SupportingMasterController::class, 'locationsArchive'])->whereNumber('location');

        Route::get('/routes', [SupportingMasterController::class, 'routesIndex']);
        Route::post('/routes', [SupportingMasterController::class, 'routesStore']);
        Route::patch('/routes/{route}', [SupportingMasterController::class, 'routesUpdate'])->whereNumber('route');
        Route::post('/routes/{route}/restore', [SupportingMasterController::class, 'routesRestore'])->whereNumber('route');
        Route::delete('/routes/{route}', [SupportingMasterController::class, 'routesArchive'])->whereNumber('route');

        Route::get('/materials', [SupportingMasterController::class, 'materialsIndex']);
        Route::post('/materials', [SupportingMasterController::class, 'materialsStore']);
        Route::patch('/materials/{material}', [SupportingMasterController::class, 'materialsUpdate'])->whereNumber('material');
        Route::post('/materials/{material}/restore', [SupportingMasterController::class, 'materialsRestore'])->whereNumber('material');
        Route::delete('/materials/{material}', [SupportingMasterController::class, 'materialsArchive'])->whereNumber('material');

        // —— Phase 3: Operations ——
        Route::get('/dashboard/operations', [DashboardController::class, 'operations']);

        Route::get('/trips', [TripController::class, 'index']);
        Route::post('/trips', [TripController::class, 'store']);
        Route::get('/trips/{trip}', [TripController::class, 'show'])->whereNumber('trip');
        Route::patch('/trips/{trip}', [TripController::class, 'update'])->whereNumber('trip');
        Route::delete('/trips/{trip}', [TripController::class, 'destroy'])->whereNumber('trip');
        Route::post('/trips/{trip}/assign', [TripController::class, 'assign'])->whereNumber('trip');
        Route::post('/trips/{trip}/start', [TripController::class, 'start'])->whereNumber('trip');
        Route::post('/trips/{trip}/complete', [TripController::class, 'complete'])->whereNumber('trip');
        Route::post('/trips/{trip}/verify', [TripController::class, 'verify'])->whereNumber('trip');
        Route::post('/trips/{trip}/cancel', [TripController::class, 'cancel'])->whereNumber('trip');
        Route::get('/trips/{trip}/status-history', [TripController::class, 'statusHistory'])->whereNumber('trip');
        Route::get('/trips/{trip}/profit-preview', [TripController::class, 'profitPreview'])->whereNumber('trip');
        Route::get('/trips/{trip}/contribution-preview', [TripController::class, 'contributionPreview'])->whereNumber('trip');
        Route::get('/trips/{trip}/round-trip-report', [TripController::class, 'roundTripReport'])->whereNumber('trip');
        Route::get('/trips/{trip}/fuel-mileage/preview', [TripMileageController::class, 'preview'])->whereNumber('trip');
        Route::get('/trips/{trip}/fuel-mileage', [TripMileageController::class, 'result'])->whereNumber('trip');
        Route::post('/trips/{trip}/fuel-mileage/calculate', [TripMileageController::class, 'calculate'])->whereNumber('trip');
        Route::get('/trips/{trip}/fuel-readings', [TripMileageController::class, 'showFuelReading'])->whereNumber('trip');
        Route::post('/trips/{trip}/fuel-readings', [TripMileageController::class, 'storeFuelReading'])->whereNumber('trip');
        Route::get('/fuel-tank-movements', [TripMileageController::class, 'indexTankMovements']);
        Route::post('/fuel-tank-movements', [TripMileageController::class, 'storeTankMovement']);
        Route::get('/mileage-reports/fleet', [TripMileageController::class, 'fleetReport']);
        Route::get('/vehicles/{vehicle}/mileage-settings', [TripMileageController::class, 'showVehicleConfig'])->whereNumber('vehicle');
        Route::put('/vehicles/{vehicle}/mileage-settings', [TripMileageController::class, 'upsertVehicleConfig'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/mileage-report', [TripMileageController::class, 'vehicleReport'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/mileage-report/monthly', [TripMileageController::class, 'monthlyReport'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/mileage-report/yearly', [TripMileageController::class, 'yearlyReport'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/mileage-warnings', [TripMileageController::class, 'warnings'])->whereNumber('vehicle');
        Route::get('/drivers/{driver}/mileage-report', [TripMileageController::class, 'driverReport'])->whereNumber('driver');
        Route::get('/trips/{trip}/advance-settlement', [TripController::class, 'advanceSettlementPreview'])->whereNumber('trip');
        Route::post('/trips/{trip}/advance-returns', [TripController::class, 'returnAdvance'])->whereNumber('trip');
        Route::get('/trips/{trip}/advances', [TripController::class, 'listAdvances'])->whereNumber('trip');
        Route::post('/trips/{trip}/advances', [TripController::class, 'storeAdvance'])->whereNumber('trip');
        Route::get('/trips/{trip}/loads', [TripLoadController::class, 'index'])->whereNumber('trip');
        Route::post('/trips/{trip}/loads', [TripLoadController::class, 'store'])->whereNumber('trip');
        Route::patch('/trips/{trip}/loads/{load}', [TripLoadController::class, 'update'])->whereNumber('trip')->whereNumber('load');
        Route::delete('/trips/{trip}/loads/{load}', [TripLoadController::class, 'destroy'])->whereNumber('trip')->whereNumber('load');
        Route::get('/trips/{trip}/stops', [TripStopController::class, 'index'])->whereNumber('trip');
        Route::post('/trips/{trip}/stops', [TripStopController::class, 'store'])->whereNumber('trip');
        Route::patch('/trips/{trip}/stops/{stop}', [TripStopController::class, 'update'])->whereNumber('trip')->whereNumber('stop');
        Route::delete('/trips/{trip}/stops/{stop}', [TripStopController::class, 'destroy'])->whereNumber('trip')->whereNumber('stop');
        Route::post('/trips/{trip}/stops/{stop}/progress', [TripStopController::class, 'progress'])->whereNumber('trip')->whereNumber('stop');
        Route::post('/trips/{trip}/stops/{stop}/evidence', [TripStopController::class, 'storeEvidence'])->whereNumber('trip')->whereNumber('stop');
        Route::get('/trips/{trip}/stops/{stop}/evidence/{attachment}', [TripStopController::class, 'downloadEvidence'])->whereNumber('trip')->whereNumber('stop')->whereNumber('attachment');
        Route::post('/freight/quote', [FreightQuoteController::class, 'quote']);
        Route::post('/driver-compensation/quote', [DriverCompensationController::class, 'quote']);
        Route::get('/driver-compensation/rates', [DriverCompensationController::class, 'indexRates']);
        Route::post('/driver-compensation/rates', [DriverCompensationController::class, 'storeRate']);
        Route::get('/trips/{trip}/compensation-entries', [DriverCompensationController::class, 'index'])->whereNumber('trip');
        Route::post('/trips/{trip}/compensation-entries', [DriverCompensationController::class, 'store'])->whereNumber('trip');

        Route::get('/diesel-entries', [DieselEntryController::class, 'index']);
        Route::post('/diesel-entries', [DieselEntryController::class, 'store']);
        Route::get('/diesel-entries/{dieselEntry}', [DieselEntryController::class, 'show'])->whereNumber('dieselEntry');
        Route::patch('/diesel-entries/{dieselEntry}', [DieselEntryController::class, 'update'])->whereNumber('dieselEntry');
        Route::delete('/diesel-entries/{dieselEntry}', [DieselEntryController::class, 'destroy'])->whereNumber('dieselEntry');
        Route::post('/diesel-entries/{dieselEntry}/verify', [DieselEntryController::class, 'verify'])->whereNumber('dieselEntry');

        Route::get('/trip-expenses', [TripExpenseController::class, 'index']);
        Route::post('/trip-expenses', [TripExpenseController::class, 'store']);
        Route::get('/trip-expenses/{tripExpense}', [TripExpenseController::class, 'show'])->whereNumber('tripExpense');
        Route::post('/trip-expenses/{tripExpense}/approve', [TripExpenseController::class, 'approve'])->whereNumber('tripExpense');
        Route::post('/trip-expenses/{tripExpense}/reject', [TripExpenseController::class, 'reject'])->whereNumber('tripExpense');
        Route::patch('/trip-expenses/{tripExpense}', [TripExpenseController::class, 'update'])->whereNumber('tripExpense');
        Route::delete('/trip-expenses/{tripExpense}', [TripExpenseController::class, 'destroy'])->whereNumber('tripExpense');

        Route::get('/vehicle-expenses', [VehicleExpenseController::class, 'index']);
        Route::post('/vehicle-expenses', [VehicleExpenseController::class, 'store']);
        Route::get('/vehicle-expenses/{vehicleExpense}', [VehicleExpenseController::class, 'show'])->whereNumber('vehicleExpense');
        Route::patch('/vehicle-expenses/{vehicleExpense}', [VehicleExpenseController::class, 'update'])->whereNumber('vehicleExpense');
        Route::delete('/vehicle-expenses/{vehicleExpense}', [VehicleExpenseController::class, 'destroy'])->whereNumber('vehicleExpense');

        Route::get('/vehicles/{vehicle}/odometer-logs', [OdometerLogController::class, 'index'])->whereNumber('vehicle');
        Route::post('/vehicles/{vehicle}/odometer-logs', [OdometerLogController::class, 'store'])->whereNumber('vehicle');
        Route::get('/vehicles/{vehicle}/fuel-mileage', [OdometerLogController::class, 'fuelMileage'])->whereNumber('vehicle');

        Route::get('/driver/compensation', [DriverPayController::class, 'mine']);
        Route::get('/drivers/{driver}/compensation', [DriverPayController::class, 'show'])->whereNumber('driver');
        Route::get('/driver/trips', [DriverOperationsController::class, 'trips']);
        Route::get('/driver/trips/{trip}', [TripController::class, 'show'])->whereNumber('trip');
        Route::post('/driver/trips/{trip}/start', [TripController::class, 'start'])->whereNumber('trip');
        Route::post('/driver/trips/{trip}/complete', [TripController::class, 'complete'])->whereNumber('trip');
        Route::get('/driver/diesel-entries', [DriverOperationsController::class, 'dieselEntries']);
        Route::post('/driver/diesel-entries', [DieselEntryController::class, 'store']);
        Route::get('/driver/trip-expenses', [DriverOperationsController::class, 'tripExpenses']);
        Route::post('/driver/trip-expenses', [TripExpenseController::class, 'store']);

        Route::post('/attachments', [AttachmentController::class, 'store']);

        // —— Phase 6: Company subscription (billing recovery always reachable) ——
        Route::get('/support/tickets', [SupportTicketController::class, 'tenantIndex']);
        Route::post('/support/tickets', [SupportTicketController::class, 'tenantStore']);
        Route::get('/support/tickets/{ticket}', [SupportTicketController::class, 'tenantShow'])->whereNumber('ticket');
        Route::post('/support/tickets/{ticket}/replies', [SupportTicketController::class, 'tenantReply'])->whereNumber('ticket');

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification');

        Route::prefix('subscription')->group(function (): void {
            Route::get('/plans', [CompanySubscriptionController::class, 'plans']);
            Route::get('/current', [CompanySubscriptionController::class, 'current']);
            Route::get('/entitlements', [CompanySubscriptionController::class, 'entitlements']);
            Route::get('/usage', [CompanySubscriptionController::class, 'usage']);
            Route::post('/trial', [CompanySubscriptionController::class, 'startTrial']);
            Route::post('/plan-change-requests', [CompanySubscriptionController::class, 'requestPlanChange']);
            Route::post('/checkout', [CompanySubscriptionController::class, 'checkout']);
            Route::get('/payments/{uuid}', [CompanySubscriptionController::class, 'paymentStatus']);
            Route::post('/renew', [CompanySubscriptionController::class, 'renew']);
            Route::get('/invoices', [CompanySubscriptionController::class, 'invoices']);
        });

        // —— Phase 6.1: GPS tracking (backend + mobile contracts) ——
        Route::middleware(['throttle:60,1', 'subscription:gps.tracking'])->prefix('gps')->group(function (): void {
            Route::get('/configuration', [GpsController::class, 'configuration']);
            Route::post('/consents', [GpsController::class, 'grantConsent']);
            Route::post('/consents/withdraw', [GpsController::class, 'withdrawConsent'])->withoutMiddleware('subscription:gps.tracking');
            Route::post('/sessions', [GpsController::class, 'startSession']);
            Route::get('/sessions/current', [GpsController::class, 'currentSession']);
            Route::post('/sessions/{session}/pause', [GpsController::class, 'pauseSession'])->whereNumber('session');
            Route::post('/sessions/{session}/resume', [GpsController::class, 'resumeSession'])->whereNumber('session');
            Route::post('/sessions/{session}/stop', [GpsController::class, 'stopSession'])->withoutMiddleware('subscription:gps.tracking')->whereNumber('session');
            Route::post('/locations/batch', [GpsController::class, 'ingestBatch'])->middleware('throttle:120,1');
            Route::get('/vehicles', [GpsController::class, 'vehicles']);
            Route::get('/vehicles/{vehicle}/latest', [GpsController::class, 'latest'])->whereNumber('vehicle');
            Route::get('/vehicles/{vehicle}/history', [GpsController::class, 'history'])->whereNumber('vehicle');
            Route::get('/trips/{trip}/route', [GpsController::class, 'tripRoute'])->whereNumber('trip');
            Route::post('/retention/purge', [GpsController::class, 'purge']);
        });

        // —— Phase 5: Offline synchronization ——
        Route::middleware('throttle:60,1')->prefix('sync')->group(function (): void {
            Route::post('/devices', [SyncController::class, 'registerDevice']);
            Route::delete('/devices/{device}', [SyncController::class, 'revokeDevice'])->whereNumber('device');
            Route::get('/bootstrap', [SyncController::class, 'bootstrap']);
            Route::get('/pull', [SyncController::class, 'pull']);
            Route::post('/push', [SyncController::class, 'push'])->middleware('throttle:30,1');
            Route::get('/operations/{uuid}', [SyncController::class, 'showOperation']);
            Route::get('/conflicts', [SyncController::class, 'conflicts']);
            Route::post('/conflicts/{conflict}/resolve', [SyncController::class, 'resolveConflict'])->whereNumber('conflict');
            Route::post('/attachments', [SyncController::class, 'uploadAttachment'])->middleware('throttle:20,1');
            Route::delete('/attachments/{clientUuid}', [SyncController::class, 'discardAttachment'])->whereUuid('clientUuid');
        });

        // —— Phase 4A: Accounting foundation ——
        Route::get('/accounting/accounts', [AccountController::class, 'index']);
        Route::post('/accounting/accounts', [AccountController::class, 'store']);
        Route::post('/accounting/accounts/seed', [AccountController::class, 'seed']);
        Route::get('/accounting/accounts/{account}', [AccountController::class, 'show'])->whereNumber('account');
        Route::patch('/accounting/accounts/{account}', [AccountController::class, 'update'])->whereNumber('account');
        Route::post('/accounting/accounts/{account}/cash-kind', [AccountController::class, 'classifyCash'])->whereNumber('account');
        Route::delete('/accounting/accounts/{account}', [AccountController::class, 'destroy'])->whereNumber('account');

        Route::get('/accounting/journal-entries', [JournalEntryController::class, 'index']);
        Route::get('/accounting/journal-entries/{journalEntry}', [JournalEntryController::class, 'show'])->whereNumber('journalEntry');
        Route::post('/accounting/journal-entries/{journalEntry}/reverse', [JournalEntryController::class, 'reverse'])->whereNumber('journalEntry');

        Route::get('/accounting/periods', [AccountingPeriodController::class, 'index']);
        Route::post('/accounting/periods/ensure', [AccountingPeriodController::class, 'ensure']);
        Route::post('/accounting/periods/{period}/lock', [AccountingPeriodController::class, 'lock'])->whereNumber('period');

        Route::get('/accounting/payment-accounts', [PaymentAccountController::class, 'index']);
        Route::post('/accounting/payment-accounts', [PaymentAccountController::class, 'store']);
        Route::patch('/accounting/payment-accounts/{paymentAccount}', [PaymentAccountController::class, 'update'])->whereNumber('paymentAccount');
        Route::get('/accounting/payment-accounts/{paymentAccount}/statement', [AccountingReportController::class, 'paymentAccountStatement'])
            ->whereNumber('paymentAccount');
        Route::post('/accounting/payment-account-transfers', [AccountingReportController::class, 'transfer']);
        Route::get('/accounting/payment-account-transfers/{clientUuid}', [AccountingReportController::class, 'showTransfer'])
            ->whereUuid('clientUuid');
        Route::post('/accounting/payment-account-transfers/{clientUuid}/cancel', [AccountingReportController::class, 'cancelTransfer'])
            ->whereUuid('clientUuid');

        Route::get('/accounting/reconciliation', [ReconciliationController::class, 'show']);

        // —— Phase 4B: Party / pump ledgers, receipts, payments, reports ——
        Route::post('/accounting/trip-loads/{tripLoad}/recognize', [FreightReceivableController::class, 'recognizeLoad'])
            ->whereNumber('tripLoad');
        Route::post('/accounting/trip-loads/{tripLoad}/attempt-automatic-recognition', [FreightReceivableController::class, 'attemptAutomatic'])
            ->whereNumber('tripLoad');

        Route::get('/accounting/parties/{party}/ledger', [PartyAccountingController::class, 'ledger'])->whereNumber('party');
        Route::get('/accounting/parties/{party}/outstanding', [PartyAccountingController::class, 'outstanding'])->whereNumber('party');
        Route::get('/accounting/parties/{party}/receivables', [PartyAccountingController::class, 'receivables'])->whereNumber('party');
        Route::get('/accounting/parties/{party}/opening-balance/preview', [PartyAccountingController::class, 'previewOpening'])->whereNumber('party');
        Route::post('/accounting/parties/{party}/opening-balance/post', [PartyAccountingController::class, 'postOpening'])->whereNumber('party');

        Route::get('/accounting/party-receipts', [PartyAccountingController::class, 'indexReceipts']);
        Route::post('/accounting/party-receipts/{clientUuid}/cancel', [PartyAccountingController::class, 'cancelByClientUuid'])->whereUuid('clientUuid');
        Route::post('/accounting/party-receipts', [PartyAccountingController::class, 'storeReceipt']);
        Route::get('/accounting/party-receipts/{partyReceipt}', [PartyAccountingController::class, 'showReceipt'])->where('partyReceipt', '[0-9]+|[0-9a-fA-F-]{36}');
        Route::post('/accounting/party-receipts/{partyReceipt}/allocate', [PartyAccountingController::class, 'allocateReceipt'])->whereNumber('partyReceipt');
        Route::post('/accounting/party-receipts/{partyReceipt}/reverse', [PartyAccountingController::class, 'reverseReceipt'])->whereNumber('partyReceipt');

        Route::get('/accounting/fuel-pumps/{fuelPump}/ledger', [PumpAccountingController::class, 'ledger'])->whereNumber('fuelPump');
        Route::get('/accounting/fuel-pumps/{fuelPump}/outstanding', [PumpAccountingController::class, 'outstanding'])->whereNumber('fuelPump');
        Route::get('/accounting/fuel-pumps/{fuelPump}/payables', [PumpAccountingController::class, 'payables'])->whereNumber('fuelPump');
        Route::get('/accounting/fuel-pumps/{fuelPump}/opening-balance/preview', [PumpAccountingController::class, 'previewOpening'])->whereNumber('fuelPump');
        Route::post('/accounting/fuel-pumps/{fuelPump}/opening-balance/post', [PumpAccountingController::class, 'postOpening'])->whereNumber('fuelPump');

        Route::get('/accounting/pump-payments', [PumpAccountingController::class, 'indexPayments']);
        Route::post('/accounting/pump-payments/{clientUuid}/cancel', [PumpAccountingController::class, 'cancelByClientUuid'])->whereUuid('clientUuid');
        Route::post('/accounting/pump-payments', [PumpAccountingController::class, 'storePayment']);
        Route::get('/accounting/pump-payments/{pumpPayment}', [PumpAccountingController::class, 'showPayment'])->where('pumpPayment', '[0-9]+|[0-9a-fA-F-]{36}');
        Route::post('/accounting/pump-payments/{pumpPayment}/allocate', [PumpAccountingController::class, 'allocatePayment'])->whereNumber('pumpPayment');
        Route::post('/accounting/pump-payments/{pumpPayment}/reverse', [PumpAccountingController::class, 'reversePayment'])->whereNumber('pumpPayment');
        Route::post('/accounting/diesel-entries/{dieselEntry}/post', [PumpAccountingController::class, 'postDiesel'])->whereNumber('dieselEntry');

        Route::get('/accounting/reports/receivables', [AccountingReportController::class, 'receivables']);
        Route::get('/accounting/reports/payables', [AccountingReportController::class, 'payables']);
        Route::get('/accounting/reports/receivable-ageing', [AccountingReportController::class, 'receivableAgeing']);
        Route::get('/accounting/reports/payable-ageing', [AccountingReportController::class, 'payableAgeing']);
        Route::get('/accounting/reports/unallocated', [AccountingReportController::class, 'unallocated']);

        // —— Phase 4C: Capital, partner current, vehicle acquisitions ——
        Route::get('/accounting/partner-capital-accounts', [PartnerCapitalController::class, 'indexAccounts']);
        Route::post('/accounting/partner-capital-accounts/ensure', [PartnerCapitalController::class, 'ensureAccount']);
        Route::get('/accounting/partner-capital-accounts/{partnerCapitalAccount}/statement', [PartnerCapitalController::class, 'statement'])
            ->whereNumber('partnerCapitalAccount');
        Route::post('/accounting/capital-transactions', [PartnerCapitalController::class, 'storeTransaction']);
        Route::post('/accounting/capital-transactions/{capitalTransaction}/reverse', [PartnerCapitalController::class, 'reverseTransaction'])
            ->whereNumber('capitalTransaction');

        Route::get('/accounting/partner-current-accounts', [PartnerCurrentController::class, 'indexAccounts']);
        Route::post('/accounting/partner-current-accounts/ensure', [PartnerCurrentController::class, 'ensureAccount']);
        Route::get('/accounting/partner-current-accounts/{partnerCurrentAccount}/statement', [PartnerCurrentController::class, 'statement'])
            ->whereNumber('partnerCurrentAccount');
        Route::post('/accounting/partner-current-transactions', [PartnerCurrentController::class, 'storeTransaction']);
        Route::post('/accounting/partner-current-transactions/{partnerCurrentTransaction}/reverse', [PartnerCurrentController::class, 'reverseTransaction'])
            ->whereNumber('partnerCurrentTransaction');

        Route::get('/accounting/vehicle-acquisitions', [VehicleAcquisitionController::class, 'index']);
        Route::post('/accounting/vehicle-acquisitions', [VehicleAcquisitionController::class, 'store']);
        Route::get('/accounting/vehicle-acquisitions/{vehicleAcquisition}', [VehicleAcquisitionController::class, 'show'])
            ->whereNumber('vehicleAcquisition');
        Route::post('/accounting/vehicle-acquisitions/{vehicleAcquisition}/attempt-capitalize', [VehicleAcquisitionController::class, 'attemptCapitalize'])
            ->whereNumber('vehicleAcquisition');
        Route::post('/accounting/vehicle-acquisitions/{vehicleAcquisition}/mark-pending-mapping', [VehicleAcquisitionController::class, 'markPendingMapping'])
            ->whereNumber('vehicleAcquisition');

        Route::get('/accounting/distribution-schemes', [DistributionController::class, 'indexSchemes']);
        Route::post('/accounting/distribution-schemes', [DistributionController::class, 'storeScheme']);
        Route::get('/accounting/distribution-schemes/{distributionScheme}', [DistributionController::class, 'showScheme'])
            ->whereNumber('distributionScheme');
        Route::post('/accounting/distribution-schemes/{distributionScheme}/versions', [DistributionController::class, 'newDraftVersion'])
            ->whereNumber('distributionScheme');
        Route::put('/accounting/distribution-scheme-versions/{distributionSchemeVersion}/stages', [DistributionController::class, 'replaceVersionStages'])
            ->whereNumber('distributionSchemeVersion');
        Route::get('/accounting/distribution-scheme-versions/{distributionSchemeVersion}/validate', [DistributionController::class, 'validateVersion'])
            ->whereNumber('distributionSchemeVersion');
        Route::post('/accounting/distribution-scheme-versions/{distributionSchemeVersion}/activate', [DistributionController::class, 'activateVersion'])
            ->whereNumber('distributionSchemeVersion');
        Route::get('/accounting/distribution-runs', [DistributionController::class, 'indexRuns']);
        Route::post('/accounting/distribution-runs/calculate', [DistributionController::class, 'calculateRun']);
        Route::get('/accounting/distribution-runs/{distributionRun}', [DistributionController::class, 'showRun'])
            ->whereNumber('distributionRun');
        Route::post('/accounting/distribution-runs/{distributionRun}/lock-snapshot', [DistributionController::class, 'lockRun'])
            ->whereNumber('distributionRun');
        Route::post('/accounting/distribution-runs/{distributionRun}/attempt-post', [DistributionController::class, 'attemptPost'])
            ->whereNumber('distributionRun');

        Route::get('/accounting/vehicle-loans', [Phase4EController::class, 'indexLoans']);
        Route::post('/accounting/vehicle-loans', [Phase4EController::class, 'storeLoan']);
        Route::get('/accounting/vehicle-loans/{vehicleLoan}', [Phase4EController::class, 'showLoan'])->whereNumber('vehicleLoan');
        Route::post('/accounting/vehicle-loans/{vehicleLoan}/disburse', [Phase4EController::class, 'disburseLoan'])->whereNumber('vehicleLoan');
        Route::post('/accounting/vehicle-loans/{vehicleLoan}/payments', [Phase4EController::class, 'payLoanEmi'])->whereNumber('vehicleLoan');

        Route::get('/accounting/fastag-accounts', [Phase4EController::class, 'indexFastag']);
        Route::post('/accounting/fastag-accounts', [Phase4EController::class, 'storeFastag']);
        Route::patch('/accounting/fastag-accounts/{fastagAccount}', [Phase4EController::class, 'updateFastag'])->whereNumber('fastagAccount');
        Route::get('/accounting/fastag-accounts/{fastagAccount}/statement', [Phase4EController::class, 'fastagStatement'])->whereNumber('fastagAccount');
        Route::post('/accounting/fastag-accounts/{fastagAccount}/recharges', [Phase4EController::class, 'fastagRecharge'])->whereNumber('fastagAccount');
        Route::get('/accounting/fastag-accounts/{fastagAccount}/recharges/{clientUuid}', [Phase4EController::class, 'showRecharge'])->whereNumber('fastagAccount')->whereUuid('clientUuid');
        Route::post('/accounting/fastag-accounts/{fastagAccount}/recharges/{clientUuid}/cancel', [Phase4EController::class, 'cancelRecharge'])->whereNumber('fastagAccount')->whereUuid('clientUuid');
        Route::post('/accounting/fastag-accounts/{fastagAccount}/toll-transactions', [Phase4EController::class, 'fastagToll'])->whereNumber('fastagAccount');
        Route::post('/accounting/fastag-accounts/{fastagAccount}/aggregate-tolls', [Phase4EController::class, 'fastagAggregateToll'])->whereNumber('fastagAccount');
        Route::post('/accounting/fastag-accounts/{fastagAccount}/refunds', [Phase4EController::class, 'fastagRefund'])->whereNumber('fastagAccount');
        Route::get('/accounting/fastag-accounts/{fastagAccount}/vehicle-mappings', [FastagIntegrationController::class, 'listMappings'])->whereNumber('fastagAccount');

        Route::get('/accounting/fastag/vehicle-toll-report', [FastagReconciliationController::class, 'vehicleTolls']);
        Route::get('/accounting/fastag/providers', [FastagIntegrationController::class, 'providers']);
        Route::get('/accounting/fastag/reconciliation-contract', [FastagIntegrationController::class, 'reconciliationContract']);
        Route::get('/accounting/fastag/connections', [FastagIntegrationController::class, 'indexConnections']);
        Route::post('/accounting/fastag/connections', [FastagIntegrationController::class, 'storeConnection']);
        Route::post('/accounting/fastag/connections/{connection}/verify', [FastagIntegrationController::class, 'verifyConnection'])->whereNumber('connection');
        Route::post('/accounting/fastag/connections/{connection}/disconnect', [FastagIntegrationController::class, 'disconnectConnection'])->whereNumber('connection');
        Route::get('/accounting/fastag/connections/{connection}/capabilities', [FastagIntegrationController::class, 'capabilities'])->whereNumber('connection');
        Route::get('/accounting/fastag/connections/{connection}/discover-accounts', [FastagIntegrationController::class, 'discoverAccounts'])->whereNumber('connection');
        Route::post('/accounting/fastag/connections/{connection}/retrieve-transactions', [FastagIntegrationController::class, 'retrieveTransactions'])->whereNumber('connection');
        Route::post('/accounting/fastag/vehicle-mappings', [FastagIntegrationController::class, 'storeMapping']);

        Route::get('/accounting/fastag/statement-mapping-profiles', [FastagStatementController::class, 'mappingProfiles']);
        Route::get('/accounting/fastag/statement-imports', [FastagStatementController::class, 'index']);
        Route::post('/accounting/fastag/statement-imports', [FastagStatementController::class, 'store']);
        Route::get('/accounting/fastag/statement-imports/{statementImport}', [FastagStatementController::class, 'show'])->whereNumber('statementImport');
        Route::post('/accounting/fastag/statement-imports/{statementImport}/preview', [FastagStatementController::class, 'preview'])->whereNumber('statementImport');
        Route::post('/accounting/fastag/statement-imports/{statementImport}/validate', [FastagStatementController::class, 'validateImport'])->whereNumber('statementImport');

        Route::post('/accounting/fastag/connections/{connection}/sync', [FastagReconciliationController::class, 'sync'])->whereNumber('connection');
        Route::get('/accounting/fastag/sync-runs', [FastagReconciliationController::class, 'syncRuns']);
        Route::get('/accounting/fastag/reconciliation', [FastagReconciliationController::class, 'index']);
        Route::post('/accounting/fastag/reconciliation/suggest-individual/{staged}', [FastagReconciliationController::class, 'suggestIndividual'])->whereNumber('staged');
        Route::post('/accounting/fastag/reconciliation/allocate-aggregate', [FastagReconciliationController::class, 'allocateAggregate']);
        Route::post('/accounting/fastag/reconciliation/{reconciliation}/review', [FastagReconciliationController::class, 'review'])->whereNumber('reconciliation');
        Route::post('/accounting/fastag/reconciliation/{reconciliation}/approve', [FastagReconciliationController::class, 'approve'])->whereNumber('reconciliation');
        Route::get('/accounting/fastag-accounts/{fastagAccount}/balance-reconciliation', [FastagReconciliationController::class, 'balance'])->whereNumber('fastagAccount');
        Route::get('/accounting/fastag-accounts/{fastagAccount}/balance-checks', [FastagReconciliationController::class, 'balanceChecks'])->whereNumber('fastagAccount');
        Route::post('/accounting/fastag-accounts/{fastagAccount}/balance-checks', [FastagReconciliationController::class, 'storeBalanceCheck'])->whereNumber('fastagAccount');

        Route::get('/accounting/drivers/{driver}/salary-history', [Phase4EController::class, 'salaryHistory'])->whereNumber('driver');
        Route::post('/accounting/drivers/{driver}/salary-history', [Phase4EController::class, 'storeSalaryHistory'])->whereNumber('driver');
        Route::post('/accounting/driver-salary-records', [Phase4EController::class, 'accrueSalary']);
        Route::post('/accounting/drivers/{driver}/salary-advances', [Phase4EController::class, 'storeSalaryAdvance'])->whereNumber('driver');
        Route::post('/accounting/driver-salary-advances/{driverSalaryAdvance}/allocate', [Phase4EController::class, 'allocateSalaryAdvance'])->whereNumber('driverSalaryAdvance');
        Route::post('/accounting/driver-salary-records/{driverSalaryRecord}/payments', [Phase4EController::class, 'paySalary'])->whereNumber('driverSalaryRecord');

        Route::post('/accounting/driver-compensation-entries/{compensationEntry}/accrue', [Phase4EController::class, 'accrueCompensation'])->whereNumber('compensationEntry');
        Route::post('/accounting/driver-compensation-entries/{compensationEntry}/payments', [Phase4EController::class, 'payCompensation'])->whereNumber('compensationEntry');

        Route::post('/accounting/trip-advances/{tripAdvance}/post', [Phase4EController::class, 'postAdvance'])->whereNumber('tripAdvance');
        Route::post('/submissions/{key}/cancel', [Phase4EController::class, 'cancelSubmission'])->whereUuid('key');
        Route::post('/accounting/trips/{trip}/advance-settlements/post', [Phase4EController::class, 'postAdvanceSettlement'])->whereNumber('trip');
        Route::post('/accounting/driver-advance-settlements/{driverAdvanceSettlement}/reverse', [Phase4EController::class, 'reverseSettlement'])->whereNumber('driverAdvanceSettlement');
        Route::post('/accounting/loan-payments/{loanPayment}/classify', [Phase4EController::class, 'classifyLoanPayment'])->whereNumber('loanPayment');
        Route::post('/accounting/driver-advance-settlements/{driverAdvanceSettlement}/reimbursement-payments', [Phase4EController::class, 'payReimbursement'])
            ->whereNumber('driverAdvanceSettlement');

        Route::post('/accounting/vehicle-fixed-expenses', [Phase4EController::class, 'storeFixedExpense']);
        Route::get('/accounting/vehicle-fixed-expenses', [Phase4G1Controller::class, 'indexFixedExpenses']);
        Route::post('/accounting/vehicle-fixed-expenses/enter', [Phase4G1Controller::class, 'enterFixedExpense']);
        Route::post('/accounting/vehicle-fixed-expenses/{vehicleFixedExpense}/post', [Phase4G1Controller::class, 'postFixedExpense'])
            ->whereNumber('vehicleFixedExpense');

        Route::get('/accounting/cash-credit-facilities', [Phase4G1Controller::class, 'indexCashCredit']);
        Route::post('/accounting/cash-credit-facilities', [Phase4G1Controller::class, 'storeCashCredit']);
        Route::get('/accounting/cash-credit-facilities/{cashCreditFacility}', [Phase4G1Controller::class, 'showCashCredit'])
            ->whereNumber('cashCreditFacility');
        Route::post('/accounting/cash-credit-facilities/{cashCreditFacility}/drawdowns', [Phase4G1Controller::class, 'drawdown'])
            ->whereNumber('cashCreditFacility');
        Route::post('/accounting/cash-credit-facilities/{cashCreditFacility}/principal-repayments', [Phase4G1Controller::class, 'repayPrincipal'])
            ->whereNumber('cashCreditFacility');
        Route::post('/accounting/cash-credit-facilities/{cashCreditFacility}/interest-charges', [Phase4G1Controller::class, 'postInterest'])
            ->whereNumber('cashCreditFacility');

        Route::post('/accounting/online-toll-payments', [Phase4G1Controller::class, 'storeOnlineToll']);

        Route::get('/accounting/reports/financial-readiness', [Phase4EController::class, 'financialReadiness']);
        Route::get('/accounting/drivers/{driver}/financial-ledger', [Phase4EController::class, 'driverLedger'])->whereNumber('driver');

        // —— Phase 4F: reports, monthly closing, exports ——
        Route::get('/reports/tables/{type}', [Phase4FReportController::class, 'table']);
        Route::get('/reports/monthly-vehicle-profit', [Phase4FReportController::class, 'monthlyVehicleProfit']);
        Route::get('/reports/monthly-group-profit', [Phase4FReportController::class, 'monthlyGroupProfit']);
        Route::get('/reports/monthly-company-profit', [Phase4FReportController::class, 'monthlyCompanyProfit']);
        Route::get('/reports/annual-profit', [Phase4FReportController::class, 'annualProfit']);
        Route::get('/reports/annual-distribution', [Phase4FReportController::class, 'annualDistribution']);
        Route::get('/reports/cash-flow', [Phase4FReportController::class, 'cashFlow']);
        Route::get('/reports/trial-balance', [Phase4FReportController::class, 'trialBalance']);
        Route::get('/reports/balance-sheet', [Phase4FReportController::class, 'balanceSheet']);
        Route::get('/reports/monthly-readiness', [Phase4FReportController::class, 'monthlyReadiness']);

        Route::get('/monthly-closings', [Phase4FReportController::class, 'indexClosings']);
        Route::post('/monthly-closings', [Phase4FReportController::class, 'storeClosing']);
        Route::get('/monthly-closings/{monthlyClosing}', [Phase4FReportController::class, 'showClosing'])->whereNumber('monthlyClosing');
        Route::post('/monthly-closings/{monthlyClosing}/validate', [Phase4FReportController::class, 'validateClosing'])->whereNumber('monthlyClosing');
        Route::post('/monthly-closings/{monthlyClosing}/calculate', [Phase4FReportController::class, 'calculateClosing'])->whereNumber('monthlyClosing');
        Route::post('/monthly-closings/{monthlyClosing}/review', [Phase4FReportController::class, 'reviewClosing'])->whereNumber('monthlyClosing');
        Route::post('/monthly-closings/{monthlyClosing}/finalize', [Phase4FReportController::class, 'finalizeClosing'])->whereNumber('monthlyClosing');

        Route::get('/report-exports', [Phase4FReportController::class, 'indexExports']);
        Route::post('/report-exports', [Phase4FReportController::class, 'storeExport']);
        Route::get('/report-exports/{reportExport}', [Phase4FReportController::class, 'showExport'])->whereNumber('reportExport');
        Route::get('/report-exports/{reportExport}/download', [Phase4FReportController::class, 'downloadExport'])->whereNumber('reportExport');

        // —— Phase 4G: Excel import staging (no financial journal apply) ——
        Route::get('/import-batches', [ExcelImportController::class, 'index']);
        Route::post('/import-batches', [ExcelImportController::class, 'store']);
        Route::get('/import-batches/{importBatch}', [ExcelImportController::class, 'show'])->whereNumber('importBatch');
        Route::post('/import-batches/{importBatch}/validate', [ExcelImportController::class, 'validateBatch'])->whereNumber('importBatch');
        Route::post('/import-batches/{importBatch}/preview', [ExcelImportController::class, 'preview'])->whereNumber('importBatch');
        Route::post('/import-batches/{importBatch}/mappings', [ExcelImportController::class, 'storeMapping'])->whereNumber('importBatch');
        Route::post('/import-batches/{importBatch}/approve', [ExcelImportController::class, 'approve'])->whereNumber('importBatch');
        Route::post('/import-batches/{importBatch}/commit-operational', [ExcelImportController::class, 'commitOperational'])->whereNumber('importBatch');
        Route::post('/import-batches/{importBatch}/attempt-apply', [ExcelImportController::class, 'attemptApply'])->whereNumber('importBatch');
    });

    Route::prefix('platform')
        ->middleware(array_merge($platformSessionStack, ['auth:sanctum', 'account.active', 'platform', 'platform.mfa', 'platform.role']))
        ->group(function (): void {
            Route::get('/companies', [PlatformCompanyController::class, 'index']);
            Route::post('/companies', [PlatformCompanyController::class, 'store']);
            Route::get('/companies/{company}', [PlatformCompanyController::class, 'show']);
            Route::patch('/companies/{company}', [PlatformCompanyController::class, 'update']);
            Route::post('/companies/{company}/activate', [PlatformCompanyController::class, 'activate']);
            Route::post('/companies/{company}/suspend', [PlatformCompanyController::class, 'suspend']);
            Route::post('/companies/{company}/reactivate', [PlatformCompanyController::class, 'reactivate']);

            Route::get('/audit-events', [AuditEventController::class, 'index']);
            Route::get('/audit-events/{auditEvent}', [AuditEventController::class, 'show'])->whereNumber('auditEvent');
            Route::get('/dashboard', [PlatformAnalyticsController::class, 'dashboard']);
            Route::get('/reports', [PlatformAnalyticsController::class, 'reports']);
            Route::get('/reports/export', [PlatformAnalyticsController::class, 'export']);
            Route::get('/company-status-counts', [PlatformAnalyticsController::class, 'companyStatusCounts']);

            // Phase 6 SaaS management
            Route::get('/saas/subscriptions', [PlatformAnalyticsController::class, 'subscriptions']);
            Route::get('/saas/company-summaries', [PlatformAnalyticsController::class, 'companySummaries']);
            Route::get('/notifications', [PlatformNotificationController::class, 'index']);
            Route::get('/notifications/unread-count', [PlatformNotificationController::class, 'unread']);
            Route::post('/notifications/read-all', [PlatformNotificationController::class, 'readAll']);
            Route::post('/notifications/{notification}/read', [PlatformNotificationController::class, 'read'])->whereNumber('notification');
            Route::get('/support/tickets', [SupportTicketController::class, 'index']);
            Route::post('/support/tickets', [SupportTicketController::class, 'store']);
            Route::get('/support/tickets/{ticket}', [SupportTicketController::class, 'show'])->whereNumber('ticket');
            Route::patch('/support/tickets/{ticket}', [SupportTicketController::class, 'update'])->whereNumber('ticket');
            Route::post('/support/tickets/{ticket}/replies', [SupportTicketController::class, 'reply'])->whereNumber('ticket');
            Route::get('/settings', [PlatformSettingsController::class, 'show']);
            Route::put('/settings', [PlatformSettingsController::class, 'update']);
            Route::get('/saas/features', [SaasPlatformController::class, 'features']);
            Route::post('/saas/features', [SaasPlatformController::class, 'upsertFeature']);
            Route::get('/saas/plans', [SaasPlatformController::class, 'plans']);
            Route::post('/saas/plans', [SaasPlatformController::class, 'storePlan']);
            Route::patch('/saas/plans/{plan}', [SaasPlatformController::class, 'updatePlan'])->whereNumber('plan');
            Route::post('/saas/plans/{plan}/versions', [SaasPlatformController::class, 'storePlanVersion'])->whereNumber('plan');
            Route::get('/saas/companies/{company}/subscription', [SaasPlatformController::class, 'companySubscription'])->whereNumber('company');
            Route::get('/saas/companies/{company}/usage', [SaasPlatformController::class, 'companyUsage'])->whereNumber('company');
            Route::post('/saas/companies/{company}/enable-enforcement', [SaasPlatformController::class, 'enableEnforcement'])->whereNumber('company');
            Route::get('/saas/companies/{company}/billing', [SaasPlatformController::class, 'billingHistory'])->whereNumber('company');
            Route::get('/saas/invoices', [PlatformBillingController::class, 'invoices']);
            Route::get('/saas/invoices/{invoice}/pdf', [PlatformBillingController::class, 'pdf'])->whereNumber('invoice');
            Route::get('/saas/payments', [PlatformBillingController::class, 'payments']);
            Route::get('/saas/companies/{company}/subscription-events', [SaasPlatformController::class, 'auditHistory'])->whereNumber('company');
            Route::post('/saas/companies/{company}/trial', [SaasPlatformController::class, 'startTrial'])->whereNumber('company');
            Route::get('/saas/companies/{company}/complimentary', [ComplimentaryAccessController::class, 'show'])->whereNumber('company');
            Route::post('/saas/companies/{company}/complimentary', [ComplimentaryAccessController::class, 'grant'])->whereNumber('company');
            Route::patch('/saas/companies/{company}/complimentary', [ComplimentaryAccessController::class, 'update'])->whereNumber('company');
            Route::post('/saas/companies/{company}/complimentary/extend', [ComplimentaryAccessController::class, 'extend'])->whereNumber('company');
            Route::post('/saas/companies/{company}/complimentary/revoke', [ComplimentaryAccessController::class, 'revoke'])->whereNumber('company');
            Route::post('/saas/companies/{company}/complimentary/convert-to-paid', [ComplimentaryAccessController::class, 'convertToPaid'])->whereNumber('company');
            Route::post('/saas/companies/{company}/assign', [SaasPlatformController::class, 'assign'])->whereNumber('company');
            Route::post('/saas/companies/{company}/plan-change-requests', [SaasPlatformController::class, 'requestPlanChange'])->whereNumber('company');
            Route::post('/saas/subscriptions/{subscription}/cancel', [SaasPlatformController::class, 'cancel'])->whereNumber('subscription');
            Route::post('/saas/subscriptions/{subscription}/renew', [SaasPlatformController::class, 'renew'])->whereNumber('subscription');
            Route::post('/saas/subscriptions/{subscription}/invoices', [SaasPlatformController::class, 'issueInvoice'])->whereNumber('subscription');
            Route::post('/saas/invoices/{invoice}/manual-payment', [SaasPlatformController::class, 'recordManualPayment'])->whereNumber('invoice');
            Route::post('/saas/subscriptions/{subscription}/extend-trial', [SaasPlatformController::class, 'extendTrial'])->whereNumber('subscription');
            Route::post('/saas/subscriptions/{subscription}/suspend', [SaasPlatformController::class, 'suspend'])->whereNumber('subscription');
            Route::post('/saas/subscriptions/{subscription}/reactivate', [SaasPlatformController::class, 'reactivate'])->whereNumber('subscription');
            Route::post('/saas/plan-change-requests/{changeRequest}/apply', [SaasPlatformController::class, 'applyPlanChange'])->whereNumber('changeRequest');
            Route::post('/saas/companies/{company}/plan-change-requests/{changeRequest}/apply', [SaasPlatformController::class, 'applyCompanyPlanChange'])->whereNumber(['company', 'changeRequest']);

            Route::middleware('platform.super')->group(function (): void {
                // Sign-in recovery for a company's mobile users (UAT-021).
                Route::get('/companies/{company}/members', [MemberAccessController::class, 'index']);
                Route::get('/companies/{company}/members/{membership}', [MemberAccessController::class, 'show'])->whereNumber('membership');
                Route::middleware('throttle:10,1,platform-member-access')->group(function (): void {
                    Route::post('/companies/{company}/members/{membership}/temporary-pin', [MemberAccessController::class, 'temporaryPin'])->whereNumber('membership');
                    Route::post('/companies/{company}/members/{membership}/login', [MemberAccessController::class, 'login'])->whereNumber('membership');
                    Route::post('/companies/{company}/members/{membership}/sessions/revoke', [MemberAccessController::class, 'revokeSessions'])->whereNumber('membership');
                });
                Route::get('/users', [PlatformUserController::class, 'index']);
                Route::post('/users/{user}/deactivate', [PlatformUserController::class, 'deactivate'])->whereNumber('user');
                Route::post('/users/{user}/activate', [PlatformUserController::class, 'activate'])->whereNumber('user');
                Route::post('/users/{user}/sessions/revoke', [PlatformUserController::class, 'revokeSessions'])->whereNumber('user');
                Route::post('/users/{user}/sessions/{sessionKey}/revoke', [PlatformUserController::class, 'revokeSession'])
                    ->whereNumber('user')->where('sessionKey', '[a-f0-9]{64}');
                Route::get('/sessions', [PlatformUserController::class, 'sessions']);
                Route::get('/roles', [PlatformUserController::class, 'roles']);
                Route::patch('/users/{user}/role', [PlatformUserController::class, 'changeRole'])->whereNumber('user');
                Route::post('/users/{user}/mfa/reset', [PlatformUserController::class, 'resetMfa'])
                    ->whereNumber('user')->middleware('throttle:5,1,platform-stepup');

                Route::get('/invitations', [PlatformInvitationController::class, 'index']);
                Route::post('/invitations', [PlatformInvitationController::class, 'store'])->middleware('throttle:20,1,platform-invite-send');
                Route::post('/invitations/{invitation}/resend', [PlatformInvitationController::class, 'resend'])
                    ->whereNumber('invitation')->middleware('throttle:20,1,platform-invite-send');
                Route::post('/invitations/{invitation}/revoke', [PlatformInvitationController::class, 'revoke'])->whereNumber('invitation');
            });
        });

    // Test/provider payment webhook (signature required; no live charges)
    Route::post('/saas/payment-webhooks/test', PaymentWebhookController::class)
        ->middleware('throttle:60,1');
});
