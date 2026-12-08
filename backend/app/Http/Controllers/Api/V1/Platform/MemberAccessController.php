<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\Services\PlatformStepUp;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TemporaryPinService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Sign-in recovery for a company's mobile users (UAT-021). Super admins only. Account facts only:
 * no business or financial data, and never a PIN that exists.
 */
class MemberAccessController extends Controller
{
    private const HISTORY = [
        'auth.temporary_pin_issued', 'auth.temporary_pin_used', 'auth.pin_changed_after_reset', 'auth.pin_migrated',
        'auth.pin_configured', 'auth.pin_changed', 'auth.sessions_revoked', 'auth.member_sessions_revoked',
        'membership.pin_set', 'membership.pin_removed', 'membership.login_enabled', 'membership.login_disabled',
    ];

    public function __construct(
        private readonly TemporaryPinService $temporary,
        private readonly AuditLogger $auditLogger,
        private readonly PlatformStepUp $stepUp,
    ) {}

    public function index(Company $company): JsonResponse
    {
        $members = CompanyMembership::query()->where('company_id', $company->id)->orderBy('id')->get();
        $users = User::query()->whereKey($members->pluck('user_id'))->get()->keyBy('id');

        return ApiResponse::success([
            'members' => $members->map(fn (CompanyMembership $m): array => $this->row($m, $users->get($m->user_id)))->values()->all(),
        ]);
    }

    public function show(Company $company, int $membership): JsonResponse
    {
        $member = $this->member($company, $membership);
        // An owner's own PIN events name the person; the rest name this membership.
        $events = AuditEvent::query()
            ->where('company_id', $company->id)
            ->whereIn('action', self::HISTORY)
            ->where(fn ($q) => $q
                ->where(fn ($m) => $m->where('subject_type', CompanyMembership::class)->where('subject_id', $member->id))
                ->orWhere(fn ($u) => $u->where('subject_type', User::class)->where('subject_id', $member->user_id)))
            ->orderByDesc('id')->limit(50)->get();
        $actors = User::query()->whereKey($events->pluck('actor_user_id')->filter())->pluck('name', 'id');

        return ApiResponse::success([
            'member' => $this->row($member, User::query()->find($member->user_id)),
            'history' => $events->map(fn (AuditEvent $e): array => [
                'id' => $e->id,
                'action' => $e->action,
                'actor' => $e->actor_user_id === null ? null : $actors->get($e->actor_user_id),
                'reason' => $e->meta['reason'] ?? null,
                'via' => $e->meta['via'] ?? null,
                'sessions_revoked' => $e->meta['sessions_revoked'] ?? $e->meta['sessions'] ?? null,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
            // Every company this person belongs to, so the operator can see what a reset touches.
            'memberships' => CompanyMembership::query()->with('company:id,name')->where('user_id', $member->user_id)->orderBy('id')->get()
                ->map(fn (CompanyMembership $m): array => [
                    'company_id' => $m->company_id,
                    'company_name' => $m->company?->name,
                    'role' => $m->role->value,
                    'status' => $m->status->value,
                    'login_enabled' => $m->login_disabled_at === null,
                ])->all(),
            'temporary_pin_minutes' => TemporaryPinService::minutes(),
        ]);
    }

    public function temporaryPin(Request $request, Company $company, int $membership): JsonResponse
    {
        $data = $request->validate($this->confirmation() + [
            'mobile' => ['required', 'string', 'max:20'],
            'generate' => ['required', 'boolean'],
            'pin' => ['required_if:generate,false', 'nullable', 'string', 'digits:6', 'confirmed'],
        ]);

        return $this->confirmed($request, $data, 'member.temporary_pin', function () use ($request, $company, $membership, $data): array {
            $issued = $this->temporary->issue(
                $this->member($company, $membership),
                $data['generate'] ? null : $data['pin'],
                $data['mobile'], $data['reason'], $request->user(), 'panel',
            );

            // A generated PIN is answered once and kept nowhere. A typed one is never sent back.
            return [
                'pin' => $data['generate'] ? $issued['pin'] : null,
                'expires_at' => $issued['expires_at']->toIso8601String(),
                'mobile' => $issued['mobile'],
                'sessions_revoked' => $issued['sessions_revoked'],
            ];
        });
    }

    public function login(Request $request, Company $company, int $membership): JsonResponse
    {
        $data = $request->validate($this->confirmation() + ['enabled' => ['required', 'boolean']]);

        return $this->confirmed($request, $data, 'member.login', function () use ($request, $company, $membership, $data): array {
            $member = $this->member($company, $membership);
            $user = User::query()->findOrFail($member->user_id);
            $ended = 0;
            if ($data['enabled']) {
                $member->forceFill(['login_disabled_at' => null])->save();
            } else {
                $member->forceFill(['login_disabled_at' => $member->login_disabled_at ?? now()])->save();
                $this->temporary->end($user->id, $member->id);
                // This company only: an owner's sessions in their other companies stay.
                $ended = $user->tokens()->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $company->id))->delete();
            }
            $this->auditLogger->log($data['enabled'] ? 'membership.login_enabled' : 'membership.login_disabled', $request->user(), $company->id, $member, [
                'user_id' => $user->id, 'reason' => $data['reason'], 'via' => 'panel', 'sessions_revoked' => $ended,
            ]);

            return ['login_enabled' => (bool) $data['enabled'], 'sessions_revoked' => $ended];
        });
    }

