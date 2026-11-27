<?php

namespace App\Domain\Sync\Services;

use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncConflict;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;

final class SyncConflictService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listOpen(int $companyId, User $user): array
    {
        return SyncConflict::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (SyncConflict $c) => $this->serialize($c))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolve(int $companyId, int $conflictId, User $actor, array $data): array
    {
        $conflict = SyncConflict::query()
            ->where('company_id', $companyId)
            ->where('user_id', $actor->id)
            ->whereKey($conflictId)
            ->firstOrFail();

        if ($conflict->status !== 'open') {
            throw new SyncException('Conflict already resolved.', 'sync_conflict_already_resolved', 422);
        }

        $action = (string) ($data['resolution_action'] ?? '');
        $supported = $conflict->supported_resolutions;
        if (! is_array($supported)) {
            $supported = [];
        }
        if ($action === '' || ($supported !== [] && ! in_array($action, $supported, true))) {
            throw new SyncException('Unsupported resolution action.', 'sync_conflict_resolution_invalid', 422);
        }

        // Financial conflicts require authorized review — never silent last-write-wins.
        if (str_starts_with($conflict->conflict_code, 'financial_') && $action !== 'review') {
            throw new SyncException(
                'Financial conflicts require authorized review.',
                'sync_financial_conflict_review_required',
                422,
            );
        }

        $conflict->forceFill([
            'status' => 'resolved',
            'resolution_action' => $action,
            'resolved_at' => now(),
            'resolved_by' => $actor->id,
        ])->save();

        $this->auditLogger->log('sync.conflict.resolved', $actor, $companyId, $conflict, [
            'action' => $action,
        ]);

        return $this->serialize($conflict);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(SyncConflict $c): array
    {
        return [
            'id' => $c->id,
            'operation_uuid' => $c->operation_uuid,
            'conflict_code' => $c->conflict_code,
            'entity_type' => $c->entity_type,
            'entity_id' => $c->entity_id,
            'safe_details' => $c->safe_details,
            'supported_resolutions' => $c->supported_resolutions,
            'status' => $c->status,
            'resolution_action' => $c->resolution_action,
        ];
    }
}
