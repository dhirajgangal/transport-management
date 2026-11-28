<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Platform\Services\PlatformMfaSession;
use App\Domain\Platform\Services\PlatformRecoveryCodes;
use App\Domain\Platform\Services\PlatformStepUp;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MfaController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PlatformMfaSession $mfa,
        private readonly PlatformRecoveryCodes $recoveryCodes,
        private readonly PlatformStepUp $stepUp,
    ) {}

    /**
     * Creates a pending secret. The current authenticator keeps working until the new one is
     * confirmed. Replacing one needs a verified session, the password and a current code or an
     * unused recovery code.
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->isPlatformAdmin()) {
            return ApiResponse::error('forbidden', 'Only platform administrators can configure MFA.', 403);
        }

        if ($user->hasMfaEnabled()) {
            if (! $this->mfa->satisfied($request, $user)) {
                return ApiResponse::error('mfa_verification_required', 'Verify the current authenticator first.', 409);
            }
            $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:40']]);
            $this->stepUp->confirm($user, $data['password'], $data['code'], 'replace_authenticator', allowRecoveryCode: true);
            $this->auditLogger->log('auth.platform.mfa_replacement_started', $user);
        }

        $secret = Totp::generateSecret();
        // A secret that was never confirmed (it may have been seen or copied) is discarded here.
        $attributes = ['mfa_pending_secret' => $secret];
        if (! $user->hasMfaEnabled()) {
            $attributes['mfa_secret'] = null;
        }
        $user->forceFill($attributes)->save();

        $account = $user->email ?? $user->mobile ?? ('user-'.$user->id);

        return ApiResponse::success([
            'secret' => $secret,
            'otpauth_url' => Totp::provisioningUri($secret, $account),
        ]);
    }

    /** Activates the pending secret and returns new recovery codes, shown this once. */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ], ['code.digits' => 'Enter the 6-digit code.']);
        $code = $request->string('code')->toString();

        $result = DB::transaction(function () use ($request, $code): ?array {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! $user->isPlatformAdmin() || blank($user->mfa_pending_secret)) {
                return null;
            }
            // Replacing is only possible from a session that passed the current authenticator.
            if ($user->hasMfaEnabled() && ! $this->mfa->satisfied($request, $user)) {
                return null;
            }
            if (! Totp::verify($user->mfa_pending_secret, $code)) {
                throw ValidationException::withMessages(['code' => ['Invalid MFA code.']]);
            }
            $user->forceFill([
                'mfa_secret' => $user->mfa_pending_secret,
                'mfa_pending_secret' => null,
                'mfa_confirmed_at' => now(),
                'mfa_passed_at' => now(),
            ])->save();

            return [$user, $this->recoveryCodes->generate($user)];
        });

        if ($result === null) {
            return ApiResponse::error('mfa_not_started', 'Start MFA setup first.', 422);
        }

        [$user, $codes] = $result;
        $this->mfa->mark($request, $user);
        $this->auditLogger->log('auth.platform.mfa_enabled', $user);
        $this->auditLogger->log('auth.platform.mfa_recovery_codes_generated', $user, null, $user, ['reason' => 'enrolment']);

        return ApiResponse::success(['mfa_enabled' => true, 'recovery_codes' => $codes]);
    }

    public function verify(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ], ['code.digits' => 'Enter the 6-digit code.']);

        $user = $request->user();

        if (! $user->isPlatformAdmin() || ! $user->hasMfaEnabled()) {
            return ApiResponse::error('mfa_not_enabled', 'MFA is not enabled for this account.', 422);
        }

        if (! Totp::verify($user->mfa_secret, $request->string('code')->toString())) {
            $this->auditLogger->log('auth.platform.mfa_failed', $user);

            throw ValidationException::withMessages([
                'code' => ['Invalid MFA code.'],
            ]);
        }

        $user->forceFill(['mfa_passed_at' => now()])->save();
        $this->mfa->mark($request, $user);
        $this->auditLogger->log('auth.platform.mfa_verified', $user);

        return ApiResponse::success(['mfa_satisfied' => true]);
    }

    /** A recovery code replaces the authenticator code once, for a password-authenticated session. */
    public function recover(Request $request): JsonResponse
    {
        $data = $request->validate(['recovery_code' => ['required', 'string', 'max:40']]);
        $user = $request->user();

        if (! $user->isPlatformAdmin() || ! $user->hasMfaEnabled()) {
            return ApiResponse::error('mfa_not_enabled', 'MFA is not enabled for this account.', 422);
        }

        if (! $this->recoveryCodes->consume($user, $data['recovery_code'])) {
            $this->auditLogger->log('auth.platform.mfa_recovery_failed', $user);

            return ApiResponse::error('recovery_code_invalid', 'That recovery code is not valid or was already used.', 422);
        }

        $user->forceFill(['mfa_passed_at' => now()])->save();
        $this->mfa->mark($request, $user);
        $status = $this->recoveryCodes->status($user);
        $this->auditLogger->log('auth.platform.mfa_recovery_used', $user, null, $user, ['remaining' => $status['remaining']]);

        return ApiResponse::success(['mfa_satisfied' => true, 'remaining' => $status['remaining']]);
    }

    public function recoveryStatus(Request $request): JsonResponse
    {
        return ApiResponse::success($this->recoveryCodes->status($request->user()));
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:40']]);
        $user = $request->user();
        $this->stepUp->confirm($user, $data['password'], $data['code'], 'regenerate_recovery_codes');
        $codes = $this->recoveryCodes->generate($user);
        $this->auditLogger->log('auth.platform.mfa_recovery_codes_generated', $user, null, $user, ['reason' => 'regenerated']);

        return ApiResponse::success(['recovery_codes' => $codes]);
    }
}
