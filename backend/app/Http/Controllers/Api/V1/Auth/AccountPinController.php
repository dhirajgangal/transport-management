<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\AccountRecoveryService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TemporaryPinService;
use App\Http\Controllers\Controller;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** An owner's own PIN and recovery email, and the request for a reset link. */
class AccountPinController extends Controller
{
    private const FORGOT_ANSWER = 'If this belongs to an owner with a verified email, a reset link has been sent to that email.';

    public function __construct(
        private readonly PinAccessService $pins,
        private readonly AccountRecoveryService $recovery,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Asked by registered email (app 0.3.0 still asks by number). The same answer for everyone, and the
     * work happens after the answer, so timing tells nothing.
     */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required_without:mobile', 'nullable', 'email', 'max:255'],
            'mobile' => ['required_without:email', 'nullable', 'string', 'max:20'],
        ]);
        $email = isset($data['email']) ? Str::lower(trim($data['email'])) : null;
        $mobile = $email === null ? PinAccessService::normalizeMobile((string) ($data['mobile'] ?? '')) : '';
        $limit = 'pin-forgot:'.hash('sha256', $email ?? $mobile);
        if (($email !== null || strlen($mobile) === 10) && ! RateLimiter::tooManyAttempts($limit, 3)) {
            RateLimiter::hit($limit, 900);
            defer(fn () => $this->sendResetLink($email, $mobile));
        }

        return ApiResponse::success(['message' => self::FORGOT_ANSWER]);
    }

    /** Only to a verified address, and only for a company the person owns and may sign in to. */
    private function sendResetLink(?string $email, string $mobile): void
    {
        $user = User::query()
            ->when($email !== null, fn ($q) => $q->where('email', $email), fn ($q) => $q->whereIn('mobile', $this->pins->storedForms($mobile)))
            ->where('status', 'active')->first();
        if ($user === null || $user->isPlatformAdmin() || $user->email_verified_at === null) {
            return;
        }
        $companies = $this->pins->ownedMemberships($user)->whereNull('login_disabled_at')->pluck('company_id');
        if ($companies->isEmpty() || ! $this->recovery->sendLink($user, 'reset')) {
            return;
        }
        foreach ($companies as $companyId) {
            $this->auditLogger->log('auth.pin_reset_requested', $user, (int) $companyId, $user);
        }
    }

    /** Sends the code that confirms the recovery email before an owner's first PIN. */
    public function emailCode(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['nullable', 'email', 'max:255']]);

        return $this->guarded($request, function (User $user) use ($data): array {
            $typed = $data['email'] ?? null;
            if ($user->email_verified_at !== null && $typed !== null && strcasecmp($typed, (string) $user->email) !== 0) {
                throw new DomainConflictException('email_already_verified', 'Your email is already verified. Change it from your profile.', [], 422);
            }
            $email = $typed ?? $user->email;
            if ($email === null) {
                throw new DomainConflictException('email_required', 'Enter your email address.', [], 422);
            }
            $this->assertFree($email, $user);
            $this->recovery->sendCode($user, $email, 'email');

            return ['email_hint' => AccountRecoveryService::hint($email)];
        });
    }

    /**
     * A person signed in with email and password sets their PIN once, proving the password again.
     * Works for every mobile role and needs no email.
     */
    public function migrate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required_without:temporary_pin', 'nullable', 'string', 'max:255'],
            // App 0.3.0 sends the temporary PIN as "password".
            'temporary_pin' => ['nullable', 'string', 'digits:6'],
            'pin' => ['required', 'string', 'digits:6', 'confirmed'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'company_id' => ['required', 'integer'],
        ]);
        $user = $request->user();
        $token = $user->currentAccessToken();
        $temporary = $token instanceof PersonalAccessToken && $token->pin_change_required;
        if (! $token instanceof PersonalAccessToken || (! $temporary && ! PersonalAccessToken::isPasswordSession($user)) || $user->isPlatformAdmin()) {
            return ApiResponse::error('forbidden', 'Sign in with your email and password to set your PIN.', 403);
        }
        $limit = 'pin-migrate:'.$user->id;
        if (RateLimiter::tooManyAttempts($limit, 5)) {
            return ApiResponse::error('rate_limited', 'Too many wrong tries. Try again later.', 429);
        }
        if (! $temporary && ! Hash::check((string) ($data['password'] ?? ''), $user->password)) {
            RateLimiter::hit($limit, 900);

            return ApiResponse::error('password_invalid', 'The password is not correct.', 422);
        }
        try {
            if ($temporary) {
                app(TemporaryPinService::class)->complete($user, $token, (string) ($data['temporary_pin'] ?? $data['password'] ?? ''), $data['pin'], (int) $data['company_id']);
            } else {
                $this->pins->migrateFromPassword($user, $data['pin'], $data['mobile'] ?? null, (int) $data['company_id'], $token);
            }
            RateLimiter::clear($limit);
        } catch (DomainConflictException $e) {
            if ($e->errorCode === 'password_invalid') {
                RateLimiter::hit($limit, 900);
            }

            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        return ApiResponse::success(['has_pin' => true, 'mobile' => PinAccessService::normalizeMobile((string) $user->fresh()?->mobile)]);
    }

    /** The first PIN is proved by the emailed code; later changes by the current PIN. */
    public function setPin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'string', 'digits:6', 'confirmed'],
            'current_pin' => ['nullable', 'string', 'digits:6'],
            'email_code' => ['nullable', 'string', 'digits:6'],
        ]);

        return $this->guarded($request, function (User $user) use ($data): array {
            $changing = $user->pin_hash !== null;
            // A refused PIN must not use up the code.
            if (PinAccessService::isWeak($data['pin'], (string) $user->mobile)) {
                throw new DomainConflictException('pin_weak', 'This PIN is too easy to guess.', [], 422);
            }
            if ($changing) {
                $this->pins->confirmOwnPin($user, (string) ($data['current_pin'] ?? ''));
            } else {
                $email = $this->recovery->useCode($user, 'email', (string) ($data['email_code'] ?? ''));
                if ($email === null) {
                    throw new DomainConflictException('code_invalid', 'The code is not correct or has expired.', [], 422);
                }
                $this->assertFree($email, $user);
                $this->markVerified($user, $email);
            }
            $token = $user->currentAccessToken();
            $this->pins->setPersonal($user, $data['pin'], $token instanceof PersonalAccessToken ? (int) $token->getKey() : null);
            $this->recovery->endLinks($user->id);
            if ($changing) {
                $this->recovery->notify($user, 'pin_changed');
            }

            return ['has_pin' => true];
        });
    }

    /** Step one of changing the recovery email: the current PIN, then a code to the new address. */
    public function changeEmail(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_pin' => ['required', 'string', 'digits:6'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->id)],
        ]);

        return $this->guarded($request, function (User $user) use ($data): array {
            $this->pins->confirmOwnPin($user, $data['current_pin']);
            $this->recovery->sendCode($user, $data['email'], 'change');

            return ['email_hint' => AccountRecoveryService::hint($data['email'])];
        });
    }

    public function confirmEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['email_code' => ['required', 'string', 'digits:6']]);

        return $this->guarded($request, function (User $user) use ($data): array {
            $email = $this->recovery->useCode($user, 'change', $data['email_code']);
            if ($email === null) {
                throw new DomainConflictException('code_invalid', 'The code is not correct or has expired.', [], 422);
            }
            $this->assertFree($email, $user);
            $old = $user->email;
            $this->markVerified($user, $email);
            $this->recovery->endLinks($user->id);
            foreach ($this->pins->ownedMemberships($user) as $membership) {
                $this->auditLogger->log('auth.recovery_email_changed', $user, $membership->company_id, $user);
            }
            if ($old !== null && $old !== $email) {
                $this->recovery->notify($user, 'email_changed', $old);
            }

            return ['email' => $email];
        });
    }

    private function markVerified(User $user, string $email): void
    {
        $new = $user->email !== $email || $user->email_verified_at === null;
        $user->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        if ($new) {
            foreach ($this->pins->ownedMemberships($user) as $membership) {
                $this->auditLogger->log('auth.email_verified', $user, $membership->company_id, $user);
            }
        }
    }

    private function assertFree(string $email, User $user): void
    {
        if (User::query()->where('email', $email)->whereKeyNot($user->id)->exists()) {
            throw new DomainConflictException('email_in_use', 'Another account already uses this email.', [], 422);
        }
    }

    /**
     * Only an owner, and only from a session of their own: a staff or driver PIN is known to the
     * company that set it and must never reach the person's owner credentials.
     *
     * @param  callable(User): array<string, mixed>  $work
     */
    private function guarded(Request $request, callable $work): JsonResponse
    {
        $user = $request->user();
        $bound = PersonalAccessToken::boundCompanyId($user);
        $owned = $this->pins->ownedMemberships($user);
        if ($user->isPlatformAdmin() || $owned->isEmpty()
            || ($bound !== null && ! $owned->contains(fn ($m) => $m->company_id === $bound && $m->role === TenantRole::Owner))) {
            return ApiResponse::error('forbidden', 'Only an owner signed in as themselves can do this.', 403);
        }

        try {
            return ApiResponse::success($work($user));
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }
    }
}
