<?php

namespace Tests\Feature\Fuel;

use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fuel\Services\TripFuelMileageService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Domain\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase63TripFuelMileageTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        app(FeatureCatalogService::class)->seedDefaults();
    }

    public function test_parent_trip_tank_balance_1200km_300l_equals_4_00(): void
    {
        $ctx = $this->seedOperationalFleet('M63A');
        $tripId = $this->createMultiLoadTrip($ctx);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();

        // Two diesel purchases totaling 250 L during trip
        $this->diesel($ctx, $tripId, '100.000', '125100.0');
        $this->diesel($ctx, $tripId, '150.000', '125500.0');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126200.0',
            'opening_tank_litres' => '100.000',
            'closing_tank_litres' => '50.000',
            'requested_method' => 'tank_balance',
        ])->assertOk();

        $result = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage")
            ->assertOk()
            ->json('data.mileage_result');

        $this->assertSame('1200.0', $result['distance_km']);
        $this->assertSame('300.000', $result['fuel_consumed_litres']);
        $this->assertSame('4.000', $result['km_per_litre']);
        $this->assertSame('tank_balance', $result['measurement_method']);
        $this->assertSame('complete', $result['calculation_status']);
        $this->assertFalse($result['is_estimated']);
        $this->assertFalse($result['creates_expense_journal']);

        $before = JournalEntry::query()->where('company_id', $ctx['company']->id)->count();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/fuel-mileage/calculate", [
            'method' => 'tank_balance',
            'force_new_version' => true,
        ])->assertCreated();
        $this->assertSame($before, JournalEntry::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_purchased_estimate_labeled_and_missing_tank_incomplete(): void
    {
        $ctx = $this->seedOperationalFleet('M63B');
        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();
        $this->diesel($ctx, $tripId, '300.000', '125500.0');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126200.0',
        ])->assertOk();

        $est = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage/preview?method=purchased_fuel_estimate")
            ->assertOk()
            ->json('data.mileage_preview');
        $this->assertTrue($est['is_estimated']);
        $this->assertSame('estimated', $est['calculation_status']);
        $this->assertSame('4.000', $est['km_per_litre']);
        $this->assertStringContainsString('Not actual consumption', $est['message']);

        $incomplete = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage/preview?method=tank_balance")
            ->assertOk()
            ->json('data.mileage_preview');
        $this->assertSame('incomplete', $incomplete['calculation_status']);
        $this->assertNull($incomplete['fuel_consumed_litres']);
        $this->assertFalse($incomplete['fuel_consumed_known']);
    }

    public function test_full_tank_excludes_opening_refill_and_misaligned_unavailable(): void
    {
        $ctx = $this->seedOperationalFleet('M63C');
        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();

        $open = $this->diesel($ctx, $tripId, '50.000', '125000.0', true);
        $mid = $this->diesel($ctx, $tripId, '200.000', '125600.0', false);
        $close = $this->diesel($ctx, $tripId, '100.000', '126200.0', true);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126200.0',
        ])->assertOk();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/fuel-readings", [
            'requested_method' => 'full_tank_to_full_tank',
            'opening_full_tank_diesel_entry_id' => $open,
            'closing_full_tank_diesel_entry_id' => $close,
        ])->assertCreated();

        $ok = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/fuel-mileage/calculate", [
            'method' => 'full_tank_to_full_tank',
            'force_new_version' => true,
        ])->assertCreated()->json('data.mileage_result');

        // Opening 50 excluded; mid 200 + closing 100 = 300
        $this->assertSame('300.000', $ok['fuel_consumed_litres']);
        $this->assertSame('4.000', $ok['km_per_litre']);
        $this->assertContains($mid, $ok['source_refs']['entries_included']);
        $this->assertSame($open, $ok['source_refs']['opening_refill_excluded']);

        // Misaligned boundaries
        $other = $this->diesel($ctx, $tripId, '10.000', '126500.0', true);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/fuel-readings", [
            'requested_method' => 'full_tank_to_full_tank',
            'opening_full_tank_diesel_entry_id' => $open,
            'closing_full_tank_diesel_entry_id' => $other,
        ])->assertCreated();
        $bad = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/fuel-mileage/calculate", [
            'method' => 'full_tank_to_full_tank',
            'force_new_version' => true,
        ])->assertCreated()->json('data.mileage_result');
        $this->assertSame('unavailable', $bad['calculation_status']);
        $this->assertStringContainsString('not aligned', $bad['result']['message']);
    }

    public function test_zero_negative_consumption_and_invalid_odometer(): void
    {
        $ctx = $this->seedOperationalFleet('M63D');
        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '124000.0',
        ])->assertStatus(422);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126000.0',
            'opening_tank_litres' => '100.000',
            'closing_tank_litres' => '100.000',
            'requested_method' => 'tank_balance',
        ])->assertOk();

        $zero = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage")
            ->assertOk()->json('data.mileage_result');
        $this->assertSame('invalid', $zero['calculation_status']);
        $this->assertSame('0.000', $zero['fuel_consumed_litres']);

        $trip2 = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip2}/start", [
            'odometer_start' => '126000.0',
        ])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip2}/complete", [
            'odometer_end' => '126100.0',
            'opening_tank_litres' => '40.000',
            'closing_tank_litres' => '80.000',
            'requested_method' => 'tank_balance',
        ])->assertOk();
        $neg = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip2}/fuel-mileage")
            ->assertOk()->json('data.mileage_result');
        $this->assertSame('invalid', $neg['calculation_status']);
        $this->assertStringContainsString('Negative', $neg['result']['message']);
    }

    public function test_transfers_drains_and_weighted_monthly_separation(): void
    {
        $ctx = $this->seedOperationalFleet('M63E');
        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();
        $this->diesel($ctx, $tripId, '250.000', '125500.0');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-tank-movements', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
            'movement_type' => 'drain',
            'litres' => '10.000',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
        // Replay same client_uuid — no duplicate
        $uuid = (string) Str::uuid();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-tank-movements', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
            'movement_type' => 'transfer_in',
            'litres' => '5.000',
            'client_uuid' => $uuid,
        ])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-tank-movements', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
            'movement_type' => 'transfer_in',
            'litres' => '5.000',
            'client_uuid' => $uuid,
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126200.0',
            'opening_tank_litres' => '100.000',
            'closing_tank_litres' => '50.000',
            'requested_method' => 'tank_balance',
        ])->assertOk();

        // 100 + 250 + 5 - 10 - 50 = 295
        $r = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage")
            ->assertOk()->json('data.mileage_result');
        $this->assertSame('295.000', $r['fuel_consumed_litres']);

        $period = now()->format('Y-m');
        $monthly = $this->asOwnerJson($ctx, 'GET', '/api/v1/vehicles/'.$ctx['vehicle']->id.'/mileage-report/monthly?period_code='.$period)
            ->assertOk()
            ->json('data.monthly_mileage_report');
        $this->assertSame('1200.0', $monthly['actual']['total_distance_km']);
        $this->assertFalse($monthly['actual_and_estimated_combined']);
        $this->assertSame('pending', $monthly['cross_month_allocation_policy']);

        $yearly = $this->asOwnerJson($ctx, 'GET', '/api/v1/vehicles/'.$ctx['vehicle']->id.'/mileage-report/yearly?year='.now()->year)
            ->assertOk()
            ->json('data.yearly_mileage_report');
        $this->assertCount(12, $yearly['months']);
        $this->assertSame($monthly['actual'], $yearly['months'][now()->month - 1]['actual']);
        $this->assertSame('1200.0', $yearly['actual']['total_distance_km']);
    }

    public function test_low_mileage_warning_and_vehicle_config(): void
    {
        $ctx = $this->seedOperationalFleet('M63F');
        $this->asOwnerJson($ctx, 'PUT', '/api/v1/vehicles/'.$ctx['vehicle']->id.'/mileage-settings', [
            'preferred_method' => 'tank_balance',
            'expected_km_per_litre' => '5.000',
            'low_mileage_threshold_km_per_litre' => '4.500',
            'warnings_enabled' => true,
            'tank_capacity_litres' => '400.000',
        ])->assertCreated();

        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();
        $this->diesel($ctx, $tripId, '250.000', '125500.0');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126200.0',
            'opening_tank_litres' => '100.000',
            'closing_tank_litres' => '50.000',
            'requested_method' => 'tank_balance',
        ])->assertOk();

        $r = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage")
            ->assertOk()->json('data.mileage_result');
        $this->assertTrue($r['low_mileage_warning']);

        $this->asOwnerJson($ctx, 'GET', '/api/v1/vehicles/'.$ctx['vehicle']->id.'/mileage-warnings')
            ->assertOk()
            ->assertJsonPath('data.mileage_warnings.0.from_verified_measurement', true);
    }

    public function test_gps_odometer_separation_round_trip_and_fastag_entitlement_correction(): void
    {
        $ctx = $this->seedOperationalFleet('M63G');
        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '1000.0',
        ])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '1100.0',
        ])->assertOk();

        $report = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/round-trip-report")
            ->assertOk()
            ->json('data.round_trip_report');
        $this->assertSame('1.1', $report['contract_version']);
        $this->assertTrue($report['fuel_mileage']['odometer_authoritative']);
        $this->assertFalse($report['fuel_mileage']['gps_distance_authoritative']);

        // Live auto_sync planned; synthetic available; statement import independent.
        $this->expectException(SaaSException::class);
        app(EntitlementService::class)->assertFeature($ctx['company']->id, 'fastag.auto_sync');
    }

    public function test_fastag_synthetic_and_manual_statement_still_available(): void
    {
        $ctx = $this->seedOperationalFleet('M63H');
        app(EntitlementService::class)->assertFeature($ctx['company']->id, 'fastag.sync.synthetic');
        app(EntitlementService::class)->assertFeature($ctx['company']->id, 'fastag.statement_import');
        app(EntitlementService::class)->assertFeature($ctx['company']->id, 'mileage.trip');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Manual still works',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance_known' => false,
        ])->assertCreated();
    }

    public function test_cross_tenant_and_driver_restrictions(): void
    {
        $a = $this->seedOperationalFleet('M63X');
        $b = $this->seedOperationalFleet('M63Y');
        $tripId = $this->createMultiLoadTrip($a);
        $this->asOwnerJson($a, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '100.0',
        ])->assertOk();
        $this->asOwnerJson($a, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '200.0',
        ])->assertOk();

        $this->asOwnerJson($b, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage")->assertStatus(404);
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'reports.read'));
        $this->asDriverJson($a, 'GET', '/api/v1/vehicles/'.$a['vehicle']->id.'/mileage-report')
            ->assertStatus(403);
    }

    public function test_s01_driver_reaches_only_their_own_trip_mileage(): void
    {
        $ctx = $this->seedOperationalFleet('S01');
        $tripId = $this->createMultiLoadTrip($ctx);
        $reading = ['reading_type' => 'opening', 'litres' => '50.000', 'odometer_km' => '100.0'];

        $own = $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage/preview")->assertOk();
        $this->assertNotNull($own->json('data.mileage_preview'));

        $other = Driver::factory()->create(['company_id' => $ctx['company']->id]);
        Trip::query()->whereKey($tripId)->update(['driver_id' => $other->id]);

        $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage/preview")->assertForbidden();
        $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage")->assertForbidden();
        $this->asDriverJson($ctx, 'POST', "/api/v1/trips/{$tripId}/fuel-readings", $reading)->assertForbidden();
        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/fuel-mileage/preview")->assertOk();
    }

    public function test_no_method_default_imposed(): void
    {
        $ctx = $this->seedOperationalFleet('M63I');
        $tripId = $this->createMultiLoadTrip($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '125000.0',
        ])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '126200.0',
        ])->assertOk();

        $preview = app(TripFuelMileageService::class)->preview(
            Trip::query()->findOrFail($tripId)
        );
        $this->assertNull($preview['measurement_method']);
        $this->assertSame('incomplete', $preview['calculation_status']);
        $this->assertStringContainsString('pending', $preview['message']);
    }

    public function test_partial_reading_keeps_the_other_level_and_foreign_references_are_refused(): void
    {
        $ctx = $this->seedOperationalFleet('M63P');
        $other = $this->seedOperationalFleet('M63Q');
        $tripId = $this->createMultiLoadTrip($ctx);
        $url = "/api/v1/trips/{$tripId}/fuel-readings";

        $this->asOwnerJson($ctx, 'GET', $url)->assertOk()->assertJsonPath('data.trip_fuel_reading', null);
        $this->asOwnerJson($ctx, 'POST', $url, ['opening_tank_litres' => '100.000'])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', $url, ['closing_tank_litres' => '0'])->assertCreated();
        $this->asOwnerJson($ctx, 'GET', $url)->assertOk()
            ->assertJsonPath('data.trip_fuel_reading.opening_tank_litres', '100.000')
            ->assertJsonPath('data.trip_fuel_reading.closing_tank_litres', '0.000');
        $this->asOwnerJson($ctx, 'POST', $url, ['closing_tank_litres' => null])->assertCreated()
            ->assertJsonPath('data.trip_fuel_reading.closing_tank_known', false)
            ->assertJsonPath('data.trip_fuel_reading.opening_tank_litres', '100.000');

        $this->asOwnerJson($ctx, 'POST', $url, ['opening_photo_attachment_id' => 999999])->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-tank-movements', [
            'vehicle_id' => $other['vehicle']->id, 'movement_type' => 'drain', 'litres' => '5',
        ])->assertStatus(422);
        $this->asOwnerJson($other, 'GET', $url)->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function createMultiLoadTrip(array $ctx): int
    {
        $tripId = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '5000.00',
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');

        // Multiple freight loads on parent trip
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'origin_name' => 'A',
            'destination_name' => 'B',
            'freight_amount' => '2000.00',
            'is_empty_travel' => false,
        ])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'origin_name' => 'B',
            'destination_name' => 'C',
            'freight_amount' => '1500.00',
            'is_empty_travel' => false,
        ])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'origin_name' => 'C',
            'destination_name' => 'A',
            'is_empty_travel' => true,
        ])->assertCreated();

        return $tripId;
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function diesel(array $ctx, int $tripId, string $litres, string $odo, bool $fullTank = false): int
    {
        return (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'trip_id' => $tripId,
            'litres' => $litres,
            'odometer_reading' => $odo,
            'is_full_tank' => $fullTank,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.diesel_entry.id');
    }
}
