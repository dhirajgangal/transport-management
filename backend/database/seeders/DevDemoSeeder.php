<?php

namespace Database\Seeders;

use App\Domain\Accounting\Services\CashCreditFacilityService;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Accounting\Services\VehicleLoanService;
use App\Domain\Fleet\Enums\VehicleDocumentType;
use App\Domain\Fleet\Models\VehicleDocument;
use App\Domain\Fleet\Services\ExpenseCategorySeederService;
use App\Domain\Fuel\Services\FuelPumpRateService;
use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Models\SaasPlanVersion;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Enums\TripStatus;
use App\Models\User;
use Database\Factories\DieselEntryFactory;
use Database\Factories\DriverFactory;
use Database\Factories\FuelPumpFactory;
use Database\Factories\LocationFactory;
use Database\Factories\MaterialFactory;
use Database\Factories\PartnerFactory;
use Database\Factories\PartyFactory;
use Database\Factories\RouteFactory;
use Database\Factories\TripAdvanceFactory;
use Database\Factories\TripExpenseFactory;
use Database\Factories\TripFactory;
use Database\Factories\TripLoadFactory;
use Database\Factories\VehicleFactory;
use Database\Factories\VehicleTypeFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Insert-only local demo on transportpro. Existing rows, including the Super Admin, are never updated.
 */
class DevDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DevDemoSeeder may only run in the local environment.');
        }
        if (DB::connection()->getDatabaseName() !== 'transportpro') {
            throw new RuntimeException('DevDemoSeeder refuses any database other than transportpro.');
        }

        $password = (string) config('transport.demo_seed_password');
        if ($password === '') {
            throw new RuntimeException('DEMO_SEED_PASSWORD is empty.');
        }

        $this->support($password);

        $existing = Company::query()->where('code', 'DEV_DEMO')->first();
        if ($existing !== null) {
            $owner = User::query()->where('email', 'demo.owner@transportpro.local')->first();
            if ($owner !== null && ! SaasSubscription::withoutGlobalScopes()->where('company_id', $existing->id)->where('status', SubscriptionStatus::Active)->exists()) {
                $this->activateSubscription($existing, $owner);
                $this->command?->info('DEV_DEMO subscription created');
            }
            $this->command?->info('DEV_DEMO already present');

            return;
        }

        $emails = [
            'demo.owner@transportpro.local',
            'demo.staff@transportpro.local',
            'demo.driver@transportpro.local',
        ];
        if (User::query()->whereIn('email', $emails)->orWhereIn('mobile', ['9000003101', '9000003102', '9000003103'])->exists()) {
            throw new RuntimeException('A demo login already exists. Refusing to overwrite it.');
        }

        $company = Company::query()->create([
            'code' => 'DEV_DEMO',
            'name' => 'Demo Haulage',
            'status' => CompanyStatus::Active,
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'city' => 'Ahmedabad',
        ]);

        $owner = $this->member($company, 'demo.owner@transportpro.local', '9000003101', 'Demo Owner', TenantRole::Owner, $password);
        $this->member($company, 'demo.staff@transportpro.local', '9000003102', 'Demo Staff', TenantRole::OfficeStaff, $password);
        $this->member($company, 'demo.driver@transportpro.local', '9000003103', 'Demo Driver', TenantRole::Driver, $password);

        app(TenantContext::class)->set($company->id, null, TenantRole::Owner->value);
        app(ExpenseCategorySeederService::class)->seedDefaultsForCompany($company->id);
        app(ChartOfAccountsSeeder::class)->seedForCompany($company->id, $owner);

        $types = VehicleTypeFactory::new()->count(2)->create(['company_id' => $company->id]);
        $vehicles = VehicleFactory::new()->count(5)->create([
            'company_id' => $company->id,
            'vehicle_type_id' => $types[0]->id,
        ]);
        $drivers = DriverFactory::new()->count(6)->create(['company_id' => $company->id]);
        $parties = PartyFactory::new()->count(5)->create(['company_id' => $company->id]);
        $pumps = FuelPumpFactory::new()->count(3)->create(['company_id' => $company->id]);
        PartnerFactory::new()->count(3)->create(['company_id' => $company->id]);
        $locations = LocationFactory::new()->count(3)->create(['company_id' => $company->id]);
        RouteFactory::new()->create([
            'company_id' => $company->id,
            'name' => 'Ahmedabad to Rajkot',
            'origin_location_id' => $locations[0]->id,
            'destination_location_id' => $locations[1]->id,
        ]);
        MaterialFactory::new()->count(2)->create(['company_id' => $company->id]);

        $rateService = app(FuelPumpRateService::class);
        foreach ($pumps as $index => $pump) {
            $rateService->addRate($pump, $index === 0 ? '92.50' : '91.00', now()->subDays($index + 1), $owner, 'Demo rate');
        }

        $statuses = [
            TripStatus::Draft,
            TripStatus::Assigned,
            TripStatus::InProgress,
            TripStatus::Completed,
            TripStatus::Verified,
            TripStatus::Cancelled,
            TripStatus::Draft,
            TripStatus::Assigned,
            TripStatus::Completed,
            TripStatus::Draft,
        ];
        foreach ($statuses as $index => $status) {
            $trip = TripFactory::new()->create([
                'company_id' => $company->id,
                'trip_number' => 'DEV-T'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'status' => $status,
                'vehicle_id' => $vehicles[$index % $vehicles->count()]->id,
                'driver_id' => $drivers[$index % $drivers->count()]->id,
                'freight_amount' => '2500.00',
            ]);
            TripLoadFactory::new()->create([
                'trip_id' => $trip->id,
                'company_id' => $company->id,
                'sequence' => 1,
                'party_id' => $parties[$index % $parties->count()]->id,
                'origin_name_snapshot' => 'Ahmedabad',
                'destination_name_snapshot' => 'Rajkot',
                'freight_amount' => '1500.00',
            ]);
            if ($index === 2) {
                TripLoadFactory::new()->create([
                    'trip_id' => $trip->id,
                    'company_id' => $company->id,
                    'sequence' => 2,
                    'party_id' => $parties[1]->id,
                    'origin_name_snapshot' => 'Rajkot',
                    'destination_name_snapshot' => 'Ahmedabad',
                    'freight_amount' => '1000.00',
                ]);
            }
        }

        DieselEntryFactory::new()->count(3)->create([
            'company_id' => $company->id,
            'vehicle_id' => $vehicles[1]->id,
            'fuel_pump_id' => $pumps[0]->id,
        ]);
        $categoryId = DB::table('expense_categories')->where('company_id', $company->id)->value('id');
        $tripId = DB::table('trips')->where('company_id', $company->id)->value('id');
        if ($categoryId && $tripId) {
            TripExpenseFactory::new()->count(2)->create([
                'company_id' => $company->id,
                'trip_id' => $tripId,
                'expense_category_id' => $categoryId,
            ]);
            TripAdvanceFactory::new()->count(2)->create([
                'company_id' => $company->id,
                'trip_id' => $tripId,
            ]);
        }

        app(FastagAccountService::class)->createAccount([
            'company_id' => $company->id,
            'name' => 'Demo shared wallet',
            'wallet_scope' => 'shared',
            'provider_name' => 'Manual',
            'opening_balance_known' => true,
            'opening_balance' => '1500.00',
            'opening_balance_date' => now()->toDateString(),
        ], $owner);

        app(VehicleLoanService::class)->createLoan([
            'company_id' => $company->id,
            'vehicle_id' => $vehicles[0]->id,
            'lender_name' => 'Demo Bank',
            'original_principal' => '100000.00',
            'opening_outstanding_principal' => '100000.00',
            'start_date' => now()->toDateString(),
            'terms_complete' => false,
        ], $owner);

        app(CashCreditFacilityService::class)->create([
            'company_id' => $company->id,
            'name' => 'Demo cash credit',
            'lender_name' => 'Demo Bank',
            'credit_limit' => '50000.00',
            'opening_utilized_balance' => '0.00',
        ], $owner);

        $glId = DB::table('accounts')->where('company_id', $company->id)->where('code', '1010')->value('id');
        if ($glId && ! DB::table('payment_accounts')->where('company_id', $company->id)->where('name', 'Demo bank')->exists()) {
            DB::table('payment_accounts')->insert([
                'company_id' => $company->id,
                'uuid' => (string) Str::uuid(),
                'name' => 'Demo bank',
                'account_type' => 'bank',
                'gl_account_id' => $glId,
                'currency' => 'INR',
                'status' => 'active',
                'is_default' => true,
                'created_by' => $owner->id,
                'updated_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $attachment = Attachment::query()->create([
            'company_id' => $company->id,
            'disk' => 'local',
            'path' => 'demo/not-a-public-file.pdf',
            'original_filename' => 'insurance.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 128,
            'uploaded_by' => $owner->id,
        ]);
        VehicleDocument::query()->create([
            'company_id' => $company->id,
            'vehicle_id' => $vehicles[0]->id,
            'document_type' => VehicleDocumentType::Insurance,
            'title' => 'Demo insurance',
            'expires_on' => now()->addDays(20)->toDateString(),
            'attachment_id' => $attachment->id,
            'is_current' => true,
            'uploaded_by' => $owner->id,
        ]);

        $this->activateSubscription($company, $owner);
        $this->command?->info('DEV_DEMO created');
    }

    private function support(string $password): void
    {
        if (User::query()->where('email', 'support@transportpro.local')->exists()) {
            $this->command?->info('support account already present');

            return;
        }
        if (User::query()->where('mobile', '9000003200')->exists()) {
            throw new RuntimeException('Support mobile is already used. Refusing to overwrite it.');
        }
        User::query()->create([
            'name' => 'Platform Support',
            'email' => 'support@transportpro.local',
            'mobile' => '9000003200',
            'password' => Hash::make($password),
            'status' => 'active',
            'is_platform_admin' => true,
            'platform_role' => PlatformRole::Support,
            'locale' => 'en',
        ]);
        $this->command?->info('support account created');
    }

    private function activateSubscription(Company $company, User $owner): void
    {
        app(TenantContext::class)->set($company->id, null, TenantRole::Owner->value);
        $existing = SaasSubscription::withoutGlobalScopes()->where('company_id', $company->id)->first();
        if ($existing !== null) {
            if ($existing->status === SubscriptionStatus::PendingPayment) {
                app(SubscriptionLifecycleService::class)->activatePaid($existing, $owner);
            }

            return;
        }

        $version = SaasPlanVersion::query()->where('is_current', true)->whereNotNull('price_monthly')->first();
        if ($version === null) {
            $plan = app(PlanService::class)->createPlan([
                'code' => 'DEV_HAUL',
                'name' => 'Demo Haulage plan',
                'description' => 'Local development plan',
                'version' => [
                    'currency' => 'INR',
                    'price_monthly' => '999.00',
                    'price_yearly' => '9990.00',
                    'trial_enabled' => false,
                    'limit_vehicles' => 25,
                    'limit_drivers' => 25,
                    'limit_users' => 10,
                    'feature_codes' => [],
                ],
            ], $owner);
            $version = $plan->currentVersion;
        }
        $subscription = app(SubscriptionLifecycleService::class)->beginCheckout(
            $company->id,
            (int) $version->saas_plan_id,
            BillingInterval::Monthly,
            $owner,
        );
        app(SubscriptionLifecycleService::class)->activatePaid($subscription, $owner);
    }

    private function member(Company $company, string $email, string $mobile, string $name, TenantRole $role, string $password): User
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'mobile' => $mobile,
            'password' => Hash::make($password),
            'status' => 'active',
            'locale' => 'en',
        ]);
        CompanyMembership::query()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => MembershipStatus::Active,
            'accepted_at' => now(),
        ]);

        return $user;
    }
}
