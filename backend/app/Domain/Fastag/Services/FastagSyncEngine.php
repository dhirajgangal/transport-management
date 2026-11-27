<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Fastag\Dto\NormalizedFastagTransaction;
use App\Domain\Fastag\Enums\FastagReconciliationStatus;
use App\Domain\Fastag\Models\FastagConnection;
use App\Domain\Fastag\Models\FastagStagedTransaction;
use App\Domain\Fastag\Models\FastagSyncRun;
use App\Domain\Fastag\Providers\FastagProviderRegistry;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Provider sync → durable staging only. Never auto-journals. Test provider only in 6.2B.
 */
final class FastagSyncEngine
{
    public function __construct(
        private readonly FastagProviderRegistry $registry,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
        private readonly FastagVehicleMatchService $vehicleMatch,
        private readonly FastagTransactionNormalizer $normalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function syncConnection(int $companyId, int $connectionId, User $actor, array $options = []): FastagSyncRun
    {
        // Live bank auto_sync remains planned. Runtime sync uses synthetic/test entitlement only.
        $this->entitlements->assertFeature($companyId, 'fastag.sync.synthetic');

        return DB::transaction(function () use ($companyId, $connectionId, $actor, $options) {
            $connection = FastagConnection::query()
                ->where('company_id', $companyId)
                ->whereKey($connectionId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $connection->isVerified()) {
                throw new AccountingException('Connection must be verified before sync.', 'fastag_sync_not_verified', 422);
            }

            $idem = $options['idempotency_key'] ?? null;
            if (is_string($idem) && $idem !== '') {
                $existing = FastagSyncRun::query()
                    ->where('company_id', $companyId)
                    ->where('idempotency_key', $idem)
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            // Prevent duplicate concurrent sync jobs for the same connection.
            $lockedAt = $connection->sync_locked_at;
            if ($lockedAt !== null) {
                $lockedCarbon = $lockedAt instanceof CarbonInterface
                    ? $lockedAt
                    : CarbonImmutable::parse((string) $lockedAt);
                if ($lockedCarbon->gt(now()->subMinutes(5))) {
                    throw new AccountingException('Sync already in progress for this connection.', 'fastag_sync_in_progress', 409);
                }
            }

            $lockToken = (string) Str::uuid();
            $connection->update([
                'sync_locked_at' => now(),
                'sync_lock_token' => $lockToken,
            ]);

            $run = FastagSyncRun::query()->create([
                'company_id' => $companyId,
                'fastag_connection_id' => $connection->id,
                'run_type' => 'sync',
                'status' => 'running',
                'fetched_count' => 0,
                'staged_count' => 0,
                'duplicate_count' => 0,
                'journal_created_count' => 0,
                'retry_count' => (int) ($options['retry_count'] ?? 0),
                'cursor' => $connection->sync_cursor,
                'idempotency_key' => $idem,
                'started_at' => now(),
                'created_by' => $actor->id,
            ]);

            try {
                $provider = $connection->provider;
                $adapter = $this->registry->adapterFor((string) $provider->code);
                $cursor = $connection->sync_cursor;
                $fetched = 0;
                $staged = 0;
                $dupes = 0;
                $pages = 0;
                $maxPages = (int) ($options['max_pages'] ?? 5);
                $nextCursor = null;

                do {
                    $result = $adapter->retrieveTransactions($connection, [
                        'cursor' => $cursor,
                        'page_size' => (int) ($options['page_size'] ?? 50),
                    ]);
                    $pages++;
                    /** @var list<NormalizedFastagTransaction> $txns */
                    $txns = $result['transactions'] ?? [];
                    $nextCursor = $result['next_cursor'] ?? null;

                    foreach ($txns as $txn) {
                        $fetched++;
                        $arr = $txn instanceof NormalizedFastagTransaction ? $txn->toArray() : (array) $txn;
                        $created = $this->stageNormalized($companyId, $connection, $run, $arr);
                        if ($created) {
                            $staged++;
                        } else {
                            $dupes++;
                        }
                    }

                    // Advance cursor only after durable staging of this page.
                    if ($nextCursor !== null) {
                        $connection->update(['sync_cursor' => $nextCursor]);
                        $cursor = $nextCursor;
                    }
                } while ($nextCursor !== null && $pages < $maxPages);

                $connection->update([
                    'sync_cursor' => $nextCursor ?? $connection->sync_cursor,
                    'last_successful_sync_at' => now(),
                    'sync_locked_at' => null,
                    'sync_lock_token' => null,
                    'last_error_code' => null,
                    'last_error_message' => null,
                ]);

                $run->update([
                    'status' => 'completed',
                    'fetched_count' => $fetched,
                    'staged_count' => $staged,
                    'duplicate_count' => $dupes,
                    'journal_created_count' => 0,
                    'next_cursor' => $nextCursor,
                    'cursor' => $connection->sync_cursor,
                    'finished_at' => now(),
                    'summary' => [
                        'pages' => $pages,
                        'journals_created' => 0,
                        'provider' => $provider->code,
                        'live_bank' => false,
                    ],
                ]);

                $this->audit->log('fastag.sync.completed', $actor, $companyId, $run, [
                    'fetched' => $fetched,
                    'staged' => $staged,
                    'journals' => 0,
                ]);

                return $run->fresh();
            } catch (\Throwable $e) {
                $connection->update([
                    'sync_locked_at' => null,
                    'sync_lock_token' => null,
                    'last_error_code' => 'fastag_sync_failed',
                    'last_error_message' => $e->getMessage(),
                ]);
                $run->update([
                    'status' => 'failed',
                    'error_code' => 'fastag_sync_failed',
                    'error_message' => $e->getMessage(),
                    'finished_at' => now(),
                    'journal_created_count' => 0,
                ]);
                if ($e instanceof AccountingException) {
                    throw $e;
                }
                throw new AccountingException('Sync failed: '.$e->getMessage(), 'fastag_sync_failed', 422);
            }
        });
    }

    /**
     * @return list<FastagSyncRun>
     */
    public function listRuns(int $companyId, ?int $connectionId = null): array
    {
        $q = FastagSyncRun::query()->where('company_id', $companyId)->orderByDesc('id')->limit(100);
        if ($connectionId !== null) {
            $q->where('fastag_connection_id', $connectionId);
        }

        return $q->get()->all();
    }

    /**
     * @param  array<string, mixed>  $arr
     */
    private function stageNormalized(
        int $companyId,
        FastagConnection $connection,
        FastagSyncRun $run,
        array $arr,
    ): bool {
        $extId = (string) ($arr['external_transaction_id'] ?? '');
        if ($extId === '') {
            return false;
        }

        $providerCode = (string) ($arr['provider_code'] ?? $connection->provider->code ?? 'test');
        $accountRef = (string) ($arr['provider_account_ref'] ?? 'unknown');

        $exists = FastagStagedTransaction::query()
            ->where('company_id', $companyId)
            ->where('channel', 'bank_api')
            ->where('provider_code', $providerCode)
            ->where('provider_account_ref', $accountRef)
            ->where('external_transaction_id', $extId)
            ->lockForUpdate()
            ->exists();
        if ($exists) {
            return false;
        }

        $regNorm = $this->normalizer->normalizeRegistration($arr['vehicle_registration'] ?? null);
        $vehicle = $this->vehicleMatch->matchRegistration($companyId, $regNorm, null);
        $trip = $this->vehicleMatch->suggestTrip(
            $companyId,
            $vehicle['vehicle_id'],
            $arr['transaction_at'] ?? null,
        );

        $fp = hash('sha256', implode('|', [
            $companyId, 'bank_api', $providerCode, $accountRef, $extId,
        ]));

        FastagStagedTransaction::query()->create([
            'company_id' => $companyId,
            'fastag_sync_run_id' => $run->id,
            'fastag_connection_id' => $connection->id,
            'channel' => 'bank_api',
            'provider_code' => $providerCode,
            'provider_account_ref' => $accountRef,
            'external_transaction_id' => $extId,
            'external_tag_id' => $arr['external_tag_id'] ?? null,
            'vehicle_registration_raw' => $arr['vehicle_registration'] ?? null,
            'vehicle_registration_normalized' => $regNorm,
            'matched_vehicle_id' => $vehicle['vehicle_id'],
            'vehicle_match_status' => $vehicle['status'],
            'suggested_trip_id' => $trip['trip_id'],
            'plaza_id' => $arr['plaza_id'] ?? null,
            'plaza_name' => $arr['plaza_name'] ?? null,
            'transaction_type' => $this->normalizer->normalizeType((string) ($arr['transaction_type'] ?? 'unknown')),
            'amount' => $arr['amount'] ?? '0.00',
            'currency' => $arr['currency'] ?? 'INR',
            'debit_credit' => (($arr['transaction_type'] ?? '') === 'toll') ? 'debit' : null,
            'transaction_at' => $arr['transaction_at'] ?? null,
            'provider_posted_at' => $arr['provider_posted_at'] ?? null,
            'accounting_date' => isset($arr['transaction_at']) ? substr((string) $arr['transaction_at'], 0, 10) : null,
            'original_reference' => $arr['original_reference'] ?? null,
            'provider_status' => $arr['status'] ?? 'posted',
            'source_evidence_ref' => $arr['source_evidence_ref'] ?? null,
            'row_fingerprint' => $fp,
            'raw_values' => $arr,
            'normalized' => $arr,
            'validation_status' => 'valid',
            'reconciliation_status' => FastagReconciliationStatus::Unmatched->value,
            'journal_created' => false,
        ]);

        return true;
    }
}
