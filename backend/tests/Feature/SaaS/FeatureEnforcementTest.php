<?php

namespace Tests\Feature\SaaS;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Parties\Models\Party;
use App\Domain\SaaS\Enums\FeatureAvailability;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\ComplimentaryAccessService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\SaaS\Support\FeatureAccessRules;
use App\Domain\SaaS\Support\FeatureCatalogDefinition;
use App\Domain\Sync\Enums\SyncOperationType;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class FeatureEnforcementTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use SaasTestHelpers;
    use TenantTestHelpers;

    /** A new company route must be given a feature or be declared open, so nothing slips through. */
    public function test_every_changing_company_route_is_accounted_for(): void
    {
        $routes = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var RoutingRoute $route */
            if (! in_array('subscription.features', $route->gatherMiddleware(), true)) {
                continue;
            }
            $path = Str::after($route->uri(), 'api/v1/');
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes["$method $path"] = collect($route->gatherMiddleware())
                    ->contains(fn ($m) => is_string($m) && str_starts_with($m, 'subscription:'));
            }
        }

        $missing = [];
        foreach ($routes as $key => $hasOwnGate) {
            if (! str_starts_with($key, 'GET ') && ! $hasOwnGate
                && ! isset(FeatureAccessRules::RULES[$key]) && ! in_array($key, FeatureAccessRules::OPEN_ACTIONS, true)) {
                $missing[] = $key;
            }
        }
        $this->assertSame([], $missing, 'Routes with no feature decision');
        $this->assertSame([], array_values(array_diff(array_keys(FeatureAccessRules::RULES), array_keys($routes))), 'Rules naming no route');
        $this->assertSame([], array_values(array_diff(FeatureAccessRules::OPEN_ACTIONS, array_keys($routes))), 'Open actions naming no route');
        $this->assertSame([], array_values(array_intersect(array_keys(FeatureAccessRules::RULES), FeatureAccessRules::OPEN_ACTIONS)));
    }

    public function test_rules_only_name_operational_features(): void
    {
        $operational = collect(FeatureCatalogDefinition::defaults())
            ->reject(fn (array $row) => $row['availability'] === FeatureAvailability::Planned->value)
            ->pluck('code')->all();
        $named = collect(FeatureAccessRules::RULES)->flatten()
            ->merge(collect(SyncOperationType::cases())->flatMap(fn ($type) => FeatureAccessRules::forSyncOperation($type)))
            ->unique()->values()->all();

        $this->assertSame([], array_values(array_diff($named, $operational)));
    }

    public function test_direct_requests_are_refused_for_missing_features_and_not_for_held_ones(): void
    {
        // GPS only, so every rule in the table is missing.
        $off = $this->company('OFF', ['gps.tracking']);
        foreach (array_keys(FeatureAccessRules::RULES) as $rule) {
            $response = $this->call_rule($off, $rule);
            $this->assertSame(403, $response->status(), $rule);
            $this->assertSame('subscription_feature_denied', $response->json('error.code'), $rule);
            $this->assertSame(FeatureAccessRules::RULES[$rule], $response->json('error.details.feature_codes'), $rule);
        }
        foreach (['vehicles', 'drivers'] as $quotaRoute) {
            $this->asOwnerJson($off, 'POST', "/api/v1/$quotaRoute", [])
                ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');
        }

        $on = $this->company('ON', $this->operational());
        foreach (array_keys(FeatureAccessRules::RULES) as $rule) {
            $this->assertNotSame('subscription_feature_denied', $this->call_rule($on, $rule)->json('error.code'), $rule);
        }
    }

    /** @return array<string, array{string}> */
    public static function subscriptionKinds(): array
    {
        return ['trial' => ['trial'], 'paid' => ['paid'], 'complimentary' => ['complimentary'], 'lifetime' => ['lifetime']];
    }

    #[DataProvider('subscriptionKinds')]
    public function test_every_kind_of_subscription_is_limited_to_its_features(string $kind): void
    {
        $ctx = $this->company('KIND', ['trips.manage'], $kind);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied')
            ->assertJsonPath('error.details.feature_code', 'diesel.manage');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', [])->assertForbidden();
        $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/trial-balance')->assertForbidden();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['planned_start_date' => now()->toDateString()])->assertCreated();
        // Reading what exists never depends on the feature.
        $this->asOwnerJson($ctx, 'GET', '/api/v1/diesel-entries')->assertOk();
        $this->asOwnerJson($ctx, 'GET', '/api/v1/trip-expenses')->assertOk();
    }

    #[DataProvider('subscriptionKinds')]
    public function test_dashboard_money_reports_follow_the_feature_list(string $kind): void
    {
        $ctx = $this->company('DASH', ['trips.manage', 'ledger.party'], $kind);

        $this->asOwnerJson($ctx, 'GET', '/api/v1/subscription/entitlements')->assertOk()
            ->assertJsonPath('data.entitlements.feature_codes', fn (array $codes) => in_array('ledger.party', $codes, true) && ! in_array('reports', $codes, true));
        $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/receivables')->assertOk();
        $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/unallocated')->assertOk();
        $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/payables')
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');
        $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/tables/cash_flow')
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');
        // The rest of the home screen is open on any plan.
        foreach (['dashboard/operations', 'vehicles', 'drivers', 'trips', 'accounting/payment-accounts', 'documents/expirations'] as $path) {
            $this->asOwnerJson($ctx, 'GET', "/api/v1/$path")->assertOk();
        }
        // A feature never gives a driver money.
        $this->asDriverJson($ctx, 'GET', '/api/v1/accounting/reports/receivables')->assertForbidden();

        // Free access can be changed in place; the very next request follows it.
        if (in_array($kind, ['complimentary', 'lifetime'], true)) {
            $this->setFeatures($ctx, ['trips.manage', 'reports']);
            $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/payables')->assertOk();
        }
    }

    public function test_switching_features_off_keeps_records_and_lets_existing_work_finish(): void
    {
        $ctx = $this->company('LIFE', $this->operational(), 'lifetime');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/$trip/assign", [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id,
        ])->assertOk();
        $diesel = $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'trip_id' => $trip, 'vehicle_id' => $ctx['vehicle']->id, 'fuel_pump_id' => $ctx['pump']->id,
            'filled_on' => now()->toDateString(), 'litres' => '10.00', 'payment_mode' => 'cash', 'odometer_reading' => '1050.0',
        ])->assertCreated()->json('data.diesel_entry.id');
        $claim = $this->asDriverJson($ctx, 'POST', '/api/v1/driver/trip-expenses', [
            'trip_id' => $trip, 'expense_category_id' => $ctx['category']->id, 'amount' => '120.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip_expense.id');
        $counts = $this->records($ctx);

        $this->setFeatures($ctx, ['gps.tracking']);

        $this->assertSame($counts, $this->records($ctx));
        foreach (["trips/$trip", "diesel-entries/$diesel", "trip-expenses/$claim", 'vehicles', 'drivers', 'parties', 'fuel-pumps', 'accounting/journal-entries'] as $read) {
            $this->asOwnerJson($ctx, 'GET', "/api/v1/$read")->assertOk();
        }
        $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [])->assertForbidden();
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/$diesel", ['litres' => '11.00'])->assertForbidden();
        $this->asDriverJson($ctx, 'POST', '/api/v1/driver/trip-expenses', [])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');

        // The open trip is started, completed and its claim approved.
        $this->asDriverJson($ctx, 'POST', "/api/v1/driver/trips/$trip/start", ['odometer_start' => '1060'])->assertOk();
        $this->asDriverJson($ctx, 'POST', "/api/v1/driver/trips/$trip/complete", ['odometer_end' => '1160'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trip-expenses/$claim/approve")->assertOk();

        $this->setFeatures($ctx, $this->operational());
        $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['planned_start_date' => now()->toDateString()])->assertCreated();
    }

    public function test_enabled_modules_keep_the_records_they_depend_on(): void
    {
        $diesel = $this->company('DSL', ['diesel.manage']);
        $pump = $this->asOwnerJson($diesel, 'POST', '/api/v1/fuel-pumps', ['name' => 'Diesel Only Pump'])
            ->assertCreated()->json('data.fuel_pump.id');
        $this->asOwnerJson($diesel, 'POST', "/api/v1/fuel-pumps/$pump/rates", ['rate_per_litre' => '90.00', 'effective_at' => now()->toIso8601String()])
            ->assertCreated();
        $this->asOwnerJson($diesel, 'POST', '/api/v1/parties', ['name' => 'No Trips'])->assertForbidden();

        $trips = $this->company('TRP', ['trips.manage']);
        $this->asOwnerJson($trips, 'POST', '/api/v1/parties', ['name' => 'Trip Party'])->assertCreated();
        $this->asOwnerJson($trips, 'POST', '/api/v1/fuel-pumps', ['name' => 'No Diesel'])->assertForbidden();
    }

    public function test_money_already_owed_can_still_be_collected(): void
    {
        $ctx = $this->company('OWED', $this->operational(), 'lifetime');
        $party = Party::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Owing Party', 'opening_balance' => '1000.00',
            'opening_balance_type' => 'receivable', 'opening_balance_date' => now()->subDay()->toDateString(),
        ]);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/parties/{$party->id}/opening-balance/post", ['client_uuid' => (string) Str::uuid()])
            ->assertCreated();
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $bank = PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Bank', 'account_type' => 'bank', 'currency' => 'INR', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', '1010')->firstOrFail()->id,
            'created_by' => $ctx['owner']->id,
        ]);
        $this->setFeatures($ctx, ['gps.tracking']);
        $receipt = fn (int $partyId) => [
            'party_id' => $partyId, 'payment_account_id' => $bank->id, 'receipt_date' => now()->toDateString(),
            'amount' => '400.00', 'client_uuid' => (string) Str::uuid(),
        ];

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', $receipt($party->id))->assertCreated();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', $receipt($ctx['party']->id))
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');

        // Another company's debt opens nothing.
        $other = $this->company('NOTOWED', ['gps.tracking']);
        $this->asOwnerJson($other, 'POST', '/api/v1/accounting/party-receipts', $receipt($party->id))
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');
    }

    public function test_features_belong_to_one_company_and_do_not_widen_a_role(): void
    {
        $on = $this->company('TEN-A', $this->operational());
        $off = $this->company('TEN-B', ['gps.tracking']);

        $this->asOwnerJson($on, 'POST', '/api/v1/parties', ['name' => 'Allowed'])->assertCreated();
        $this->asOwnerJson($off, 'POST', '/api/v1/parties', ['name' => 'Refused'])->assertForbidden();
        $this->asDriverJson($on, 'POST', '/api/v1/parties', ['name' => 'Driver'])
            ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->asDriverJson($on, 'GET', '/api/v1/reports/trial-balance')->assertForbidden();

        // A company not under subscription enforcement is unchanged.
        $open = $this->seedOperationalFleet('OPEN');
        $this->asOwnerJson($open, 'POST', '/api/v1/parties', ['name' => 'Open'])->assertCreated();
    }

    public function test_a_locked_subscription_is_still_refused_as_locked(): void
    {
        $ctx = $this->company('LOCK', ['gps.tracking'], 'paid');
        app(SubscriptionLifecycleService::class)->suspend($this->subscription($ctx), $ctx['admin']);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/parties', ['name' => 'Locked'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_suspended');
        $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/trial-balance')->assertOk();
    }

    public function test_offline_entries_follow_current_features_and_are_never_lost(): void
    {
        $ctx = $this->company('SYNC', $this->operational(), 'lifetime');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/$trip/assign", [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id,
        ])->assertOk();
        $device = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', ['device_uuid' => (string) Str::uuid(), 'platform' => 'android'])
            ->json('data.device.id');
        $operation = fn (string $type, array $payload) => [
            'operation_uuid' => (string) Str::uuid(), 'operation_type' => $type,
            'client_entity_uuid' => (string) Str::uuid(), 'payload' => $payload,
        ];
        $push = fn (array $op) => $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/push', ['sync_device_id' => $device, 'operations' => [$op]]);
        $fill = $operation('diesel.create', [
            'trip_id' => $trip, 'vehicle_id' => $ctx['vehicle']->id, 'fuel_pump_id' => $ctx['pump']->id,
            'filled_on' => now()->toDateString(), 'litres' => '10.00', 'payment_mode' => 'cash', 'odometer_reading' => '1080.0',
        ]);

        $this->setFeatures($ctx, ['sync.offline']);
        foreach ([1, 2] as $_) {
            $push($fill)->assertOk()
                ->assertJsonPath('data.results.0.status', 'failed')
                ->assertJsonPath('data.results.0.error_code', 'subscription_feature_denied')
                ->assertJsonPath('data.results.0.result.details.feature_code', 'diesel.manage');
        }
        $this->assertSame(0, DieselEntry::withoutGlobalScopes()->where('company_id', $ctx['company']->id)->count());
        // Finishing the existing trip still synchronizes.
        $push($operation('trip.start', ['trip_id' => $trip, 'odometer_start' => '1060']))
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $this->setFeatures($ctx, ['diesel.manage']);
        $push($fill)->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied')
            ->assertJsonPath('error.details.preserve_pending_operations', true);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/attachments', [])->assertForbidden();

        // Switched back on, the same waiting entry applies exactly once.
        $this->setFeatures($ctx, ['sync.offline', 'diesel.manage']);
        $push($fill)->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $push($fill)->assertOk()->assertJsonPath('data.results.0.replayed', true);
        $this->assertSame(1, DieselEntry::withoutGlobalScopes()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_a_driver_login_counts_against_the_user_limit(): void
    {
        $ctx = $this->company('SEATS', ['drivers.manage'], 'lifetime', ['users' => 3]);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', [
            'name' => 'Fourth', 'mobile' => '9000007771', 'create_login' => true, 'password' => 'Password1!',
        ])->assertStatus(422)->assertJsonPath('error.code', 'subscription_quota_exceeded')
            ->assertJsonPath('error.details.resource', 'users');
        $this->assertDatabaseMissing('users', ['mobile' => '9000007771']);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', ['name' => 'No Login', 'mobile' => '9000007772'])->assertCreated();
    }

    /** @return list<string> */
    private function operational(): array
    {
        return collect(FeatureCatalogDefinition::defaults())
            ->reject(fn (array $row) => $row['availability'] === FeatureAvailability::Planned->value)
            ->pluck('code')->all();
    }

    /**
     * @param  list<string>  $features
     * @param  array<string, int>  $limits
     * @return array<string, mixed>
     */
    private function company(string $prefix, array $features, string $kind = 'lifetime', array $limits = []): array
    {
        $ctx = $this->seedOperationalFleet($prefix);
        $admin = User::factory()->platformAdmin()->create();
        $plan = $this->seedSaasPlan($admin, $prefix, $features, [])['plan'];
        $this->enableCompanyEnforcement($ctx['company']);
        match ($kind) {
            'trial' => app(SubscriptionLifecycleService::class)->startTrial($ctx['company']->id, $plan->id, $admin),
            'paid' => $this->seedPaidSubscription($ctx['company']->id, $plan->id, $admin),
            default => app(ComplimentaryAccessService::class)->grant($ctx['company']->id, [
                'reason' => 'Test', 'feature_codes' => $features, 'limits' => $limits,
            ] + ($kind === 'lifetime' ? ['lifetime' => true] : ['duration_days' => 30]), $admin),
        };

        return $ctx + ['admin' => $admin];
    }

    private function subscription(array $ctx): SaasSubscription
    {
        return SaasSubscription::withoutGlobalScopes()->where('company_id', $ctx['company']->id)->latest('id')->firstOrFail();
    }

    private function setFeatures(array $ctx, array $features): void
    {
        app(ComplimentaryAccessService::class)->updateEntitlements($ctx['company']->id, [
            'feature_codes' => $features, 'reason' => 'Changed in test',
        ], $ctx['admin']);
    }

    private function call_rule(array $ctx, string $rule): TestResponse
    {
        [$method, $path] = explode(' ', $rule, 2);
        $path = preg_replace(
            ['/\{type\}/', '/\{(clientUuid|key)\}/', '/\{[^}]+\}/'],
            ['cash_flow', '00000000-0000-4000-8000-000000000000', '999999'],
            $path,
        );
        // The throttle on sync routes is not what is under test.
        $this->withoutMiddleware(ThrottleRequests::class);

        return $this->asOwnerJson($ctx, $method, "/api/v1/$path");
    }

    /** @return array<string, int> */
    private function records(array $ctx): array
    {
        $count = fn (string $model) => $model::withoutGlobalScopes()->where('company_id', $ctx['company']->id)->count();

        return ['trips' => $count(Trip::class), 'diesel' => $count(DieselEntry::class), 'expenses' => $count(TripExpense::class)];
    }
}
