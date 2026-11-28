<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\Models\PlatformInvitation;
use App\Domain\Platform\Services\PlatformInvitationService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlatformInvitationController extends Controller
{
    public function __construct(private readonly PlatformInvitationService $invitations) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $page = PlatformInvitation::query()->with('invitedBy')->orderByDesc('id')->paginate((int) ($data['per_page'] ?? 25));

        return ApiResponse::success(
            [
                'invitations' => array_map($this->present(...), $page->items()),
                'delivery' => $this->invitations->deliveryStatus(),
                'expires_after_hours' => PlatformInvitationService::TTL_HOURS,
            ],
            ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', 'not_regex:/[\r\n<>]|:\/\//'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'platform_role' => ['required', Rule::enum(PlatformRole::class)],
        ]);
        $invitation = $this->invitations->invite($data['name'], $data['email'], PlatformRole::from($data['platform_role']), $request->user());

        return $this->one($invitation, 201);
    }

    public function resend(Request $request, int $invitation): JsonResponse
    {
        return $this->one($this->invitations->resend($invitation, $request->user()));
    }

    public function revoke(Request $request, int $invitation): JsonResponse
    {
        return $this->one($this->invitations->revoke($invitation, $request->user()));
    }

    private function one(PlatformInvitation $invitation, int $status = 200): JsonResponse
    {
        return ApiResponse::success([
            'invitation' => $this->present($invitation->load('invitedBy')),
            'delivery' => $this->invitations->deliveryStatus(),
        ], status: $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PlatformInvitation $invitation): array
    {
        return [
            'id' => $invitation->id,
            'name' => $invitation->name,
            'email' => $invitation->email,
            'platform_role' => $invitation->platform_role->value,
            'state' => $invitation->state(),
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'last_sent_at' => $invitation->last_sent_at->toIso8601String(),
            'accepted_at' => $invitation->accepted_at?->toIso8601String(),
            'revoked_at' => $invitation->revoked_at?->toIso8601String(),
            'invited_by_name' => $invitation->invitedBy?->name,
        ];
    }
}
