<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Platform\Models\PlatformNotification;
use App\Domain\Platform\Models\PlatformNotificationRead;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * In-app notices about the active company. Nothing is sent by email, SMS or push.
 * Read state is per person. Drivers get none.
 */
class NotificationController extends Controller
{
    private const SUPPORT_TYPES = ['support_reply'];

    private const BILLING_TYPES = ['subscription_lifecycle', 'payment_pending', 'expiry_reminder'];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly OperationalAccess $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($this->tenant->role() === TenantRole::Driver->value) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }
        $userId = $request->user()->id;
        $rows = $this->visible($request)
            ->withExists(['reads as is_read' => fn ($q) => $q->where('user_id', $userId)])
            ->latest('id')->limit(50)->get()
            ->map(fn (PlatformNotification $row): array => [
                'id' => $row->id,
                'type' => $row->type,
                'body' => $row->body,
                'read' => (bool) $row->getAttribute('is_read'),
                'created_at' => $row->created_at?->toISOString(),
            ]);

        return ApiResponse::success(['notifications' => $rows, 'unread_count' => $this->unread($request)->count()]);
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        if ($this->tenant->role() === TenantRole::Driver->value) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }
        $this->mark($request, $this->visible($request)->findOrFail($notification)->id);

        return ApiResponse::success(['unread_count' => $this->unread($request)->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        if ($this->tenant->role() === TenantRole::Driver->value) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }
        foreach ($this->unread($request)->pluck('id') as $id) {
            $this->mark($request, (int) $id);
        }

        return ApiResponse::success(['unread_count' => 0]);
    }

    /** @return Builder<PlatformNotification> */
    private function visible(Request $request): Builder
    {
        $types = self::SUPPORT_TYPES;
        if ($this->access->can($request->user(), 'subscription.read')
            || $this->access->can($request->user(), 'company.settings.manage')) {
            $types = [...$types, ...self::BILLING_TYPES];
        }

        return PlatformNotification::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->whereIn('type', $types);
    }

    /** @return Builder<PlatformNotification> */
    private function unread(Request $request): Builder
    {
        return $this->visible($request)->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $request->user()->id));
    }

    private function mark(Request $request, int $id): void
    {
        PlatformNotificationRead::query()->firstOrCreate(
            ['platform_notification_id' => $id, 'user_id' => $request->user()->id],
            ['read_at' => now()],
        );
    }
}
