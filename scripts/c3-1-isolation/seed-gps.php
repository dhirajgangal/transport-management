<?php

declare(strict_types=1);

/* Synthetic fleet for mobile offline and GPS checks. Refuses a database that already holds users. */

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\DriverAssignmentService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Services\TripLifecycleService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/guard.php';

$app = c31_app();
$app->make(Kernel::class)->bootstrap();
c31_require_verified($app);

if (User::query()->exists()) {
    c31_fail('the disposable database is already seeded');
}
$password = Hash::make(c31_env('C31_PASSWORD'));
$person = fn (string $name, string $email) => User::factory()->create(['name' => $name, 'email' => $email, 'password' => $password]);
$admin = User::factory()->platformAdmin()->create(['password' => $password, 'platform_role' => PlatformRole::SuperAdmin]);
app(FeatureCatalogService::class)->seedDefaults();
$plan = app(PlanService::class)->createPlan(['code' => 'QA_GPS', 'name' => 'QA GPS', 'version' => [
    'price_monthly' => '999.00', 'price_yearly' => '9990.00', 'trial_enabled' => true, 'trial_days' => 14, 'currency' => 'INR',
    'limit_vehicles' => 10, 'limit_drivers' => 10, 'limit_users' => 15, 'limit_storage_bytes' => 100_000_000,
    'feature_codes' => ['vehicles.manage', 'drivers.manage', 'trips.manage', 'accounting.core', 'mileage.trip', 'gps.tracking', 'sync.offline', 'diesel.manage', 'expenses.manage'],
]], $admin);

$owner = $person('QA Owner', 'qa.owner@transportpro.test');
$driverUser = $person('QA Driver', 'qa.driver@transportpro.test');
$tenant = app(TenantContext::class);
foreach (['QA Road Lines', 'QA Second Company'] as $index => $name) {
    $tenant->clear();
    $company = Company::factory()->create(['name' => $name, 'code' => 'QA'.($index + 1)]);
    $members = [[$owner, TenantRole::Owner]];
    if ($index === 0) {
        $members[] = [$driverUser, TenantRole::Driver];
    }
    foreach ($members as [$user, $role]) {
        CompanyMembership::factory()->create(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role]);
    }
    app(SubscriptionLifecycleService::class)->startTrial($company->id, $plan->id, $owner);
    $tenant->set($company->id, null, TenantRole::Owner->value);
    ExpenseCategory::factory()->create(['company_id' => $company->id, 'name' => 'QA Food']);
    $vehicle = Vehicle::factory()->create(['company_id' => $company->id, 'registration_number' => 'GJ01QA000'.($index + 1), 'opening_odometer' => '1000.0', 'current_odometer' => '1000.0']);
    if ($index === 0) {
        $driver = Driver::factory()->create(['company_id' => $company->id, 'user_id' => $driverUser->id, 'name' => 'QA Driver', 'mobile' => $driverUser->mobile]);
        app(DriverAssignmentService::class)->assign($vehicle, $driver, $owner);
        $trips = app(TripLifecycleService::class);
        $data = ['vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'planned_start_date' => now()->toDateString()];
        $trips->start($trips->create($data, $owner, $company->id), $owner);
        $trips->create($data, $owner, $company->id);
    }
}
echo 'seeded'.PHP_EOL;
