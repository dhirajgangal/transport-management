<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Fastag\Models\FastagConnection;
use App\Domain\Fastag\Reconciliation\FastagReconciliationContract;
use App\Domain\Fastag\Reconciliation\GpsTollMatchingContract;
use App\Domain\Fastag\Services\FastagConnectionService;
use App\Domain\Fastag\Services\FastagMappingService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FastagIntegrationController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $access,
        private readonly TenantContext $tenant,
        private readonly FastagConnectionService $connections,
        private readonly FastagMappingService $mappings,
    ) {}

    public function providers(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success(['providers' => $this->connections->catalog()]);
    }

    public function reconciliationContract(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'reconciliation' => FastagReconciliationContract::rules(),
            'gps_matching' => GpsTollMatchingContract::rules(),
        ]);
    }

    public function indexConnections(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }
        $rows = FastagConnection::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (FastagConnection $c) => $this->connectionPayload($c));

        return ApiResponse::success(['connections' => $rows]);
    }

    public function storeConnection(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'fastag_provider_id' => ['required', 'integer'],
            'display_name' => ['required', 'string', 'max:160'],
            'credentials' => ['nullable', 'array'],
        ]);
        try {
            $row = $this->connections->create((int) $this->tenant->companyId(), $data, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['connection' => $this->connectionPayload($row)], status: 201);
    }

    public function verifyConnection(Request $request, int $connection): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'credentials' => ['nullable', 'array'],
        ]);
        try {
            $row = $this->connections->verify(
                (int) $this->tenant->companyId(),
                $connection,
                $request->user(),
                $data['credentials'] ?? [],
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['connection' => $this->connectionPayload($row)]);
    }

    public function disconnectConnection(Request $request, int $connection): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        try {
            $row = $this->connections->disconnect((int) $this->tenant->companyId(), $connection, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['connection' => $this->connectionPayload($row)]);
    }

    public function capabilities(Request $request, int $connection): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }
        try {
            $caps = $this->connections->capabilities((int) $this->tenant->companyId(), $connection);
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success($caps);
    }

    public function discoverAccounts(Request $request, int $connection): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        try {
            $accounts = $this->connections->discoverAccounts((int) $this->tenant->companyId(), $connection);
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['accounts' => $accounts]);
    }

    public function retrieveTransactions(Request $request, int $connection): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $query = $request->validate([
            'cursor' => ['nullable', 'string', 'max:191'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        try {
            $result = $this->connections->retrieveTransactions(
                (int) $this->tenant->companyId(),
                $connection,
                $request->user(),
                $query,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success($result);
    }

    public function storeMapping(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'fastag_account_id' => ['required', 'integer'],
            'vehicle_id' => ['required', 'integer'],
            'external_tag_id' => ['nullable', 'string', 'max:128'],
            'masked_tag_id' => ['nullable', 'string', 'max:64'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date'],
            'is_primary' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'vehicle_registration_suffix' => ['prohibited'],
        ]);
        try {
            $row = $this->mappings->upsert((int) $this->tenant->companyId(), $data, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['mapping' => [
            'id' => $row->id,
            'fastag_account_id' => $row->fastag_account_id,
            'vehicle_id' => $row->vehicle_id,
            'external_tag_id' => $row->external_tag_id,
            'effective_from' => $row->effective_from?->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
        ]], status: 201);
    }

    public function listMappings(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'mappings' => $this->mappings->listForAccount((int) $this->tenant->companyId(), $fastagAccount),
        ]);
    }

    private function deny(Request $request): ?JsonResponse
    {
        if (! $this->access->canReadPhase4E($request->user(), 'fastag')) {
            return ApiResponse::error('forbidden', 'Permission required.', 403);
        }

        return null;
    }

    private function denyManage(Request $request): ?JsonResponse
    {
        if (! $this->access->canManagePhase4E($request->user(), 'fastag')) {
            return ApiResponse::error('forbidden', 'Manage permission required.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionPayload(FastagConnection $c): array
    {
        return [
            'id' => $c->id,
            'uuid' => $c->uuid,
            'fastag_provider_id' => $c->fastag_provider_id,
            'display_name' => $c->display_name,
            'status' => $c->status,
            'credential_fingerprint' => $c->credential_fingerprint,
            'verified_at' => $c->verified_at?->toIso8601String(),
            'revoked_at' => $c->revoked_at?->toIso8601String(),
            'capabilities_snapshot' => $c->capabilities_snapshot,
            // Never expose credential_ciphertext / decrypted secrets.
        ];
    }
}
