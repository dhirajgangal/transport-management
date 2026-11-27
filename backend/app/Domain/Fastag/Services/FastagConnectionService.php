<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Fastag\Models\FastagConnection;
use App\Domain\Fastag\Models\FastagProvider;
use App\Domain\Fastag\Models\FastagSyncRun;
use App\Domain\Fastag\Providers\FastagProviderRegistry;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class FastagConnectionService
{
    public function __construct(
        private readonly FastagProviderRegistry $registry,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function catalog(): array
    {
        return FastagProvider::query()->orderBy('sort_order')->get()->map(fn (FastagProvider $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'status' => $p->status,
            'supports_live_api' => $p->supports_live_api,
            'capabilities' => $p->capabilities ?? [],
            'connectable_now' => $p->code === 'test',
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $companyId, array $data, User $actor): FastagConnection
    {
        $this->entitlements->assertFeature($companyId, 'fastag.multi_provider');
        $provider = FastagProvider::query()->whereKey($data['fastag_provider_id'])->firstOrFail();
        $this->registry->assertCatalogAllowsConnection($provider);

        $ciphertext = null;
        $fingerprint = null;
        if (! empty($data['credentials']) && is_array($data['credentials'])) {
            $json = json_encode($data['credentials'], JSON_THROW_ON_ERROR);
            $ciphertext = Crypt::encryptString($json);
            $fingerprint = hash('sha256', $json);
        }

        $row = FastagConnection::query()->create([
            'company_id' => $companyId,
            'fastag_provider_id' => $provider->id,
            'display_name' => $data['display_name'],
            'status' => 'draft',
            'credential_ciphertext' => $ciphertext,
            'credential_fingerprint' => $fingerprint,
            'meta' => ['note' => 'Credentials encrypted at rest; never returned decrypted.'],
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $this->audit->log('fastag.connection.created', $actor, $companyId, $row, [
            'provider_code' => $provider->code,
            'credential_fingerprint' => $fingerprint,
        ]);

        return $row;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function verify(int $companyId, int $connectionId, User $actor, array $credentials = []): FastagConnection
    {
        $connection = $this->requireConnection($companyId, $connectionId);
        if ($connection->status === 'revoked') {
            throw new AccountingException('Connection revoked.', 'fastag_connection_revoked', 422);
        }

        $provider = $connection->provider()->firstOrFail();
        $adapter = $this->registry->adapterFor($provider->code);
        $creds = $credentials !== [] ? $credentials : $this->decryptCredentials($connection);
        $result = $adapter->verifyConnection($connection, $creds);

        if (! $result['ok']) {
            $connection->forceFill([
                'status' => 'error',
                'last_error_code' => 'fastag_verify_failed',
                'last_error_message' => $result['message'],
                'updated_by' => $actor->id,
            ])->save();

            throw new AccountingException($result['message'], 'fastag_verify_failed', 422);
        }

        if ($credentials !== []) {
            $json = json_encode($credentials, JSON_THROW_ON_ERROR);
            $connection->credential_ciphertext = Crypt::encryptString($json);
            $connection->credential_fingerprint = hash('sha256', $json);
        }

        $connection->forceFill([
            'status' => 'verified',
            'verified_at' => now(),
            'capabilities_snapshot' => $result['capabilities'],
            'last_error_code' => null,
            'last_error_message' => null,
            'updated_by' => $actor->id,
        ])->save();

        $this->audit->log('fastag.connection.verified', $actor, $companyId, $connection);

        return $connection->fresh() ?? $connection;
    }

    public function disconnect(int $companyId, int $connectionId, User $actor): FastagConnection
    {
        $connection = $this->requireConnection($companyId, $connectionId);
        $connection->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
            'credential_ciphertext' => null,
            'updated_by' => $actor->id,
        ])->save();

        $this->audit->log('fastag.connection.revoked', $actor, $companyId, $connection);

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    public function capabilities(int $companyId, int $connectionId): array
    {
        $connection = $this->requireConnection($companyId, $connectionId);
        $provider = $connection->provider()->firstOrFail();
        $adapter = $this->registry->adapterFor($provider->code);

        return [
            'provider_code' => $provider->code,
            'connection_status' => $connection->status,
            'capabilities' => $connection->capabilities_snapshot ?? $adapter->capabilities(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function discoverAccounts(int $companyId, int $connectionId): array
    {
        $connection = $this->requireVerified($companyId, $connectionId);
        $provider = $connection->provider()->firstOrFail();

        return $this->registry->adapterFor($provider->code)->discoverAccounts($connection);
    }

    /**
     * Retrieve normalized transactions WITHOUT creating journals (Phase 6.2A).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function retrieveTransactions(int $companyId, int $connectionId, User $actor, array $query = []): array
    {
        // Soft entitlement probe: synthetic sync may be available; live auto_sync stays planned.
        $syntheticAllowed = false;
        $liveAutoSyncAllowed = false;
        try {
            $this->entitlements->assertFeature($companyId, 'fastag.sync.synthetic');
            $syntheticAllowed = true;
        } catch (\Throwable) {
        }
        try {
            $this->entitlements->assertFeature($companyId, 'fastag.auto_sync');
            $liveAutoSyncAllowed = true;
        } catch (\Throwable) {
        }
        $autoSyncAllowed = $liveAutoSyncAllowed;

        $connection = $this->requireVerified($companyId, $connectionId);
        $provider = $connection->provider()->firstOrFail();
        $adapter = $this->registry->adapterFor($provider->code);

        return DB::transaction(function () use ($companyId, $connection, $adapter, $actor, $query, $autoSyncAllowed, $syntheticAllowed) {
            $result = $adapter->retrieveTransactions($connection, $query);
            $run = FastagSyncRun::query()->create([
                'company_id' => $companyId,
                'fastag_connection_id' => $connection->id,
                'run_type' => 'retrieve',
                'status' => 'completed',
                'fetched_count' => count($result['transactions']),
                'journal_created_count' => 0, // hard rule in 6.2A
                'cursor' => $result['next_cursor'],
                'summary' => [
                    'live_auto_sync_entitled' => $autoSyncAllowed,
                    'synthetic_sync_entitled' => $syntheticAllowed,
                    'journals_created' => false,
                    'live_bank_api' => false,
                    'note' => 'Normalized retrieval only. Synthetic sync is not a live bank product feature.',
                ],
                'started_at' => now(),
                'finished_at' => now(),
                'created_by' => $actor->id,
            ]);

            $this->audit->log('fastag.sync.retrieve', $actor, $companyId, $run, [
                'fetched_count' => $run->fetched_count,
                'journal_created_count' => 0,
            ]);

            return [
                'sync_run' => [
                    'id' => $run->id,
                    'uuid' => $run->uuid,
                    'fetched_count' => $run->fetched_count,
                    'journal_created_count' => 0,
                ],
                'transactions' => array_map(
                    fn ($t) => $t->toArray(),
                    $result['transactions'],
                ),
                'next_cursor' => $result['next_cursor'],
            ];
        });
    }

    private function requireConnection(int $companyId, int $connectionId): FastagConnection
    {
        return FastagConnection::query()
            ->where('company_id', $companyId)
            ->whereKey($connectionId)
            ->firstOrFail();
    }

    private function requireVerified(int $companyId, int $connectionId): FastagConnection
    {
        $connection = $this->requireConnection($companyId, $connectionId);
        if (! $connection->isVerified()) {
            throw new AccountingException('Verified FASTag connection required.', 'fastag_connection_not_verified', 422);
        }

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private function decryptCredentials(FastagConnection $connection): array
    {
        if ($connection->credential_ciphertext === null) {
            return [];
        }

        $json = Crypt::decryptString($connection->credential_ciphertext);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
