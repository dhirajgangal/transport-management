<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\Services\PlatformSessionDirectory;
use App\Domain\Platform\Services\PlatformStepUp;
use App\Domain\Platform\Services\PlatformUserService;
use App\Domain\Platform\Support\PlatformRoleCapabilities;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Platform operators only. Tenant users are never listed or changed here. */
class PlatformUserController extends Controller
{
    public function __construct(
        private readonly PlatformUserService $users,
        private readonly PlatformSessionDirectory $directory,
        private readonly AuditLogger $auditLogger,
        private readonly PlatformStepUp $stepUp,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:160'],
            'role' => ['sometimes', 'nullable', Rule::enum(PlatformRole::class)],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = User::query()
            ->where('is_platform_admin', true)
            ->when($data['search'] ?? null, function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($data['role'] ?? null, fn (Builder $query, string $role) => $query->where('platform_role', $role))
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $status === 'active'
                ? $query->where('status', 'active')
                : $query->where('status', '!=', 'active'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 25));

        $sessions = $this->directory->summary(array_map(fn (User $user): int => $user->id, $page->items()));

        return ApiResponse::success(
            ['users' => array_map(fn (User $user): array => $this->present($user, $sessions[$user->id] ?? null), $page->items())],
            ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        );
    }

    public function deactivate(Request $request, int $user): JsonResponse
    {
        return ApiResponse::success(['user' => $this->present($this->users->deactivate($this->target($user), $request->user()), null)]);
    }

    public function activate(Request $request, int $user): JsonResponse
    {
        return ApiResponse::success(['user' => $this->present($this->users->activate($this->target($user), $request->user()), null)]);
    }

    public function roles(): JsonResponse
    {
        $counts = User::query()->where('is_platform_admin', true)->where('status', 'active')
            ->get(['id', 'platform_role'])->countBy(fn (User $user): string => (string) $user->platform_role?->value);

        return ApiResponse::success([
            'roles' => array_map(fn (PlatformRole $role): array => ['code' => $role->value, 'active_users' => (int) ($counts[$role->value] ?? 0)], PlatformRole::cases()),
            'capabilities' => PlatformRoleCapabilities::matrix(),
        ]);
    }

    public function changeRole(Request $request, int $user): JsonResponse
    {
        $data = $request->validate(['platform_role' => ['required', Rule::enum(PlatformRole::class)]]);
        $changed = $this->users->changeRole($this->target($user), PlatformRole::from($data['platform_role']), $request->user());

        return ApiResponse::success(['user' => $this->present($changed, null)]);
    }

    public function resetMfa(Request $request, int $user): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:40']]);
        $target = $this->target($user);
        $this->stepUp->confirm($request->user(), $data['password'], $data['code'], 'reset_user_mfa');

        return ApiResponse::success(['user' => $this->present($this->users->resetMfa($target, $request->user()), null)]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $this->directory->assertAvailable();
        [$rows, $page] = $this->directory->active(
            isset($data['user_id']) ? (int) $data['user_id'] : null,
            (int) ($data['per_page'] ?? 25),
            $request->session()->getId(),
        );

        return ApiResponse::success(
            ['sessions' => $rows],
            ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        );
    }

    public function revokeSession(Request $request, int $user, string $sessionKey): JsonResponse
    {
        $this->directory->assertAvailable();
        $target = $this->target($user);
        $own = $this->directory->revokeOne($target, $sessionKey, $request->session()->getId());
        $this->auditLogger->log('platform.session.revoked', $request->user(), null, $target, ['session_reference' => substr($sessionKey, 0, 8)]);
        if ($own) {
            $this->endOwnSession($request);
        }

        return ApiResponse::success(['revoked' => 1, 'signed_out' => $own]);
    }

    public function revokeSessions(Request $request, int $user): JsonResponse
    {
        $this->directory->assertAvailable();
        $target = $this->target($user);
        $actor = $request->user();
        $own = $target->is($actor);
        $revoked = $this->directory->revokeAll($target);
        $this->auditLogger->log('platform.session.revoked_all', $actor, null, $target, $revoked);
        if ($own) {
            $this->endOwnSession($request);
        }

        return ApiResponse::success(['revoked' => $revoked['sessions'], 'tokens_revoked' => $revoked['tokens'], 'signed_out' => $own]);
    }

    private function endOwnSession(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function target(int $id): User
    {
        return User::query()->where('is_platform_admin', true)->findOrFail($id);
    }

    /**
     * @param  array{count: int, last_seen_at: string}|null  $sessions
     * @return array<string, mixed>
     */
    private function present(User $user, ?array $sessions): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'platform_role' => $user->platform_role?->value,
            'status' => $user->status === 'active' ? 'active' : 'inactive',
            'mfa_enabled' => $user->hasMfaEnabled(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'last_seen_at' => $sessions['last_seen_at'] ?? null,
            'active_sessions' => $sessions['count'] ?? 0,
        ];
    }
}
