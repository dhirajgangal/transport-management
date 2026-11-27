<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MfaController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->isPlatformAdmin()) {
            return ApiResponse::error('forbidden', 'Only platform administrators can configure MFA.', 403);
        }

        $secret = Totp::generateSecret();
        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_confirmed_at' => null,
            'mfa_passed_at' => null,
        ])->save();

        $account = $user->email ?? $user->mobile ?? ('user-'.$user->id);

        return ApiResponse::success([
            'secret' => $secret,
            'otpauth_url' => Totp::provisioningUri($secret, $account),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! $user->isPlatformAdmin() || blank($user->mfa_secret)) {
            return ApiResponse::error('mfa_not_started', 'Start MFA setup first.', 422);
        }

        if (! Totp::verify($user->mfa_secret, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => ['Invalid MFA code.'],
            ]);
        }

        $user->forceFill([
            'mfa_confirmed_at' => now(),
            'mfa_passed_at' => now(),
        ])->save();

        $this->auditLogger->log('auth.platform.mfa_enabled', $user);

        return ApiResponse::success(['mfa_enabled' => true]);
    }

    public function verify(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! $user->isPlatformAdmin() || ! $user->hasMfaEnabled()) {
            return ApiResponse::error('mfa_not_enabled', 'MFA is not enabled for this account.', 422);
        }

        if (! Totp::verify($user->mfa_secret, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => ['Invalid MFA code.'],
            ]);
        }

        $user->forceFill(['mfa_passed_at' => now()])->save();
        $this->auditLogger->log('auth.platform.mfa_verified', $user);

        return ApiResponse::success(['mfa_satisfied' => true]);
    }
}