    public function revokeSessions(Request $request, Company $company, int $membership): JsonResponse
    {
        $data = $request->validate($this->confirmation());

        return $this->confirmed($request, $data, 'member.sessions', function () use ($request, $company, $membership, $data): array {
            $member = $this->member($company, $membership);
            $user = User::query()->findOrFail($member->user_id);
            if ($user->isPlatformAdmin()) {
                throw new DomainConflictException('pin_not_allowed', 'Platform sessions are managed under Users.', [], 422);
            }
            $this->temporary->end($user->id, $member->id);
            $ended = $user->tokens()->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $company->id))->delete();
            $this->auditLogger->log('auth.member_sessions_revoked', $request->user(), $company->id, $member, [
                'user_id' => $user->id, 'reason' => $data['reason'], 'via' => 'panel', 'sessions_revoked' => $ended,
            ]);

            return ['sessions_revoked' => $ended];
        });
    }

    /** @return array<string, list<string>> what every change needs */
    private function confirmation(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'password' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:32'],
            'confirm' => ['required', 'accepted'],
        ];
    }

    /**
     * The operator's password again (and their authenticator code when they have one).
     *
     * @param  array<string, mixed>  $data
     * @param  callable(): array<string, mixed>  $work
     */
    private function confirmed(Request $request, array $data, string $action, callable $work): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        if ($operator->hasMfaEnabled()) {
            $this->stepUp->confirm($operator, (string) $data['password'], (string) ($data['code'] ?? ''), $action);
        } elseif (! Hash::check((string) $data['password'], (string) $operator->password)) {
            $this->auditLogger->log('auth.platform.reauthentication_failed', $operator, null, $operator, ['action' => $action]);

            return ApiResponse::error('reauthentication_failed', 'The password or code is not correct.', 422);
        }

        try {
            return ApiResponse::success($work());
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }
    }

    /** Only a membership of the company in the address. */
    private function member(Company $company, int $membership): CompanyMembership
    {
        return CompanyMembership::query()->where('company_id', $company->id)->findOrFail($membership);
    }

    /** @return array<string, mixed> */
    private function row(CompanyMembership $membership, ?User $user): array
    {
        $owner = $membership->role === TenantRole::Owner;
        $configured = $owner ? $user?->pin_hash !== null : $membership->pin_hash !== null;
        $changed = $owner ? $user?->getAttribute('pin_set_at') : $membership->getAttribute('pin_set_at');
        $temporary = $this->temporary->open($membership);

        return [
            'membership_id' => $membership->id,
            'user_id' => $membership->user_id,
            'name' => $user?->name,
            'mobile' => $user?->mobile,
            'email' => $user?->email,
            'role' => $membership->role->value,
            'membership_status' => $membership->status->value,
            'account_status' => $user?->status,
            'pin_configured' => $configured,
            'pin_migrated' => $membership->pin_migrated_at !== null,
            'pin_changed_at' => $changed === null ? null : Carbon::parse($changed)->toIso8601String(),
            'login_enabled' => $membership->login_disabled_at === null,
            'temporary_pin_expires_at' => $temporary === null ? null : Carbon::parse($temporary->expires_at)->toIso8601String(),
        ];
    }
}
