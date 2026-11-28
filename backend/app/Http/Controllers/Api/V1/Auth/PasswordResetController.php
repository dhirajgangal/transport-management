<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Platform\Support\PlatformPasswordPolicy;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function forgot(Request $request): JsonResponse
    {
        $request->validate([
            'login' => ['required', 'string', 'max:255'],
        ]);

        $login = $request->string('login')->toString();
        $user = User::query()->findByLoginIdentifier($login)->first();

        // Always return success to avoid account enumeration.
        if ($user !== null) {
            $plain = Str::random(64);
            DB::table('login_password_reset_tokens')->updateOrInsert(
                ['identifier' => $login],
                [
                    'token' => Hash::make($plain),
                    'created_at' => now(),
                ],
            );

            // Local/dev: return reset token in meta only when APP_DEBUG is true.
            $meta = [];
            if (config('app.debug')) {
                $meta['debug_reset_token'] = $plain;
            }

            $this->auditLogger->log('auth.password_reset_requested', $user, meta: [
                'identifier_type' => filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'mobile',
            ]);

            return ApiResponse::success([
                'requested' => true,
            ], $meta);
        }

        return ApiResponse::success(['requested' => true]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $login = $request->string('login')->toString();
        $row = DB::table('login_password_reset_tokens')->where('identifier', $login)->first();

        if ($row === null || ! Hash::check($request->string('token')->toString(), $row->token)) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset token.'],
            ]);
        }

        if ($row->created_at !== null && now()->subHour()->greaterThan($row->created_at)) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset token.'],
            ]);
        }

        $user = User::query()->findByLoginIdentifier($login)->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'login' => ['Account not found.'],
            ]);
        }

        if ($user->isPlatformAdmin()) {
            $request->validate(['password' => [PlatformPasswordPolicy::rule()]]);
        }

        $user->forceFill([
            'password' => $request->string('password')->toString(),
        ])->save();

        $user->tokens()->delete();
        DB::table('login_password_reset_tokens')->where('identifier', $login)->delete();

        $this->auditLogger->log('auth.password_reset_completed', $user);

        return ApiResponse::success(['reset' => true]);
    }
}
