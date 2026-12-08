<?php

namespace App\Domain\Sync\Services;

use App\Domain\Accounting\Models\VehicleFixedExpense;
use App\Domain\Fleet\Models\VehicleOdometerLog;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\SaaS\Exceptions\SaaSException as SaaSEntitlementException;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Support\FeatureAccessRules;
use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Sync\Enums\SyncOperationStatus;
use App\Domain\Sync\Enums\SyncOperationType;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncConflict;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Sync\Models\SyncOperation;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Models\TripLoad;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

final class SyncPushService
{
    public const MAX_BATCH = 50;

    public function __construct(
        private readonly SyncOperationExecutor $executor,
        private readonly AuditLogger $auditLogger,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $operations
     * @return array{results: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function push(int $companyId, User $actor, SyncDevice $device, array $operations): array
    {
        if (count($operations) > self::MAX_BATCH) {
            throw new SyncException('Batch exceeds maximum of '.self::MAX_BATCH.' operations.', 'sync_batch_too_large', 422);
        }

        // Entitlement gate: reject apply when subscription inactive; never delete pending client ops.
        try {
            $this->entitlements->assertFeature($companyId, 'sync.offline');
        } catch (SaaSEntitlementException $e) {
            throw new SyncException(
                $e->getMessage(),
                $e->errorCode,
                $e->status,
                array_merge($e->details, [
                    'preserve_pending_operations' => true,
                    'preserve_attachments' => true,
                    'retry_after_renewal' => true,
                ]),
            );
        }

        // Dependency-aware order: parents before children (stable sort by depends_on then input order).
        $indexed = [];
        foreach ($operations as $i => $op) {
            $indexed[] = ['i' => $i, 'op' => $op];
        }
        usort($indexed, function (array $a, array $b): int {
            $ad = $a['op']['depends_on_operation_uuid'] ?? null;
            $bd = $b['op']['depends_on_operation_uuid'] ?? null;
            if ($ad === null && $bd !== null) {
                return -1;
            }
            if ($ad !== null && $bd === null) {
                return 1;
            }

            return $a['i'] <=> $b['i'];
        });

        $results = [];
        $summary = ['applied' => 0, 'conflict' => 0, 'rejected' => 0, 'blocked_dependency' => 0, 'failed' => 0, 'replayed' => 0];

        foreach ($indexed as $item) {
            $result = $this->processOne($companyId, $actor, $device, $item['op']);
            $results[] = $result;
            $status = $result['status'];
            if (($result['replayed'] ?? false) === true) {
                $summary['replayed']++;
            }
            if (isset($summary[$status])) {
                $summary[$status]++;
            } else {
                $summary['failed']++;
            }
        }

        $this->auditLogger->log('sync.push.batch', $actor, $companyId, $device, [
            'count' => count($operations),
            'summary' => $summary,
        ]);

        return ['results' => $results, 'summary' => $summary];
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, mixed>
     */
    private function processOne(int $companyId, User $actor, SyncDevice $device, array $op): array
    {
        $uuid = (string) ($op['operation_uuid'] ?? '');
        if ($uuid === '') {
            return $this->rejectInline(null, 'sync_operation_uuid_required', 'operation_uuid is required.', 422);
        }

        $typeRaw = (string) ($op['operation_type'] ?? '');
        $type = SyncOperationType::tryFrom($typeRaw);
        if ($type === null || ! $type->isAllowedOffline()) {
            return $this->rejectInline($uuid, 'sync_operation_not_allowed', 'Operation type not in offline allowlist.', 403);
        }

        $payload = is_array($op['payload'] ?? null) ? $op['payload'] : [];
        $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($companyId, $actor, $device, $uuid, $type, $payload, $payloadHash, $op) {
            $existing = SyncOperation::query()
                ->where('company_id', $companyId)
                ->where('operation_uuid', $uuid)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $access = app(OperationalAccess::class);
                if ($access->isDriver($actor)) {
                    if ($existing->user_id !== $actor->id) {
                        return $this->rejectInline($uuid, 'sync_forbidden', 'Operation outside driver scope.', 403);
                    }
                    $driverId = $access->driverProfileId($actor);
                    $visible = match ($existing->entity_type) {
                        'diesel_entry' => DieselEntry::visibleToDriver($driverId),
                        'trip_expense' => TripExpense::visibleToDriver($actor, $driverId),
                        default => null,
                    };
                    if ($visible && $existing->server_entity_id && ! $visible->whereKey($existing->server_entity_id)->exists()) {
                        return $this->rejectInline($uuid, 'sync_forbidden', 'Entry outside driver scope.', 403);
                    }
                }
                if ($existing->payload_hash !== $payloadHash) {
                    $this->openConflict($companyId, $actor, $existing, 'sync_idempotency_payload_conflict', [
                        'message' => 'Same operation UUID with a different payload.',
                    ], ['retry_with_new_uuid', 'review']);

                    return [
                        'operation_uuid' => $uuid,
                        'status' => SyncOperationStatus::Conflict->value,
                        'error_code' => 'sync_idempotency_payload_conflict',
                        'http_status' => 409,
                        'result' => $existing->result,
                        'replayed' => false,
                    ];
                }

                // Allow blocked_dependency / failed retries with identical payload once parent is ready.
                if (! in_array($existing->status, [
                    SyncOperationStatus::BlockedDependency,
                    SyncOperationStatus::Failed,
                ], true)) {
                    return [
                        'operation_uuid' => $uuid,
                        'status' => $existing->status->value,
                        'error_code' => $existing->error_code,
                        'http_status' => $existing->http_status,
                        // A refusal whose first reply was lost must still carry its reason.
                        'result' => $existing->error_message === null
                            ? $existing->result
                            : [...($existing->result ?? []), 'message' => $existing->error_message],
                        'server_entity_id' => $existing->server_entity_id,
                        'entity_version' => $existing->resulting_entity_version,
                        'replayed' => true,
                    ];
                }

                $row = $existing;
            } else {
                $row = SyncOperation::query()->create([
                    'company_id' => $companyId,
                    'user_id' => $actor->id,
                    'sync_device_id' => $device->id,
                    'operation_uuid' => $uuid,
                    'operation_type' => $type->value,
                    'payload_hash' => $payloadHash,
                    'payload' => $payload,
                    'depends_on_operation_uuid' => $op['depends_on_operation_uuid'] ?? null,
                    'client_entity_uuid' => $op['client_entity_uuid'] ?? null,
                    'entity_type' => $op['entity_type'] ?? null,
                    'expected_entity_version' => $op['expected_entity_version'] ?? null,
                    'status' => SyncOperationStatus::Pending,
                ]);
            }

            $dependsOn = $op['depends_on_operation_uuid'] ?? $row->depends_on_operation_uuid;
            if (is_string($dependsOn) && $dependsOn !== '') {
                $parent = SyncOperation::query()
                    ->where('company_id', $companyId)
                    ->where('operation_uuid', $dependsOn)
                    ->first();
                if ($parent === null || $parent->status !== SyncOperationStatus::Applied) {
                    $row->forceFill([
                        'status' => SyncOperationStatus::BlockedDependency,
                        'http_status' => 422,
                        'error_code' => 'sync_dependency_blocked',
                        'error_message' => 'Parent operation missing or not applied.',
                        'depends_on_operation_uuid' => $dependsOn,
                        'processed_at' => now(),
                    ])->save();

                    return [
                        'operation_uuid' => $uuid,
                        'status' => $row->status->value,
                        'error_code' => $row->error_code,
                        'http_status' => 422,
                        'result' => null,
                        'replayed' => false,
                    ];
                }
            }

            $row->forceFill(['status' => SyncOperationStatus::Pending, 'error_code' => null, 'error_message' => null])->save();

            // The entry's own feature, as it stands now. Failed, not rejected: the app keeps it waiting
            // and it applies unchanged if the feature is switched on again.
            $features = FeatureAccessRules::forSyncOperation($type);
            try {
                if ($features !== []) {
                    $this->entitlements->assertAnyFeature($companyId, $features);
                }
            } catch (SaaSEntitlementException $e) {
                $row->forceFill([
                    'status' => SyncOperationStatus::Failed,
                    'http_status' => $e->status,
                    'error_code' => $e->errorCode,
                    'error_message' => $e->getMessage(),
                    'processed_at' => now(),
                ])->save();

                return [
                    'operation_uuid' => $uuid,
                    'status' => SyncOperationStatus::Failed->value,
                    'error_code' => $e->errorCode,
                    'http_status' => $e->status,
                    'result' => ['message' => $e->getMessage(), 'details' => $e->details],
                    'replayed' => false,
                ];
            }

            try {
                $applied = $this->executor->execute(
                    $type,
                    $payload,
                    $companyId,
                    $actor,
                    isset($op['client_entity_uuid']) ? (string) $op['client_entity_uuid'] : null,
                    isset($op['expected_entity_version']) ? (int) $op['expected_entity_version'] : null,
                );
                $row->forceFill([
                    'status' => SyncOperationStatus::Applied,
                    'http_status' => 200,
                    'result' => $applied['result'],
                    'server_entity_id' => $applied['server_entity_id'],
                    'resulting_entity_version' => $applied['entity_version'],
                    'entity_type' => $applied['entity_type'],
                    'processed_at' => now(),
                ])->save();
                $this->recordActivity($type, $actor, $companyId, (int) $applied['server_entity_id']);

                return [
                    'operation_uuid' => $uuid,
                    'status' => SyncOperationStatus::Applied->value,
                    'http_status' => 200,
                    'result' => $applied['result'],
                    'server_entity_id' => $applied['server_entity_id'],
                    'entity_version' => $applied['entity_version'],
                    'replayed' => false,
                ];
            } catch (AuthorizationException $e) {
                $row->forceFill(['status' => SyncOperationStatus::Rejected, 'http_status' => 403, 'error_code' => 'sync_forbidden', 'processed_at' => now()])->save();

                return $this->rejectInline($uuid, 'sync_forbidden', 'Entry outside driver scope.', 403);
            } catch (SyncException|DomainConflictException|ModelNotFoundException|ValidationException|InvalidArgumentException $caught) {
                $e = match (true) {
                    $caught instanceof SyncException => $caught,
                    $caught instanceof DomainConflictException => new SyncException($caught->getMessage(), $caught->errorCode, $caught->status()),
                    $caught instanceof ModelNotFoundException => new SyncException('A record this entry refers to was not found.', 'sync_reference_missing', 422),
                    $caught instanceof CodedInvalidArgumentException => new SyncException($caught->getMessage(), $caught->errorCode, 422),
                    default => new SyncException($caught->getMessage(), 'sync_validation_failed', 422),
                };
                $status = in_array($e->errorCode, [
                    'sync_stale_version', 'sync_active_trip_conflict', 'sync_trip_state_conflict',
                    'sync_idempotency_payload_conflict',
                ], true) ? SyncOperationStatus::Conflict : SyncOperationStatus::Rejected;

                $row->forceFill([
                    'status' => $status,
                    'http_status' => $e->status,
                    'error_code' => $e->errorCode,
                    'error_message' => $e->getMessage(),
                    'result' => ['details' => $e->details],
                    'processed_at' => now(),
                ])->save();

                if ($status === SyncOperationStatus::Conflict) {
                    $this->openConflict($companyId, $actor, $row, $e->errorCode, [
                        'message' => $e->getMessage(),
                        'details' => $e->details,
                    ], $this->resolutionsFor($e->errorCode));
                }

                return [
                    'operation_uuid' => $uuid,
                    'status' => $status->value,
                    'error_code' => $e->errorCode,
                    'http_status' => $e->status,
                    'result' => ['message' => $e->getMessage(), 'details' => $e->details],
                    'replayed' => false,
                ];
            } catch (Throwable $e) {
                $row->forceFill([
                    'status' => SyncOperationStatus::Failed,
                    'http_status' => 500,
                    'error_code' => 'sync_operation_failed',
                    'error_message' => 'Operation failed.',
                    'processed_at' => now(),
                ])->save();

                return [
                    'operation_uuid' => $uuid,
                    'status' => SyncOperationStatus::Failed->value,
                    'error_code' => 'sync_operation_failed',
                    'http_status' => 500,
                    'result' => null,
                    'replayed' => false,
                ];
            }
        });
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  list<string>  $resolutions
     */
    private function openConflict(
        int $companyId,
        User $actor,
        SyncOperation $operation,
        string $code,
        array $details,
        array $resolutions,
    ): void {
        SyncConflict::query()->create([
            'company_id' => $companyId,
            'user_id' => $actor->id,
            'sync_operation_id' => $operation->id,
            'operation_uuid' => $operation->operation_uuid,
            'conflict_code' => $code,
            'entity_type' => $operation->entity_type,
            'entity_id' => $operation->server_entity_id,
            'safe_details' => $details,
            'supported_resolutions' => $resolutions,
            'status' => 'open',
        ]);
    }

    /**
     * @return list<string>
     */
    private function resolutionsFor(string $code): array
    {
        return match ($code) {
            'sync_stale_version' => ['pull_latest', 'discard_local', 'review'],
            'sync_active_trip_conflict' => ['complete_or_cancel_existing', 'review'],
            'sync_idempotency_payload_conflict' => ['retry_with_new_uuid', 'review'],
            'period_locked' => ['wait_for_reopen', 'review'],
            default => ['review'],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function rejectInline(?string $uuid, string $code, string $message, int $status): array
    {
        return [
            'operation_uuid' => $uuid,
            'status' => SyncOperationStatus::Rejected->value,
            'error_code' => $code,
            'http_status' => $status,
            'result' => ['message' => $message],
            'replayed' => false,
        ];
    }

    /** An entry made without a connection appears in the company's history like any other, under who made it. */
    private function recordActivity(SyncOperationType $type, User $actor, int $companyId, int $id): void
    {
        [$action, $model] = match ($type) {
            SyncOperationType::TripCreate => ['trip.created', Trip::class],
            SyncOperationType::TripStart => ['trip.start', Trip::class],
            SyncOperationType::TripComplete => ['trip.complete', Trip::class],
            SyncOperationType::TripCancel => ['trip.cancelled', Trip::class],
            SyncOperationType::TripLoadCreate => ['trip_load.created', TripLoad::class],
            SyncOperationType::DieselCreate => ['diesel.created', DieselEntry::class],
            SyncOperationType::TripExpenseCreate => ['trip_expense.created', TripExpense::class],
            SyncOperationType::VehicleExpenseEnter => ['vehicle_fixed_expense.entered', VehicleFixedExpense::class],
            SyncOperationType::OdometerCreate => ['odometer.recorded', VehicleOdometerLog::class],
            SyncOperationType::TripAdvanceCreate => ['trip.advance_created', TripAdvance::class],
        };
        $record = $model::query()->find($id);
        $this->auditLogger->log($action, $actor, $companyId, $record, ['via' => 'offline']);
    }
}
