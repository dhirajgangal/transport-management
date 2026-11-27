<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditEventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditEvent::query()->orderByDesc('id');

        if ($request->filled('company_id')) {
            $query->where('company_id', (int) $request->integer('company_id'));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->string('action')->toString());
        }

        $events = $query->paginate(min((int) $request->integer('per_page', 25), 100));

        return ApiResponse::success([
            'audit_events' => AuditEventResource::collection($events->items())->resolve(),
        ], [
            'page' => $events->currentPage(),
            'per_page' => $events->perPage(),
            'total' => $events->total(),
        ]);
    }

    public function show(int $auditEvent): JsonResponse
    {
        $event = AuditEvent::query()->whereKey($auditEvent)->firstOrFail();

        return ApiResponse::success([
            'audit_event' => (new AuditEventResource($event))->resolve(),
        ]);
    }
}
