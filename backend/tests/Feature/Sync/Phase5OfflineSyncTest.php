<?php

namespace Tests\Feature\Sync;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\DriverCompensationRate;
use App\Domain\Sync\Models\SyncAttachmentUpload;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Sync\Models\SyncOperation;
use App\Domain\Sync\Services\SyncChangeRecorder;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase5OfflineSyncTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_device_registration_and_revocation(): void
    {
        $ctx = $this->seedOperationalFleet('S5D');
        $deviceUuid = (string) Str::uuid();

        $deviceId = $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', [
            'device_uuid' => $deviceUuid,
            'device_name' => 'Owner Phone',
            'platform' => 'android',
            'app_version' => '1.0.0',
        ])
            ->assertCreated()
            ->json('data.device.id');

        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/sync/devices/{$deviceId}", [
            'reason' => 'lost device',
        ])
            ->assertOk()
            ->assertJsonPath('data.device.status', 'revoked');

        $this->asOwnerJson($ctx, 'GET', '/api/v1/sync/bootstrap', [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertForbidden();
    }

    public function test_bootstrap_role_and_tenant_isolation(): void
    {
        $a = $this->seedOperationalFleet('S5A');
        $b = $this->seedOperationalFleet('S5B');

        $deviceA = $this->registerDevice($a);
        $deviceB = $this->registerDevice($b, 'owner');

        $this->asOwnerJson($a, 'POST', '/api/v1/trips', [
            'vehicle_id' => $a['vehicle']->id,
            'driver_id' => $a['driver']->id,
            'freight_amount' => '9000.00',
        ])->assertCreated();

        $bootA = $this->asOwnerJson($a, 'GET', '/api/v1/sync/bootstrap', [], [
            'X-Sync-Device-Id' => (string) $deviceA,
        ])->assertOk()->json('data');

        $this->assertSame('staff_or_owner', $bootA['role']);
        $this->assertFalse($bootA['financial_records_included']);
        $this->assertNotEmpty($bootA['trips']);

        $bootDriver = $this->registerDevice($a, 'driver');
        $driverBoot = $this->asDriverJson($a, 'GET', '/api/v1/sync/bootstrap', [], [
            'X-Sync-Device-Id' => (string) $bootDriver,
        ])->assertOk()->json('data');

        $this->assertSame('driver', $driverBoot['role']);
        foreach ($driverBoot['trips'] as $trip) {
            $this->assertArrayNotHasKey('freight_amount', $trip);
            $this->assertArrayNotHasKey('has_commercial', $trip);
        }

        // Cross-tenant device header must fail closed.
        $this->asOwnerJson($a, 'GET', '/api/v1/sync/bootstrap', [], [
            'X-Sync-Device-Id' => (string) $deviceB,
        ])->assertNotFound();
    }

    public function test_offline_trip_with_dependent_freight_and_expenses(): void
    {
        $ctx = $this->seedOperationalFleet('S5T');
        $deviceId = $this->registerDevice($ctx);
        $tripOp = (string) Str::uuid();
        $tripClient = (string) Str::uuid();
        $loadOp = (string) Str::uuid();
        $expenseOp = (string) Str::uuid();

        $push = $this->push($ctx, $deviceId, [
            [
                'operation_uuid' => $tripOp,
                'operation_type' => 'trip.create',
                'client_entity_uuid' => $tripClient,
                'payload' => [
                    'vehicle_id' => $ctx['vehicle']->id,
                    'driver_id' => $ctx['driver']->id,
                    'party_id' => $ctx['party']->id,
                    'freight_amount' => '5000.00',
                    'planned_start_date' => now()->toDateString(),
                ],
            ],
            [
                'operation_uuid' => $loadOp,
                'operation_type' => 'trip_load.create',
                'depends_on_operation_uuid' => $tripOp,
                'client_entity_uuid' => (string) Str::uuid(),
                'payload' => [
                    'trip_client_entity_uuid' => $tripClient,
                    'party_id' => $ctx['party']->id,
                    'freight_amount' => '2500.00',
                ],
            ],
            [
                'operation_uuid' => $expenseOp,
                'operation_type' => 'trip_expense.create',
                'depends_on_operation_uuid' => $tripOp,
                'client_entity_uuid' => (string) Str::uuid(),
                'payload' => [
                    'trip_client_entity_uuid' => $tripClient,
                    'expense_category_id' => $ctx['category']->id,
                    'amount' => '150.00',
                    'expense_date' => now()->toDateString(),
                ],
            ],
        ])->assertOk()->json('data');

        $this->assertSame(3, $push['summary']['applied']);
        $this->assertSame(1, Trip::query()->where('company_id', $ctx['company']->id)->count());
        $this->assertSame(1, TripExpense::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_duplicate_operation_replay_and_payload_conflict(): void
    {
        $ctx = $this->seedOperationalFleet('S5I');
        $deviceId = $this->registerDevice($ctx);
        $op = (string) Str::uuid();
        $client = (string) Str::uuid();
        $payload = [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '1000.00',
        ];

        $first = $this->push($ctx, $deviceId, [[
            'operation_uuid' => $op,
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $client,
            'payload' => $payload,
        ]])->assertOk()->json('data.results.0');

        $replay = $this->push($ctx, $deviceId, [[
            'operation_uuid' => $op,
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $client,
            'payload' => $payload,
        ]])->assertOk()->json('data.results.0');

        $this->assertTrue($replay['replayed']);
        $this->assertSame($first['server_entity_id'], $replay['server_entity_id']);
        $this->assertSame(1, Trip::query()->where('company_id', $ctx['company']->id)->count());

        $conflict = $this->push($ctx, $deviceId, [[
            'operation_uuid' => $op,
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $client,
            'payload' => array_merge($payload, ['freight_amount' => '2000.00']),
        ]])->assertOk()->json('data.results.0');

        $this->assertSame('conflict', $conflict['status']);
        $this->assertSame('sync_idempotency_payload_conflict', $conflict['error_code']);
        $this->assertSame(1, Trip::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_lost_response_retry_and_get_operation(): void
    {
        $ctx = $this->seedOperationalFleet('S5L');
        $deviceId = $this->registerDevice($ctx);
        $op = (string) Str::uuid();
        $client = (string) Str::uuid();
        $payload = [
            'operation_uuid' => $op,
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $client,
            'payload' => [
                'vehicle_id' => $ctx['vehicle']->id,
                'driver_id' => $ctx['driver']->id,
                'freight_amount' => '750.00',
            ],
        ];

        $this->push($ctx, $deviceId, [$payload])->assertOk();
        // Client lost the HTTP response — retry identical push.
        $retry = $this->push($ctx, $deviceId, [$payload])->assertOk()->json('data.results.0');
        $this->assertTrue($retry['replayed']);

        $this->asOwnerJson($ctx, 'GET', "/api/v1/sync/operations/{$op}", [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])
            ->assertOk()
            ->assertJsonPath('data.operation.status', 'applied');
    }

    public function test_incremental_pull_pagination_and_tombstones(): void
    {
        $ctx = $this->seedOperationalFleet('S5P');
        $deviceId = $this->registerDevice($ctx);
        $recorder = app(SyncChangeRecorder::class);

        for ($i = 0; $i < 3; $i++) {
            $recorder->record($ctx['company']->id, 'trip', 1000 + $i, 'upsert', $ctx['owner'], [
                'status' => 'assigned',
            ], (string) Str::uuid(), 1, driverVisible: true);
        }
        $recorder->record($ctx['company']->id, 'trip', 1000, 'visibility_revoke', $ctx['owner'], [
            'reason' => 'reassigned',
        ], null, 2, driverVisible: true, visibleToUserId: $ctx['driverUser']->id);

        $page1 = $this->asOwnerJson($ctx, 'GET', '/api/v1/sync/pull?limit=2&cursor=0', [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertOk()->json('data');

        $this->assertTrue($page1['has_more']);
        $this->assertCount(2, $page1['changes']);

        $page2 = $this->asOwnerJson($ctx, 'GET', '/api/v1/sync/pull?limit=10&cursor='.$page1['next_cursor'], [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertOk()->json('data');

        $this->assertFalse($page2['has_more']);
        $types = array_column($page2['changes'], 'change_type');
        $this->assertContains('visibility_revoke', $types);
    }

    public function test_cursor_expiration_requires_rebootstrap_preserving_pending_ops_note(): void
    {
        $ctx = $this->seedOperationalFleet('S5C');
        $deviceId = $this->registerDevice($ctx);

        $resp = $this->asOwnerJson($ctx, 'GET', '/api/v1/sync/pull?cursor=999999', [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertStatus(409)->json('error');

        $this->assertSame('sync_cursor_expired', $resp['code']);
        $this->assertTrue($resp['details']['preserve_pending_operations']);
        $this->assertTrue($resp['details']['rebootstrap']);
    }

    public function test_stale_version_and_active_trip_conflicts(): void
    {
        $ctx = $this->seedOperationalFleet('S5V');
        $deviceId = $this->registerDevice($ctx);
        $tripClient = (string) Str::uuid();

        $create = $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $tripClient,
            'payload' => [
                'vehicle_id' => $ctx['vehicle']->id,
                'driver_id' => $ctx['driver']->id,
                'freight_amount' => '100.00',
            ],
        ]])->assertOk()->json('data.results.0');

        $tripId = $create['server_entity_id'];

        $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip.start',
            'client_entity_uuid' => $tripClient,
            'expected_entity_version' => 1,
            'payload' => [
                'trip_id' => $tripId,
                'client_entity_uuid' => $tripClient,
                'odometer_start' => '1000.0',
            ],
        ]])->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $stale = $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip.complete',
            'expected_entity_version' => 1,
            'payload' => [
                'trip_id' => $tripId,
                'client_entity_uuid' => $tripClient,
                'odometer_end' => '1100.0',
            ],
        ]])->assertOk()->json('data.results.0');

        $this->assertSame('conflict', $stale['status']);
        $this->assertSame('sync_stale_version', $stale['error_code']);

        // Second overlapping in-progress trip on same vehicle.
        $other = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '50.00',
        ])->assertCreated()->json('data.trip.id');

        $overlap = $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip.start',
            'payload' => [
                'trip_id' => $other,
                'odometer_start' => '1005.0',
            ],
        ]])->assertOk()->json('data.results.0');

        $this->assertContains($overlap['status'], ['conflict', 'rejected', 'failed']);
        $this->assertTrue(in_array($overlap['error_code'], [
            'sync_active_trip_conflict', 'sync_trip_state_conflict', 'sync_operation_failed', 'sync_validation_failed',
        ], true) || str_contains((string) ($overlap['error_code'] ?? ''), 'conflict'));
    }

    public function test_closed_period_rejection(): void
    {
        $ctx = $this->seedOperationalFleet('S5Z');
        $deviceId = $this->registerDevice($ctx);
        $date = now()->toDateString();
        $period = app(AccountingPeriodService::class)->ensureMonthlyPeriod($ctx['company']->id, $date, $ctx['owner']);
        $period->forceFill(['status' => AccountingPeriodStatus::Locked])->save();

        $tripClient = (string) Str::uuid();
        $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $tripClient,
            'payload' => [
                'vehicle_id' => $ctx['vehicle']->id,
                'driver_id' => $ctx['driver']->id,
            ],
        ]])->assertOk();

        $result = $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip_expense.create',
            'payload' => [
                'trip_client_entity_uuid' => $tripClient,
                'expense_category_id' => $ctx['category']->id,
                'amount' => '10.00',
                'expense_date' => $date,
            ],
        ]])->assertOk()->json('data.results.0');

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('period_locked', $result['error_code']);
    }

    public function test_dependency_failure_retry_and_mixed_success_batch(): void
    {
        $ctx = $this->seedOperationalFleet('S5X');
        $deviceId = $this->registerDevice($ctx);
        $tripOp = (string) Str::uuid();
        $childOp = (string) Str::uuid();
        $tripClient = (string) Str::uuid();
        $orphanOp = (string) Str::uuid();
        $childPayload = [
            'trip_client_entity_uuid' => $tripClient,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '20.00',
            'expense_date' => now()->toDateString(),
        ];

        // Parent missing from this batch — child stays blocked.
        $blocked = $this->push($ctx, $deviceId, [
            [
                'operation_uuid' => $childOp,
                'operation_type' => 'trip_expense.create',
                'depends_on_operation_uuid' => $tripOp,
                'payload' => $childPayload,
            ],
            [
                'operation_uuid' => $orphanOp,
                'operation_type' => 'journal.create',
                'payload' => ['amount' => '1.00'],
            ],
        ])->assertOk()->json('data');

        $byUuid = collect($blocked['results'])->keyBy('operation_uuid');
        $this->assertSame('blocked_dependency', $byUuid[$childOp]['status']);
        $this->assertSame('rejected', $byUuid[$orphanOp]['status']);

        $this->push($ctx, $deviceId, [[
            'operation_uuid' => $tripOp,
            'operation_type' => 'trip.create',
            'client_entity_uuid' => $tripClient,
            'payload' => [
                'vehicle_id' => $ctx['vehicle']->id,
                'driver_id' => $ctx['driver']->id,
            ],
        ]])->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $retry = $this->push($ctx, $deviceId, [[
            'operation_uuid' => $childOp,
            'operation_type' => 'trip_expense.create',
            'depends_on_operation_uuid' => $tripOp,
            'payload' => $childPayload,
        ]])->assertOk()->json('data.results.0');

        $this->assertSame('applied', $retry['status']);
    }

    public function test_attachment_upload_retry(): void
    {
        Storage::fake('local');
        $ctx = $this->seedOperationalFleet('S5F');
        $deviceId = $this->registerDevice($ctx);
        $clientUuid = (string) Str::uuid();
        $file = UploadedFile::fake()->image('receipt.jpg', 100, 100);

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $first = $this->withHeaders([
            'X-Company-Id' => (string) $ctx['company']->id,
            'X-Sync-Device-Id' => (string) $deviceId,
            'Accept' => 'application/json',
        ])->post('/api/v1/sync/attachments', [
            'file' => $file,
            'client_attachment_uuid' => $clientUuid,
            'purpose' => 'sync_receipt',
        ])->assertCreated()->json('data.attachment');

        $this->assertFalse($first['replayed']);

        $file2 = UploadedFile::fake()->image('receipt.jpg', 100, 100);
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $second = $this->withHeaders([
            'X-Company-Id' => (string) $ctx['company']->id,
            'X-Sync-Device-Id' => (string) $deviceId,
            'Accept' => 'application/json',
        ])->post('/api/v1/sync/attachments', [
            'file' => $file2,
            'client_attachment_uuid' => $clientUuid,
            'purpose' => 'sync_receipt',
        ])->assertCreated()->json('data.attachment');

        $this->assertTrue($second['replayed']);
        $this->assertSame($first['attachment_id'], $second['attachment_id']);
        $this->assertSame(1, SyncAttachmentUpload::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_cross_tenant_operation_and_device_denial(): void
    {
        $a = $this->seedOperationalFleet('S5CA');
        $b = $this->seedOperationalFleet('S5CB');
        $deviceA = $this->registerDevice($a);

        $this->asOwnerJson($b, 'POST', '/api/v1/sync/push', [
            'operations' => [[
                'operation_uuid' => (string) Str::uuid(),
                'operation_type' => 'trip.create',
                'payload' => ['vehicle_id' => $a['vehicle']->id, 'driver_id' => $a['driver']->id],
            ]],
        ], ['X-Sync-Device-Id' => (string) $deviceA])->assertNotFound();

        $this->asOwnerJson($b, 'DELETE', '/api/v1/sync/devices/'.$deviceA)
            ->assertNotFound();
    }

    public function test_driver_financial_access_restricted_on_pull(): void
    {
        $ctx = $this->seedOperationalFleet('S5DF');
        $deviceId = $this->registerDevice($ctx, 'driver');
        app(SyncChangeRecorder::class)->record(
            $ctx['company']->id,
            'trip',
            55,
            'upsert',
            $ctx['owner'],
            ['status' => 'assigned', 'freight_amount' => '9999.00', 'profit' => '100.00'],
            (string) Str::uuid(),
            1,
            driverVisible: true,
            visibleToUserId: $ctx['driverUser']->id,
        );

        $pull = $this->asDriverJson($ctx, 'GET', '/api/v1/sync/pull?cursor=0', [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertOk()->json('data.changes.0.payload');

        $this->assertArrayNotHasKey('freight_amount', $pull);
        $this->assertArrayNotHasKey('profit', $pull);
    }

    public function test_historical_compensation_rate_preserved_across_sync(): void
    {
        $ctx = $this->seedOperationalFleet('S5H');
        $deviceId = $this->registerDevice($ctx);
        $rate = DriverCompensationRate::query()->create([
            'company_id' => $ctx['company']->id,
            'driver_id' => $ctx['driver']->id,
            'compensation_type' => DriverCompensationType::DailyRateDriver->value,
            'daily_wage_amount' => '1400.00',
            'effective_from' => now()->subMonths(2)->toDateString(),
            'created_by' => $ctx['owner']->id,
        ]);

        $this->push($ctx, $deviceId, [[
            'operation_uuid' => (string) Str::uuid(),
            'operation_type' => 'trip.create',
            'payload' => [
                'vehicle_id' => $ctx['vehicle']->id,
                'driver_id' => $ctx['driver']->id,
            ],
        ]])->assertOk();

        $fresh = $rate->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame('1400.00', (string) $fresh->daily_wage_amount);
        $this->assertSame(
            Carbon::parse((string) $rate->effective_from)->toDateString(),
            Carbon::parse((string) $fresh->effective_from)->toDateString(),
        );
    }

    public function test_mysql_concurrent_operation_replay_protection(): void
    {
        $ctx = $this->seedOperationalFleet('S5Q');
        $device = SyncDevice::query()->create([
            'company_id' => $ctx['company']->id,
            'user_id' => $ctx['owner']->id,
            'device_uuid' => (string) Str::uuid(),
            'status' => 'active',
            'protocol_version' => '1.0',
        ]);
        $opUuid = (string) Str::uuid();
        $hash = hash('sha256', json_encode(['x' => 1], JSON_THROW_ON_ERROR));

        // Independent DB transactions with lockForUpdate — sequential proof of
        // tenant-scoped unique + lock semantics. True multi-process stress is
        // not claimed on Windows PHPUnit (no pcntl workers in this gate).
        DB::transaction(function () use ($ctx, $device, $opUuid, $hash): void {
            $existing = SyncOperation::query()
                ->where('company_id', $ctx['company']->id)
                ->where('operation_uuid', $opUuid)
                ->lockForUpdate()
                ->first();
            $this->assertNull($existing);
            SyncOperation::query()->create([
                'company_id' => $ctx['company']->id,
                'user_id' => $ctx['owner']->id,
                'sync_device_id' => $device->id,
                'operation_uuid' => $opUuid,
                'operation_type' => 'trip.create',
                'payload_hash' => $hash,
                'payload' => ['x' => 1],
                'status' => 'applied',
                'http_status' => 200,
                'processed_at' => now(),
            ]);
        });

        DB::transaction(function () use ($ctx, $opUuid, $hash): void {
            $existing = SyncOperation::query()
                ->where('company_id', $ctx['company']->id)
                ->where('operation_uuid', $opUuid)
                ->lockForUpdate()
                ->first();
            $this->assertNotNull($existing);
            $this->assertSame($hash, $existing->payload_hash);
        });

        $this->assertSame(1, SyncOperation::query()
            ->where('company_id', $ctx['company']->id)
            ->where('operation_uuid', $opUuid)
            ->count());

        $this->expectException(QueryException::class);
        SyncOperation::query()->create([
            'company_id' => $ctx['company']->id,
            'user_id' => $ctx['owner']->id,
            'sync_device_id' => $device->id,
            'operation_uuid' => $opUuid,
            'operation_type' => 'trip.create',
            'payload_hash' => $hash,
            'payload' => ['x' => 1],
            'status' => 'applied',
        ]);
    }

    public function test_offline_entries_follow_the_online_rules(): void
    {
        $ctx = $this->seedOperationalFleet('S5R');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');
        $headers = ['X-Sync-Device-Id' => (string) $this->registerDevice($ctx, 'driver')];
        $push = fn (string $type, array $payload) => $this->asDriverJson($ctx, 'POST', '/api/v1/sync/push', [
            'operations' => [[
                'operation_uuid' => (string) Str::uuid(),
                'operation_type' => $type,
                'client_entity_uuid' => (string) Str::uuid(),
                'payload' => $payload,
            ]],
        ], $headers)->assertOk()->json('data.results.0');
        $expense = ['trip_id' => $trip, 'expense_category_id' => $ctx['category']->id, 'amount' => '120.00', 'expense_date' => '2026-12-01'];

        // A receipt that has not arrived is refused; a driver claim waits for office approval.
        $this->assertSame('sync_dependency_missing', $push('trip_expense.create', $expense + ['receipt_client_attachment_uuid' => (string) Str::uuid()])['error_code']);
        $this->assertSame('applied', $push('trip_expense.create', $expense)['status']);
        $this->assertSame(TripExpense::PENDING, TripExpense::query()->sole()->approval_status);

        $this->assertSame('sync_reference_missing', $push('trip_expense.create', ['expense_category_id' => 999999] + $expense)['error_code']);
        $again = ['operations' => [['operation_uuid' => (string) Str::uuid(), 'operation_type' => 'trip_expense.create', 'payload' => ['expense_category_id' => 999999] + $expense]]];
        $this->asDriverJson($ctx, 'POST', '/api/v1/sync/push', $again, $headers)->assertOk();
        $this->asDriverJson($ctx, 'POST', '/api/v1/sync/push', $again, $headers)->assertOk()
            ->assertJsonPath('data.results.0.replayed', true)
            ->assertJsonPath('data.results.0.result.message', 'A record this entry refers to was not found.');
        $this->assertSame('sync_forbidden', $push('trip.create', ['vehicle_id' => $ctx['vehicle']->id])['error_code']);
        $this->assertSame('sync_forbidden', $push('trip_advance.create', ['trip_id' => $trip, 'amount' => '500.00'])['error_code']);
        $this->assertSame('sync_forbidden', $push('trip.cancel', ['trip_id' => $trip])['error_code']);
    }

    public function test_forbidden_financial_ops_not_in_allowlist(): void
    {
        $ctx = $this->seedOperationalFleet('S5N');
        $deviceId = $this->registerDevice($ctx);

        foreach (['payment.post', 'capital.adjust', 'closing.finalize', 'distribution.post'] as $type) {
            $result = $this->push($ctx, $deviceId, [[
                'operation_uuid' => (string) Str::uuid(),
                'operation_type' => $type,
                'payload' => ['amount' => '1.00'],
            ]])->assertOk()->json('data.results.0');
            $this->assertSame('rejected', $result['status']);
            $this->assertSame('sync_operation_not_allowed', $result['error_code']);
        }
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function registerDevice(array $ctx, string $as = 'owner'): int
    {
        $payload = [
            'device_uuid' => (string) Str::uuid(),
            'device_name' => 'test-'.$as,
            'platform' => 'android',
        ];

        $response = match ($as) {
            'driver' => $this->asDriverJson($ctx, 'POST', '/api/v1/sync/devices', $payload),
            'staff' => $this->asStaffJson($ctx, 'POST', '/api/v1/sync/devices', $payload),
            default => $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', $payload),
        };

        return (int) $response->assertCreated()->json('data.device.id');
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  list<array<string, mixed>>  $operations
     */
    private function push(array $ctx, int $deviceId, array $operations): TestResponse
    {
        return $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/push', [
            'operations' => $operations,
        ], ['X-Sync-Device-Id' => (string) $deviceId]);
    }
}
