<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Platform\Services\PlatformMfaRequirement;
use App\Domain\Platform\Services\PlatformMfaSession;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlatformAuthController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PlatformMfaSession $mfa,
        private readonly PlatformMfaRequirement $mfaRequirement,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $this->ensureIsNotRateLimited($request);

        $user = User::query()->findByLoginIdentifier($request->string('login')->toString())->first();

        if ($user === null || ! $user->isPlatformAdmin() || ! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($this->throttleKey($request), 60);

            throw ValidationException::withMessages([
                'login' => ['Invalid platform credentials.'],
            ]);
        }

        if ($user->status !== 'active') {
            return ApiResponse::error('account_inactive', 'Platform account is inactive.', 403);
        }

        RateLimiter::clear($this->throttleKey($request));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->mfa->forget($request);

        $user->forceFill(['last_login_at' => now()])->save();

        $this->auditLogger->log('auth.platform.login', $user);

        if ($user->hasMfaEnabled()) {
            $user->forceFill(['mfa_passed_at' => null])->save();
        }

        $mfaRequired = $this->mfaRequirement->enforced();

        return ApiResponse::success([
            'mfa_required' => $mfaRequired,
            'mfa_setup_required' => $mfaRequired && ! $user->hasMfaEnabled(),
            'user' => (new UserResource($user))->resolve(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user) {
            $user->forceFill(['mfa_passed_at' => null])->save();
            $this->auditLogger->log('auth.platform.logout', $user);
        }

        return ApiResponse::success(['logged_out' => true]);
    }

    public function session(Request $request): JsonResponse
    {
        $mfaRequired = $this->mfaRequirement->enforced();

        return ApiResponse::success([
            'user' => (new UserResource($request->user()))->resolve(),
            'mfa_satisfied' => ! $mfaRequired || $this->mfa->satisfied($request, $request->user()),
            'mfa_setup_required' => $mfaRequired && ! $request->user()->hasMfaEnabled(),
        ]);
    }

    private function ensureIsNotRateLimited(LoginRequest $request): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey($request));

        throw ValidationException::withMessages([
            'login' => ["Too many login attempts. Try again in {$seconds} seconds."],
        ]);
    }

    private function throttleKey(LoginRequest $request): string
    {
        return 'platform-login:'.Str::lower($request->string('login')->toString()).'|'.$request->ip();
    }
}
