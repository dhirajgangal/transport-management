<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\Services\PlatformNotificationService;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformNotificationController extends Controller
{
    public function __construct(private readonly PlatformNotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:all,read,unread'],
            'q' => ['nullable', 'string', 'max:160'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->notifications->list($request->user(), $data['status'] ?? null, $data['q'] ?? null, (int) ($data['per_page'] ?? 20));

        return ApiResponse::success(['notifications' => $page->items()], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'unread_count' => $this->notifications->unreadCount($request->user()),
        ]);
    }

    public function unread(Request $request): JsonResponse
    {
        return ApiResponse::success(['unread_count' => $this->notifications->unreadCount($request->user())]);
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        $this->notifications->markRead($request->user(), $notification);

        return ApiResponse::success(['unread_count' => $this->notifications->unreadCount($request->user())]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->notifications->markAllRead($request->user());

        return ApiResponse::success(['unread_count' => 0]);
    }
}
