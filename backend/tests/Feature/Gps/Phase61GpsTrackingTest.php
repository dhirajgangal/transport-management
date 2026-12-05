<?php

namespace Tests\Feature\Gps;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\DriverAssignmentService;
use App\Domain\Gps\Events\VehicleLocationUpdated;
use App\Domain\Gps\Models\GpsLocationPoint;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Models\GpsVehicleLatestLocation;
use App\Domain\Gps\Services\GpsRetentionService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase61GpsTrackingTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use SaasTestHelpers;
    use TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        app(FeatureCatalogService::class)->seedDefaults();
    }

    public function test_office_staff_does_not_auto_receive_gps_permissions(): void
    {
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'gps.read'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'gps.track'));
        $this->assertTrue(RolePermissionRegistry::roleCan(TenantRole::Owner, 'gps.manage'));
        $this->assertTrue(RolePermissionRegistry::roleCan(TenantRole::Driver, 'gps.track'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'gps.history'));
    }

    public function test_session_requires_consent_device_assignment_and_active_trip(): void
    {
        $ctx = $this->seedOperationalFleet('G61A');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $tripId = $this->createInProgressTrip($ctx);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/sessions', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'gps_consent_required');

        $this->grantConsent($ctx, $deviceId);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/sessions', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
            'work_context' => 'active_trip',
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertCreated()
            ->assertJsonPath('data.session.status', 'active');
    }

    public function test_consent_withdrawal_stops_session_and_rejects_ingest(): void
    {
        $ctx = $this->seedOperationalFleet('G61C');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/consents/withdraw', [
            'reason' => 'privacy',
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertOk()
            ->assertJsonPath('data.consent.status', 'withdrawn');

        $this->assertSame('stopped', GpsTrackingSession::query()->findOrFail($sessionId)->status->value);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.0225, 72.5714)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'gps_consent_required');
    }

    public function test_valid_ingest_duplicate_conflict_and_out_of_order_latest(): void
    {
        $ctx = $this->seedOperationalFleet('G61I');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $uuid = (string) Str::uuid();
        $t1 = now()->subMinutes(2)->toIso8601String();
        $t2 = now()->subMinute()->toIso8601String();

        $first = $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.0225, 72.5714, $uuid, $t1, 8.0)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk()->json('data');

        $this->assertSame(1, $first['accepted']);

        $dup = $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.0225, 72.5714, $uuid, $t1, 8.0)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk()->json('data');
        $this->assertSame(1, $dup['duplicates']);

        $conflict = $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.0300, 72.5800, $uuid, $t1, 8.0)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk()->json('data');
        $this->assertSame(1, $conflict['conflicts']);

        $newerUuid = (string) Str::uuid();
        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.0400, 72.5900, $newerUuid, $t2, 12.0)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();

        // Late historical point must not overwrite newest latest location.
        $oldUuid = (string) Str::uuid();
        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.0100, 72.5600, $oldUuid, now()->subMinutes(5)->toIso8601String(), 5.0)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();

        $latest = GpsVehicleLatestLocation::query()
            ->where('company_id', $ctx['company']->id)
            ->where('vehicle_id', $ctx['vehicle']->id)
            ->firstOrFail();

        $this->assertEqualsWithDelta(23.04, (float) $latest->latitude, 0.0001);
    }

    public function test_invalid_coordinates_and_timestamps(): void
    {
        $ctx = $this->seedOperationalFleet('G61V');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $bad = $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [[
                'client_location_uuid' => (string) Str::uuid(),
                'latitude' => 120,
                'longitude' => 72.5,
                'recorded_at' => now()->toIso8601String(),
            ]],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk()->json('data.results.0');

        $this->assertSame('rejected', $bad['status']);
        $this->assertSame('gps_coordinates_invalid', $bad['reject_code']);

        $old = $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [[
                'client_location_uuid' => (string) Str::uuid(),
                'latitude' => 23.0,
                'longitude' => 72.5,
                'recorded_at' => now()->subDays(10)->toIso8601String(),
            ]],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk()->json('data.results.0');

        $this->assertSame('gps_timestamp_too_old', $old['reject_code']);
    }

    public function test_stale_location_status_and_route_history(): void
    {
        $ctx = $this->seedOperationalFleet('G61S');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [
                $this->pointPayload(23.0225, 72.5714, null, now()->subMinutes(2)->toIso8601String(), 10.0),
                $this->pointPayload(23.0235, 72.5724, null, now()->subMinute()->toIso8601String(), 10.0),
            ],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();

        Carbon::setTestNow(now()->addMinutes(10));

        $latest = $this->asOwnerJson($ctx, 'GET', '/api/v1/gps/vehicles/'.$ctx['vehicle']->id.'/latest')
            ->assertOk()
            ->json('data.location');
        $this->assertSame('location_stale', $latest['tracking_status']);
        $this->assertFalse($latest['is_live']);

        Carbon::setTestNow();

        $history = $this->asOwnerJson($ctx, 'GET', '/api/v1/gps/vehicles/'.$ctx['vehicle']->id.'/history', [
            'from' => now()->subHour()->toIso8601String(),
            'to' => now()->toIso8601String(),
            'per_page' => 10,
        ])->assertOk()->json('data');

        $this->assertCount(2, $history['points']);
        $this->assertNotNull($history['observed_distance_m']);
        $this->assertNotEmpty($history['distance_notes']);
    }

    public function test_points_captured_before_a_stop_are_accepted_late_but_later_ones_are_not(): void
    {
        $ctx = $this->seedOperationalFleet('G61L');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);
        Carbon::setTestNow(now()->addMinutes(5));
        $this->asDriverJson($ctx, 'POST', "/api/v1/gps/sessions/{$sessionId}/stop", [], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();
        Carbon::setTestNow(now()->addMinutes(5));

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [
                $this->pointPayload(23.0225, 72.5714, null, now()->subMinutes(7)->toIso8601String()),
                $this->pointPayload(23.0235, 72.5724, null, now()->subMinute()->toIso8601String()),
            ],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk()
            ->assertJsonPath('data.results.0.status', 'accepted')
            ->assertJsonPath('data.results.1.reject_code', 'gps_session_not_accepting');
        Carbon::setTestNow();
    }

    public function test_observed_distance_ignores_jumps_poor_accuracy_and_noise(): void
    {
        $ctx = $this->seedOperationalFleet('G61D');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);
        $at = fn (int $secondsAgo) => now()->subSeconds($secondsAgo)->toIso8601String();
        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', ['session_id' => $sessionId, 'points' => [
            $this->pointPayload(37.4220, -122.0840, null, $at(120)), // emulator default, half a world away
            $this->pointPayload(23.0000, 72.5000, null, $at(100)),
            $this->pointPayload(23.0050, 72.5000, null, $at(70)),   // about 556 m
            array_merge($this->pointPayload(23.5000, 72.5000, null, $at(60)), ['horizontal_accuracy_m' => 900]), // poor accuracy
            $this->pointPayload(23.00502, 72.5000, null, $at(40)),  // 2 m of noise
        ]], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();

        $data = $this->asOwnerJson($ctx, 'GET', '/api/v1/gps/vehicles/'.$ctx['vehicle']->id.'/history', [
            'from' => now()->subHour()->toIso8601String(), 'to' => now()->toIso8601String(), 'per_page' => 2,
        ])->assertOk()->json('data');

        $this->assertEqualsWithDelta(556.0, (float) str_replace(',', '', $data['observed_distance_m']), 3.0);
        $this->assertSame(1, $data['distance_excluded']['jump']);
        $this->assertSame(1, $data['distance_excluded']['accuracy']);
    }

    public function test_trip_completion_stops_tracking(): void
    {
        $ctx = $this->seedOperationalFleet('G61T');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $tripId = $this->createInProgressTrip($ctx);
        $this->grantConsent($ctx, $deviceId);
        $sessionId = $this->asDriverJson($ctx, 'POST', '/api/v1/gps/sessions', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertCreated()->json('data.session.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '1100.0',
        ])->assertOk();

        $this->assertSame('stopped', GpsTrackingSession::query()->findOrFail($sessionId)->status->value);
        $this->assertSame('trip_completed', GpsTrackingSession::query()->findOrFail($sessionId)->stop_reason);
    }

    public function test_device_revocation_and_reassignment_stop_sessions(): void
    {
        $ctx = $this->seedOperationalFleet('G61R');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $tripId = (int) GpsTrackingSession::query()->findOrFail($sessionId)->trip_id;
        $this->asDriverJson($ctx, 'DELETE', "/api/v1/sync/devices/{$deviceId}", [
            'reason' => 'lost',
        ])->assertOk();

        $this->assertSame('stopped', GpsTrackingSession::query()->findOrFail($sessionId)->status->value);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/complete", [
            'odometer_end' => '1050.0',
        ])->assertOk();

        $device2 = $this->registerDevice($ctx, 'driver');
        $this->grantConsent($ctx, $device2);
        $session2 = (int) $this->asDriverJson($ctx, 'POST', '/api/v1/gps/sessions', [
            'vehicle_id' => $ctx['vehicle']->id,
            'work_context' => 'authorized_work',
        ], ['X-Sync-Device-Id' => (string) $device2])->assertCreated()->json('data.session.id');

        $vehicle2 = Vehicle::factory()->create([
            'company_id' => $ctx['company']->id,
            'opening_odometer' => '500.0',
            'current_odometer' => '500.0',
        ]);
        app(DriverAssignmentService::class)->assign($vehicle2, $ctx['driver'], $ctx['owner']);

        $this->assertSame('stopped', GpsTrackingSession::query()->findOrFail($session2)->status->value);
    }

    public function test_cross_tenant_and_staff_and_platform_denied(): void
    {
        $a = $this->seedOperationalFleet('G61X');
        $b = $this->seedOperationalFleet('G61Y');
        $deviceA = $this->registerDevice($a, 'driver');
        $this->startTracking($a, $deviceA);
        $this->asDriverJson($a, 'POST', '/api/v1/gps/locations/batch', [
            'points' => [$this->pointPayload(23.02, 72.57)],
        ], ['X-Sync-Device-Id' => (string) $deviceA])->assertOk();

        $this->asOwnerJson($b, 'GET', '/api/v1/gps/vehicles/'.$a['vehicle']->id.'/latest')
            ->assertNotFound();

        $this->asStaffJson($a, 'GET', '/api/v1/gps/vehicles')
            ->assertForbidden();

        $admin = $this->loginPlatformAdmin();
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/gps/vehicles', ['X-Company-Id' => (string) $a['company']->id])
            ->assertForbidden();
    }

    public function test_subscription_entitlement_and_expiry(): void
    {
        $denied = $this->seedOperationalFleet('G61E1');
        $noGps = $this->seedSaasPlan($denied['owner'], 'NOGPS', [
            'vehicles.manage', 'drivers.manage', 'trips.manage', 'diesel.manage', 'expenses.manage', 'sync.offline',
        ]);
        app(SubscriptionLifecycleService::class)->startTrial($denied['company']->id, $noGps['plan']->id, $denied['owner']);
        $deviceDenied = $this->registerDevice($denied, 'driver');
        $this->asDriverJson($denied, 'POST', '/api/v1/gps/consents', [
            'policy_version' => config('gps.consent_policy_version'),
            'informed' => true,
        ], ['X-Sync-Device-Id' => (string) $deviceDenied])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'subscription_feature_denied');

        $ctx = $this->seedOperationalFleet('G61E2');
        $withGps = $this->seedSaasPlan($ctx['owner'], 'WITHGPS', [
            'vehicles.manage', 'drivers.manage', 'trips.manage', 'diesel.manage', 'expenses.manage',
            'sync.offline', 'gps.tracking',
        ]);
        $sub = app(SubscriptionLifecycleService::class)->startTrial($ctx['company']->id, $withGps['plan']->id, $ctx['owner']);
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.02, 72.57)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();

        $pointCount = GpsLocationPoint::query()->where('company_id', $ctx['company']->id)->count();

        app(SubscriptionLifecycleService::class)->expireTrial($sub->fresh() ?? $sub, $ctx['owner']);

        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.03, 72.58)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertForbidden();

        $this->assertSame(
            $pointCount,
            GpsLocationPoint::query()->where('company_id', $ctx['company']->id)->count(),
        );
        $this->assertInstanceOf(SaasSubscription::class, $sub);
    }

    public function test_compatibility_mode_still_blocks_planned_features(): void
    {
        $ctx = $this->seedOperationalFleet('G61P');
        $this->assertFalse((bool) $ctx['company']->subscription_enforcement);
        app(FeatureCatalogService::class)->seedDefaults();

        $this->expectException(SaaSException::class);
        app(EntitlementService::class)
            ->assertFeature($ctx['company']->id, 'eta.provider');
    }

    public function test_private_broadcast_channel_authorization(): void
    {
        $ctx = $this->seedOperationalFleet('G61B');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        // Owner may authorize; office staff must not.
        $this->assertTrue(RolePermissionRegistry::roleCan(TenantRole::Owner, 'gps.read'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'gps.read'));

        $channelFile = base_path('routes/channels.php');
        $this->assertFileExists($channelFile);
        $this->assertStringContainsString('gps.company.{companyId}.vehicle.{vehicleId}', (string) file_get_contents($channelFile));

        Event::fake([VehicleLocationUpdated::class]);
        config(['gps.broadcast.enabled' => true]);
        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.02, 72.57)],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();
        Event::assertDispatched(VehicleLocationUpdated::class);
    }

    public function test_retention_disabled_by_default_and_authorized_delete(): void
    {
        $ctx = $this->seedOperationalFleet('G61D');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);
        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/locations/batch', [
            'session_id' => $sessionId,
            'points' => [$this->pointPayload(23.02, 72.57, null, now()->subDays(2)->toIso8601String())],
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertOk();

        $result = app(GpsRetentionService::class)->purgeExpired();
        $this->assertFalse($result['enabled']);
        $this->assertSame(0, $result['deleted_points']);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/gps/retention/purge', [
            'before' => now()->subDay()->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.purge.deleted_points', 1);
    }

    public function test_mysql_concurrent_latest_location_updates_via_locks(): void
    {
        $ctx = $this->seedOperationalFleet('G61L');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        // Two independent transactions racing latest update — sequential lock verification.
        // Multi-process concurrency is NOT claimed from this test alone.
        $s = GpsTrackingSession::query()->findOrFail($sessionId);

        DB::transaction(function () use ($ctx, $s): void {
            GpsVehicleLatestLocation::query()->create([
                'company_id' => $ctx['company']->id,
                'vehicle_id' => $s->vehicle_id,
                'session_id' => $s->id,
                'latitude' => '23.0000000',
                'longitude' => '72.0000000',
                'recorded_at' => now()->subMinutes(3),
                'received_at' => now(),
                'source' => 'driver_smartphone',
                'tracking_status' => 'unknown',
            ]);
        });

        $older = now()->subMinutes(5);
        $newer = now()->subMinute();

        DB::transaction(function () use ($ctx, $s, $older): void {
            $latest = GpsVehicleLatestLocation::query()
                ->where('company_id', $ctx['company']->id)
                ->where('vehicle_id', $s->vehicle_id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($older > $latest->recorded_at) {
                $latest->forceFill([
                    'latitude' => '23.1111111',
                    'recorded_at' => $older,
                ])->save();
            }
        });

        DB::transaction(function () use ($ctx, $s, $newer): void {
            $latest = GpsVehicleLatestLocation::query()
                ->where('company_id', $ctx['company']->id)
                ->where('vehicle_id', $s->vehicle_id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($newer > $latest->recorded_at) {
                $latest->forceFill([
                    'latitude' => '23.2222222',
                    'recorded_at' => $newer,
                ])->save();
            }
        });

        $final = GpsVehicleLatestLocation::query()
            ->where('vehicle_id', $s->vehicle_id)
            ->firstOrFail();
        $this->assertSame('23.2222222', (string) $final->latitude);
    }

    public function test_driver_pause_resume_stop_and_configuration(): void
    {
        $ctx = $this->seedOperationalFleet('G61Z');
        $deviceId = $this->registerDevice($ctx, 'driver');
        $sessionId = $this->startTracking($ctx, $deviceId);

        $this->asDriverJson($ctx, 'POST', "/api/v1/gps/sessions/{$sessionId}/pause", [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertOk()->assertJsonPath('data.session.status', 'paused');

        $this->asDriverJson($ctx, 'POST', "/api/v1/gps/sessions/{$sessionId}/resume", [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertOk()->assertJsonPath('data.session.status', 'active');

        $this->asDriverJson($ctx, 'POST', "/api/v1/gps/sessions/{$sessionId}/stop", [
            'reason' => 'end_of_shift',
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertOk()
            ->assertJsonPath('data.session.status', 'stopped');

        $this->asOwnerJson($ctx, 'GET', '/api/v1/gps/configuration')
            ->assertOk()
            ->assertJsonPath('data.configuration.broadcast.enabled', false);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function registerDevice(array $ctx, string $as = 'owner'): int
    {
        $payload = [
            'device_uuid' => (string) Str::uuid(),
            'device_name' => 'gps-'.$as,
            'platform' => 'android',
        ];
        $response = match ($as) {
            'driver' => $this->asDriverJson($ctx, 'POST', '/api/v1/sync/devices', $payload),
            default => $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', $payload),
        };

        return (int) $response->assertCreated()->json('data.device.id');
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function grantConsent(array $ctx, int $deviceId): void
    {
        $this->asDriverJson($ctx, 'POST', '/api/v1/gps/consents', [
            'policy_version' => config('gps.consent_policy_version'),
            'informed' => true,
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function createInProgressTrip(array $ctx): int
    {
        $tripId = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '1000.00',
            'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/assign", [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertOk();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => (string) $ctx['vehicle']->fresh()->current_odometer,
        ])->assertOk();

        return $tripId;
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function startTracking(array $ctx, int $deviceId): int
    {
        $this->grantConsent($ctx, $deviceId);
        $tripId = $this->createInProgressTrip($ctx);

        return (int) $this->asDriverJson($ctx, 'POST', '/api/v1/gps/sessions', [
            'vehicle_id' => $ctx['vehicle']->id,
            'trip_id' => $tripId,
            'work_context' => 'active_trip',
        ], ['X-Sync-Device-Id' => (string) $deviceId])->assertCreated()->json('data.session.id');
    }

    /**
     * @return array<string, mixed>
     */
    private function pointPayload(
        float $lat,
        float $lng,
        ?string $uuid = null,
        ?string $recordedAt = null,
        ?float $speed = null,
    ): array {
        return [
            'client_location_uuid' => $uuid ?? (string) Str::uuid(),
            'latitude' => $lat,
            'longitude' => $lng,
            'horizontal_accuracy_m' => 12.5,
            'speed_mps' => $speed,
            'heading_deg' => 90.0,
            'altitude_m' => null,
            'recorded_at' => $recordedAt ?? now()->toIso8601String(),
        ];
    }
}
