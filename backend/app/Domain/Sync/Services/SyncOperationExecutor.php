<?php

namespace App\Domain\Sync\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Accounting\Services\VehicleFixedExpenseService;
use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\OdometerService;
use App\Domain\Fuel\Services\DieselEntryService;
use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Shared\Support\TypedNumber;
use App\Domain\Sync\Enums\SyncOperationType;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncAttachmentUpload;
use App\Domain\Sync\Models\SyncEntityMap;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\AdvanceKind;
use App\Domain\Trips\Enums\AdvancePaymentMode;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Services\TripExpenseEntryService;
use App\Domain\Trips\Services\TripLifecycleService;
use App\Domain\Trips\Services\TripLoadService;
use App\Http\Controllers\Api\V1\Operations\TripController;
use App\Http\Controllers\Api\V1\Operations\TripLoadController;
use App\Models\User;
use App\Policies\DriverEntryPolicy;
use App\Support\BusinessDate;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Applies a single allowlisted offline operation via existing domain services.
 */
final class SyncOperationExecutor
{
    public function __construct(
        private readonly TripLifecycleService $trips,
        private readonly TripLoadService $loads,
        private readonly DieselEntryService $diesel,
        private readonly OdometerService $odometer,
        private readonly VehicleFixedExpenseService $fixedExpenses,
        private readonly AccountingPeriodService $periods,
        private readonly SyncChangeRecorder $changes,
        private readonly OperationalAccess $ops,
        private readonly TripExpenseEntryService $expenses,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    public function execute(
        SyncOperationType $type,
        array $payload,
        int $companyId,
        User $actor,
        ?string $clientEntityUuid,
        ?int $expectedVersion,
    ): array {
        $this->assertNotFinancialBypass($type);
        $this->assertPeriodWritableIfNeeded($companyId, $payload);

        return match ($type) {
            SyncOperationType::TripCreate => $this->tripCreate($payload, $companyId, $actor, $clientEntityUuid),
            SyncOperationType::TripStart => $this->tripLifecycle($payload, $companyId, $actor, 'start', $expectedVersion),
            SyncOperationType::TripComplete => $this->tripLifecycle($payload, $companyId, $actor, 'complete', $expectedVersion),
            SyncOperationType::TripCancel => $this->tripLifecycle($payload, $companyId, $actor, 'cancel', $expectedVersion),
            SyncOperationType::TripLoadCreate => $this->tripLoadCreate($payload, $companyId, $actor, $clientEntityUuid),
            SyncOperationType::DieselCreate => $this->dieselCreate($payload, $companyId, $actor, $clientEntityUuid),
            SyncOperationType::TripExpenseCreate => $this->tripExpenseCreate($payload, $companyId, $actor, $clientEntityUuid),
            SyncOperationType::VehicleExpenseEnter => $this->vehicleExpenseEnter($payload, $companyId, $actor, $clientEntityUuid),
            SyncOperationType::OdometerCreate => $this->odometerCreate($payload, $companyId, $actor, $clientEntityUuid),
            SyncOperationType::TripAdvanceCreate => $this->tripAdvanceCreate($payload, $companyId, $actor, $clientEntityUuid),
        };
    }

    private function assertNotFinancialBypass(SyncOperationType $type): void
    {
        // Explicit guard — allowlist already excludes journals/settlements/closing/distribution.
        $forbidden = [
            'journal.create', 'payment.post', 'capital.adjust', 'closing.finalize', 'distribution.post',
        ];
        if (in_array($type->value, $forbidden, true)) {
            throw new SyncException('Financial posting is not allowed via offline sync.', 'sync_financial_forbidden', 403);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertPeriodWritableIfNeeded(int $companyId, array $payload): void
    {
        $date = $payload['accounting_date']
            ?? $payload['expense_date']
            ?? $payload['filled_on']
            ?? $payload['payment_date']
            ?? null;
        if (! is_string($date) || $date === '') {
            return;
        }
        try {
            $this->periods->assertWritableForDate($companyId, $date);
        } catch (AccountingException $e) {
            throw new SyncException($e->getMessage(), $e->errorCode, $e->status);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function tripCreate(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        $this->authorize($this->ops->canManageTrips($actor));

        $data = Validator::make(TypedNumber::cleanFields($payload, TripController::NUMBERS), TripController::rules())->validate();
        $data['client_uuid'] = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());
        try {
            $trip = $this->trips->create($data, $actor, $companyId);
        } catch (CodedInvalidArgumentException $e) {
            // An input the person can correct: refused with its own code, not a conflict.
            throw $e;
        } catch (InvalidArgumentException $e) {
            throw $this->mapTripConflict($e);
        }

        $version = $this->changes->bumpMapVersion($companyId, 'trip', (string) $data['client_uuid'], (int) $trip->id, $actor);
        $this->changes->record(
            $companyId,
            'trip',
            (int) $trip->id,
            'upsert',
            $actor,
            ['status' => EnumValue::toString($trip->status) ?? 'unknown', 'vehicle_id' => $trip->vehicle_id],
            (string) $data['client_uuid'],
            $version,
            driverVisible: true,
            visibleToUserId: $this->ops->isDriver($actor) ? $actor->id : null,
        );

        return [
            'entity_type' => 'trip',
            'server_entity_id' => (int) $trip->id,
            'entity_version' => $version,
            'result' => [
                'trip_id' => $trip->id,
                'status' => EnumValue::toString($trip->status) ?? 'unknown',
                'client_entity_uuid' => $data['client_uuid'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function tripLifecycle(array $payload, int $companyId, User $actor, string $action, ?int $expectedVersion): array
    {
        $trip = $this->resolveTrip($companyId, $payload);
        if ($this->ops->isDriver($actor)) {
            $this->authorize($action !== 'cancel' && $this->ops->canUpdateOwnTripStatus($actor));
            $this->authorizeOwnTrip($trip, $actor);
        } else {
            $this->authorize($this->ops->canManageTrips($actor));
        }
        $this->assertExpectedVersion($companyId, 'trip', $trip, $expectedVersion, $payload);

        try {
            $trip = match ($action) {
                'start' => $this->trips->start($trip, $actor, $payload['odometer_start'] ?? null, $payload['reason'] ?? null),
                'complete' => $this->trips->complete($trip, $actor, $payload['odometer_end'] ?? null, $payload['reason'] ?? null),
                'cancel' => $this->trips->cancel($trip, $actor, $payload['reason'] ?? 'offline cancel'),
                default => throw new SyncException('Unknown trip lifecycle action.', 'sync_invalid_operation'),
            };
        } catch (InvalidArgumentException $e) {
            throw $this->mapTripConflict($e);
        } catch (Throwable $e) {
            if (str_contains(strtolower($e->getMessage()), 'overlap') || str_contains(strtolower($e->getMessage()), 'in_progress')) {
                throw new SyncException($e->getMessage(), 'sync_active_trip_conflict', 409);
            }
            throw $e;
        }

        $clientUuid = $this->clientUuidFor($companyId, 'trip', (int) $trip->id, $payload);
        $version = $this->changes->bumpMapVersion($companyId, 'trip', $clientUuid, (int) $trip->id, $actor);
        $this->changes->record($companyId, 'trip', (int) $trip->id, 'upsert', $actor, [
            'status' => EnumValue::toString($trip->status) ?? 'unknown',
        ], $clientUuid, $version, driverVisible: true);

        return [
            'entity_type' => 'trip',
            'server_entity_id' => (int) $trip->id,
            'entity_version' => $version,
            'result' => ['trip_id' => $trip->id, 'status' => EnumValue::toString($trip->status) ?? 'unknown'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function tripLoadCreate(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        $trip = $this->resolveTrip($companyId, $payload);
        $data = Validator::make(TypedNumber::cleanFields($payload, TripLoadController::NUMBERS), TripLoadController::rules())->validate();
        $data['client_uuid'] = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());
        if ($this->ops->isDriver($actor)) {
            $this->authorizeOwnTrip($trip, $actor);
        } else {
            $this->authorize($this->ops->canManageTrips($actor));
        }

        $load = $this->loads->create($trip, $data, $actor);
        $version = $this->changes->bumpMapVersion($companyId, 'trip_load', (string) $data['client_uuid'], (int) $load->id, $actor);
        $this->changes->record($companyId, 'trip_load', (int) $load->id, 'upsert', $actor, [
            'trip_id' => $trip->id,
        ], (string) $data['client_uuid'], $version, driverVisible: true);

        return [
            'entity_type' => 'trip_load',
            'server_entity_id' => (int) $load->id,
            'entity_version' => $version,
            'result' => ['trip_load_id' => $load->id, 'trip_id' => $trip->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function dieselCreate(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        $this->authorize($this->ops->canManageDiesel($actor));
        $data = $payload;
        $data['client_uuid'] = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());
        $data['receipt_attachment_id'] = $this->receiptId($payload, $companyId, $actor);
        if (! empty($payload['trip_client_entity_uuid'])) {
            $data['trip_id'] = $this->serverId($companyId, 'trip', (string) $payload['trip_client_entity_uuid']);
        }
        try {
            $entry = $this->diesel->create($data, $actor);
        } catch (InvalidArgumentException $e) {
            // A named refusal (odometer_too_low, rate_missing…) lets the phone point at the field to correct.
            throw new SyncException($e->getMessage(), $e instanceof CodedInvalidArgumentException ? $e->errorCode : 'sync_validation_failed', 422);
        }
        if ((int) $entry->company_id !== $companyId) {
            throw new SyncException('Cross-tenant diesel denied.', 'sync_tenant_denied', 403);
        }
        $version = $this->changes->bumpMapVersion($companyId, 'diesel_entry', (string) $data['client_uuid'], (int) $entry->id, $actor);
        $this->changes->record($companyId, 'diesel_entry', (int) $entry->id, 'upsert', $actor, [
            'trip_id' => $entry->trip_id,
            'vehicle_id' => $entry->vehicle_id,
        ], (string) $data['client_uuid'], $version, driverVisible: true);

        return [
            'entity_type' => 'diesel_entry',
            'server_entity_id' => (int) $entry->id,
            'entity_version' => $version,
            'result' => ['diesel_entry_id' => $entry->id, 'amount' => Money::toApiString($entry->amount)],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function tripExpenseCreate(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        $this->authorize($this->ops->canManageExpenses($actor));
        $trip = $this->resolveTrip($companyId, $payload);
        if ($this->ops->isDriver($actor)) {
            app(DriverEntryPolicy::class)->authorizeExpenseTrip($actor, $trip->id);
        }
        $uuid = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());

        $existing = TripExpense::query()
            ->where('company_id', $companyId)
            ->where('client_uuid', $uuid)
            ->first();
        if ($existing !== null) {
            if ($this->ops->isDriver($actor) && ($existing->created_by !== $actor->id || $existing->trip_id !== $trip->id)) {
                throw new SyncException('Expense outside driver scope.', 'sync_forbidden', 403);
            }

            return [
                'entity_type' => 'trip_expense',
                'server_entity_id' => (int) $existing->id,
                'entity_version' => (int) ($this->mapVersion($companyId, 'trip_expense', $uuid) ?? 1),
                'result' => ['trip_expense_id' => $existing->id, 'replayed' => true],
            ];
        }

        foreach (['expense_category_id', 'amount', 'expense_date'] as $field) {
            if (empty($payload[$field])) {
                throw new SyncException("{$field} is required.", 'sync_validation_failed', 422);
            }
        }
        $expense = $this->expenses->create([
            ...$payload,
            'trip_id' => $trip->id,
            'client_uuid' => $uuid,
            'receipt_attachment_id' => $this->receiptId($payload, $companyId, $actor),
        ], $actor);

        $version = $this->changes->bumpMapVersion($companyId, 'trip_expense', $uuid, (int) $expense->id, $actor);
        $this->changes->record($companyId, 'trip_expense', (int) $expense->id, 'upsert', $actor, [
            'trip_id' => $trip->id,
        ], $uuid, $version, driverVisible: true);

        return [
            'entity_type' => 'trip_expense',
            'server_entity_id' => (int) $expense->id,
            'entity_version' => $version,
            'result' => ['trip_expense_id' => $expense->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function vehicleExpenseEnter(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        if (! $this->ops->can($actor, 'expenses.enter') && ! $this->ops->can($actor, 'expenses.manage')) {
            throw new SyncException('Expense enter permission required.', 'sync_forbidden', 403);
        }
        $uuid = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());
        try {
            $row = $this->fixedExpenses->enter([
                ...$payload,
                'company_id' => $companyId,
                'client_uuid' => $uuid,
                'entry_source' => 'sync',
            ], $actor);
        } catch (AccountingException $e) {
            throw new SyncException($e->getMessage(), $e->errorCode, $e->status);
        }

        $version = $this->changes->bumpMapVersion($companyId, 'vehicle_fixed_expense', $uuid, (int) $row->id, $actor);
        $this->changes->record($companyId, 'vehicle_fixed_expense', (int) $row->id, 'upsert', $actor, [
            'status' => $row->status,
        ], $uuid, $version, driverVisible: false);

        return [
            'entity_type' => 'vehicle_fixed_expense',
            'server_entity_id' => (int) $row->id,
            'entity_version' => $version,
            'result' => [
                'vehicle_fixed_expense_id' => $row->id,
                'status' => $row->status,
                'journal_entry_id' => null,
                'note' => 'Draft only — financial posting requires expenses.post',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function odometerCreate(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        $this->authorize($this->ops->canManageTrips($actor) || $this->ops->can($actor, 'diesel.manage'));
        $vehicle = Vehicle::query()
            ->where('company_id', $companyId)
            ->whereKey($payload['vehicle_id'])
            ->firstOrFail();
        $recordedAt = isset($payload['recorded_at'])
            ? Carbon::parse((string) $payload['recorded_at'])
            : now();
        $isCorrection = ! empty($payload['correction_reason']);
        try {
            $log = $this->odometer->record(
                $vehicle,
                (string) $payload['reading'],
                $recordedAt,
                OdometerSource::Manual,
                $actor,
                null,
                $isCorrection,
                $payload['correction_reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            // A named refusal (odometer_too_low, rate_missing…) lets the phone point at the field to correct.
            throw new SyncException($e->getMessage(), $e instanceof CodedInvalidArgumentException ? $e->errorCode : 'sync_validation_failed', 422);
        }
        $uuid = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());
        $version = $this->changes->bumpMapVersion($companyId, 'odometer_log', $uuid, (int) $log->id, $actor);
        $this->changes->record($companyId, 'odometer_log', (int) $log->id, 'upsert', $actor, [
            'vehicle_id' => $vehicle->id,
        ], $uuid, $version, driverVisible: true);

        return [
            'entity_type' => 'odometer_log',
            'server_entity_id' => (int) $log->id,
            'entity_version' => $version,
            'result' => ['odometer_log_id' => $log->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{entity_type: string, server_entity_id: int, entity_version: int, result: array<string, mixed>}
     */
    private function tripAdvanceCreate(array $payload, int $companyId, User $actor, ?string $clientUuid): array
    {
        $this->authorize($this->ops->canManageTrips($actor) && $this->ops->canReadCommercial($actor));
        $trip = $this->resolveTrip($companyId, $payload);
        if ($trip->status === TripStatus::Cancelled) {
            throw new SyncException('Cannot add advance to cancelled trip.', 'sync_validation_failed', 422);
        }
        $uuid = $clientUuid ?? ($payload['client_uuid'] ?? (string) Str::uuid());
        $mapped = SyncEntityMap::query()
            ->where('company_id', $companyId)
            ->where('entity_type', 'trip_advance')
            ->where('client_entity_uuid', $uuid)
            ->first();
        if ($mapped !== null) {
            return [
                'entity_type' => 'trip_advance',
                'server_entity_id' => (int) $mapped->server_entity_id,
                'entity_version' => (int) $mapped->entity_version,
                'result' => ['trip_advance_id' => $mapped->server_entity_id, 'replayed' => true],
            ];
        }

        $advance = TripAdvance::query()->create([
            'company_id' => $companyId,
            'trip_id' => $trip->id,
            'driver_id' => $payload['driver_id'] ?? $trip->driver_id,
            'advance_kind' => $payload['advance_kind'] ?? AdvanceKind::Initial->value,
            'amount' => Money::normalize((string) $payload['amount']),
            'payment_mode' => $payload['payment_mode'] ?? AdvancePaymentMode::Cash->value,
            'advance_date' => $payload['advance_date'] ?? BusinessDate::today(),
            'notes' => $payload['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $version = $this->changes->bumpMapVersion($companyId, 'trip_advance', $uuid, (int) $advance->id, $actor);
        $this->changes->record($companyId, 'trip_advance', (int) $advance->id, 'upsert', $actor, [
            'trip_id' => $trip->id,
        ], $uuid, $version, driverVisible: true);

        return [
            'entity_type' => 'trip_advance',
            'server_entity_id' => (int) $advance->id,
            'entity_version' => $version,
            'result' => ['trip_advance_id' => $advance->id, 'note' => 'Silak advance — journals only via authorized accounting APIs'],
        ];
    }

    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException;
        }
    }

    private function authorizeOwnTrip(Trip $trip, User $actor): void
    {
        $driverId = $this->ops->driverProfileId($actor);
        $this->authorize($driverId !== null && $trip->driver_id === $driverId);
    }

    /**
     * A receipt captured offline is uploaded first; the operation names it by the device's own id,
     * so the queued payload never changes between retries.
     *
     * @param  array<string, mixed>  $payload
     */
    private function receiptId(array $payload, int $companyId, User $actor): ?int
    {
        if (empty($payload['receipt_client_attachment_uuid'])) {
            return isset($payload['receipt_attachment_id']) ? (int) $payload['receipt_attachment_id'] : null;
        }
        $id = SyncAttachmentUpload::query()
            ->where('company_id', $companyId)
            ->where('user_id', $actor->id)
            ->where('client_attachment_uuid', (string) $payload['receipt_client_attachment_uuid'])
            ->where('status', 'stored')
            ->value('attachment_id');
        if ($id === null) {
            throw new SyncException('Receipt has not been uploaded yet.', 'sync_dependency_missing', 422);
        }

        return (int) $id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveTrip(int $companyId, array $payload): Trip
    {
        if (! empty($payload['trip_id'])) {
            return Trip::query()->where('company_id', $companyId)->whereKey($payload['trip_id'])->firstOrFail();
        }
        if (! empty($payload['trip_client_entity_uuid'])) {
            $id = $this->serverId($companyId, 'trip', (string) $payload['trip_client_entity_uuid']);

            return Trip::query()->where('company_id', $companyId)->whereKey($id)->firstOrFail();
        }
        throw new SyncException('trip_id or trip_client_entity_uuid required.', 'sync_parent_missing', 422);
    }

    private function serverId(int $companyId, string $type, string $clientUuid): int
    {
        $map = SyncEntityMap::query()
            ->where('company_id', $companyId)
            ->where('entity_type', $type)
            ->where('client_entity_uuid', $clientUuid)
            ->first();
        if ($map === null) {
            throw new SyncException("Parent {$type} not synchronized yet.", 'sync_dependency_missing', 422);
        }

        return (int) $map->server_entity_id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertExpectedVersion(int $companyId, string $type, Trip $trip, ?int $expected, array $payload): void
    {
        if ($expected === null) {
            return;
        }
        $clientUuid = $this->clientUuidFor($companyId, $type, (int) $trip->id, $payload);
        $current = $this->mapVersion($companyId, $type, $clientUuid) ?? 1;
        if ((int) $current !== (int) $expected) {
            throw new SyncException(
                'Stale entity version.',
                'sync_stale_version',
                409,
                ['expected' => $expected, 'server_version' => $current],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function clientUuidFor(int $companyId, string $type, int $serverId, array $payload): string
    {
        if (! empty($payload['client_entity_uuid'])) {
            return (string) $payload['client_entity_uuid'];
        }
        if (! empty($payload['trip_client_entity_uuid']) && $type === 'trip') {
            return (string) $payload['trip_client_entity_uuid'];
        }
        $map = SyncEntityMap::query()
            ->where('company_id', $companyId)
            ->where('entity_type', $type)
            ->where('server_entity_id', $serverId)
            ->first();

        return $map !== null ? (string) $map->client_entity_uuid : (string) Str::uuid();
    }

    private function mapVersion(int $companyId, string $type, string $clientUuid): ?int
    {
        $v = SyncEntityMap::query()
            ->where('company_id', $companyId)
            ->where('entity_type', $type)
            ->where('client_entity_uuid', $clientUuid)
            ->value('entity_version');

        return $v !== null ? (int) $v : null;
    }

    private function mapTripConflict(InvalidArgumentException $e): SyncException
    {
        $msg = $e->getMessage();
        $code = 'sync_trip_state_conflict';
        if (str_contains(strtolower($msg), 'overlap') || str_contains(strtolower($msg), 'in_progress')) {
            $code = 'sync_active_trip_conflict';
        }

        return new SyncException($msg, $code, 409);
    }
}
