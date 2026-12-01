<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditEventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
        $filters = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'actor' => ['sometimes', 'nullable', 'string', 'max:160'],
        ]);
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'], 'Asia/Kolkata')->startOfDay()->utc());
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'], 'Asia/Kolkata')->endOfDay()->utc());
        }
        if (($filters['actor'] ?? '') !== '') {
            $actor = $filters['actor'];
            if (ctype_digit($actor)) {
                $query->where('actor_user_id', (int) $actor);
            } else {
                $query->whereHas('actor', fn ($row) => $row->where('name', 'like', '%'.$actor.'%'));
            }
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
