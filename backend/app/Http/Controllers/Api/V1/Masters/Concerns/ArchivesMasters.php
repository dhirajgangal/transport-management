<?php

namespace App\Http\Controllers\Api\V1\Masters\Concerns;

use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Archived masters are soft-deleted: history keeps pointing at them, and restoring brings back the
 * same row, so no transaction or balance changes either way.
 */
trait ArchivesMasters
{
    /**
     * Narrows the list to archived rows when asked. Returns a refusal for someone who may not see them.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected function applyStatusFilter(Request $request, Builder $query): ?JsonResponse
    {
        if (! $request->filled('status')) {
            return null;
        }
        $status = $request->string('status')->toString();
        if ($status === MasterStatus::Archived->value) {
            if (! $this->masterAccess->canManage($request->user())) {
                return ApiResponse::error('forbidden', 'Not allowed to list archived records.', 403);
            }
            $query->withoutGlobalScope(SoftDeletingScope::class)
                ->whereNotNull($query->getModel()->getTable().'.deleted_at');

            return null;
        }
        $query->where('status', $status);

        return null;
    }

    /**
     * Brings an archived row back as active. `$identity` is the column that tells two records apart;
     * a restore is refused while a live record holds the same value.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function restoreArchived(Request $request, string $modelClass, int $id, string $identity, string $auditAction): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to restore records.', 403);
        }

        return DB::transaction(function () use ($request, $modelClass, $id, $identity, $auditAction): JsonResponse {
            /** @var Model $model */
            $model = $modelClass::query()->withoutGlobalScope(SoftDeletingScope::class)
                ->whereNotNull('deleted_at')->lockForUpdate()->findOrFail($id);
            $value = $model->getAttribute($identity);
            if ($value !== null && $modelClass::query()->where($identity, $value)->exists()) {
                return ApiResponse::error('restore_conflict', 'Another record already uses this '.$identity.'. Change that record first.', 422);
            }
            $model->forceFill(['deleted_at' => null, 'status' => MasterStatus::Active])->save();
            $this->auditLogger->log($auditAction, $request->user(), (int) $model->getAttribute('company_id'), $model);

            return ApiResponse::success(['restored' => true]);
        });
    }
}
