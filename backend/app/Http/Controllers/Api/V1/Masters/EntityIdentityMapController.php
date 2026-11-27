<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Models\EntityIdentityMap;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Explicit identity reconciliation hooks (ADR-026 / ADR-030).
 * Never auto-merge Z-4680 with AT-4680.
 */
class EntityIdentityMapController extends Controller
{
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $query = EntityIdentityMap::query()->orderByDesc('id');
        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->string('entity_type')->toString());
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $paginator = $query->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'identity_maps' => $paginator->getCollection()->map(fn (EntityIdentityMap $m) => $this->serialize($m))->all(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'entity_type' => ['required', 'in:vehicle,partner,party,pump'],
            'canonical_entity_id' => ['nullable', 'integer'],
            'external_key' => ['required', 'string', 'max:191'],
            'external_display' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'in:unresolved,mapped,ignored,do_not_merge'],
            'do_not_merge' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
            'meta' => ['nullable', 'array'],
        ]);

        // ADR-030: never silently merge known distinct 4680 registrations.
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/', '', $data['external_key']) ?? '');
        $doNotMerge = (bool) ($data['do_not_merge'] ?? false);
        if (in_array($normalized, ['GJ14Z4680', 'GJ14AT4680'], true)) {
            $doNotMerge = true;
            $data['status'] = $data['status'] ?? 'do_not_merge';
        }

        $map = EntityIdentityMap::query()->create([
            'company_id' => $this->tenantContext->companyId(),
            'entity_type' => $data['entity_type'],
            'canonical_entity_id' => $data['canonical_entity_id'] ?? null,
            'external_key' => $data['external_key'],
            'external_display' => $data['external_display'] ?? null,
            'source' => $data['source'] ?? 'manual',
            'status' => $data['status'] ?? 'unresolved',
            'do_not_merge' => $doNotMerge,
            'meta' => $data['meta'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('entity_identity_map.created', $request->user(), $map->company_id, $map);

        return ApiResponse::success(['identity_map' => $this->serialize($map)], status: 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(EntityIdentityMap $map): array
    {
        return [
            'id' => $map->id,
            'uuid' => $map->uuid,
            'entity_type' => $map->entity_type,
            'canonical_entity_id' => $map->canonical_entity_id,
            'external_key' => $map->external_key,
            'external_display' => $map->external_display,
            'source' => $map->source,
            'status' => $map->status,
            'do_not_merge' => (bool) $map->do_not_merge,
            'meta' => $map->meta,
            'notes' => $map->notes,
            'resolved_at' => DateValue::toIso8601($map->resolved_at),
            'created_at' => DateValue::toIso8601($map->created_at),
        ];
    }
}
