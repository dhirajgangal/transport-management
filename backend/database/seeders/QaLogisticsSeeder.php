<?php

namespace Database\Seeders;

use App\Domain\Accounting\Services\CashCreditFacilityService;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Accounting\Services\VehicleLoanService;
use App\Domain\Fleet\Enums\VehicleDocumentType;
use App\Domain\Fleet\Models\VehicleDocument;
use App\Domain\Fleet\Services\ExpenseCategorySeederService;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Fuel\Services\FuelPumpRateService;
use App\Domain\SaaS\Models\SaasPlanVersion;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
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
 * Isolated QA company on the testing database. Repeat runs leave an existing company unchanged.
 */
class QaLogisticsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('QaLogisticsSeeder may only run in local or testing.');
        }
        if (DB::connection()->getDatabaseName() !== 'transportpro_testing') {
            throw new RuntimeException('QaLogisticsSeeder refuses any database other than transportpro_testing.');
        }

        if (Company::query()->where('code', 'QA_LOGISTICS')->exists()) {
            $this->command?->info('QA_LOGISTICS already present');

            return;
        }

        $password = (string) config('transport.demo_seed_password');
        $company = Company::query()->create([
            'code' => 'QA_LOGISTICS',
            'name' => 'TransportPro QA Logistics',
            'status' => CompanyStatus::Active,
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'city' => 'Ahmedabad',
        ]);

        $owner = $this->member($company, 'qa.owner@transportpro.test', '9000001101', 'QA Owner', TenantRole::Owner, $password);
        $this->member($company, 'qa.staff@transportpro.test', '9000001102', 'QA Staff', TenantRole::OfficeStaff, $password);
        $this->member($company, 'qa.driver@transportpro.test', '9000001103', 'QA Driver', TenantRole::Driver, $password);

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
            $rateService->addRate($pump, $index === 0 ? '92.50' : '91.00', now()->subDays($index + 1), $owner, 'QA rate');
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
                'trip_number' => 'QA-T'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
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
        if ($categoryId) {
            $tripId = DB::table('trips')->where('company_id', $company->id)->value('id');
            TripExpenseFactory::new()->count(2)->create([
                'company_id' => $company->id,
                'trip_id' => $tripId,
                'expense_category_id' => $categoryId,
            ]);
        }
        $advanceTrip = DB::table('trips')->where('company_id', $company->id)->orderBy('id')->value('id');
        TripAdvanceFactory::new()->count(2)->create([
            'company_id' => $company->id,
            'trip_id' => $advanceTrip,
        ]);

        app(FastagAccountService::class)->createAccount([
            'company_id' => $company->id,
            'name' => 'QA shared wallet',
            'wallet_scope' => 'shared',
            'provider_name' => 'Manual',
            'opening_balance_known' => true,
            'opening_balance' => '1500.00',
            'opening_balance_date' => now()->toDateString(),
        ], $owner);

        app(VehicleLoanService::class)->createLoan([
            'company_id' => $company->id,
            'vehicle_id' => $vehicles[0]->id,
            'lender_name' => 'QA Bank',
            'original_principal' => '100000.00',
            'opening_outstanding_principal' => '100000.00',
            'start_date' => now()->toDateString(),
            'terms_complete' => false,
        ], $owner);

        app(CashCreditFacilityService::class)->create([
            'company_id' => $company->id,
            'name' => 'QA cash credit',
            'lender_name' => 'QA Bank',
            'credit_limit' => '50000.00',
            'opening_utilized_balance' => '0.00',
        ], $owner);

        $glId = DB::table('accounts')->where('company_id', $company->id)->where('code', '1010')->value('id');
        if ($glId) {
            DB::table('payment_accounts')->insert([
                'company_id' => $company->id,
                'uuid' => (string) Str::uuid(),
                'name' => 'QA bank',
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
            'path' => 'qa/not-a-public-file.pdf',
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
            'title' => 'QA insurance',
            'expires_on' => now()->addDays(20)->toDateString(),
            'attachment_id' => $attachment->id,
            'is_current' => true,
            'uploaded_by' => $owner->id,
        ]);

        $plan = SaasPlanVersion::query()->where('trial_enabled', true)->where('is_current', true)->first();
        if ($plan) {
            app(SubscriptionLifecycleService::class)->startTrial($company->id, (int) $plan->saas_plan_id, $owner);
        }

        $this->command?->info('QA_LOGISTICS created');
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
