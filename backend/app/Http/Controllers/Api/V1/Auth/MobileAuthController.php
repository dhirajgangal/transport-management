<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\DeviceTokenResource;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;

class MobileAuthController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $this->ensureIsNotRateLimited($request);

        $user = User::query()->findByLoginIdentifier($request->string('login')->toString())->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($this->throttleKey($request), 60);

            throw ValidationException::withMessages([
                'login' => ['Invalid credentials.'],
            ]);
        }

        if ($user->status !== 'active') {
            return ApiResponse::error('account_inactive', 'Account is inactive.', 403);
        }

        RateLimiter::clear($this->throttleKey($request));

        $deviceUuid = $request->input('device_uuid', (string) Str::uuid());

        $user->tokens()
            ->where('device_uuid', $deviceUuid)
            ->delete();

        $newToken = $user->createToken(
            name: $request->input('device_name', 'mobile'),
            abilities: ['access'],
        );

        $newToken->accessToken->forceFill([
            'device_uuid' => $deviceUuid,
            'device_name' => $request->input('device_name', 'mobile'),
            'platform' => $request->input('platform'),
        ])->save();

        $user->forceFill(['last_login_at' => now()])->save();
        $this->auditLogger->log('auth.mobile.login', $user, meta: [
            'device_uuid' => $deviceUuid,
        ]);

        $memberships = $user->activeMemberships()->with('company')->get();

        return ApiResponse::success([
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'user' => (new UserResource($user))->resolve(),
            'memberships' => MembershipResource::collection($memberships)->resolve(),
            'device' => (new DeviceTokenResource($newToken->accessToken->fresh()))->resolve(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token !== null && ! $token instanceof TransientToken) {
            $token->delete();
        }

        $this->auditLogger->log('auth.mobile.logout', $user);

        return ApiResponse::success(['logged_out' => true]);
    }

    public function devices(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()->latest()->get();

        return ApiResponse::success([
            'devices' => DeviceTokenResource::collection($tokens)->resolve(),
        ]);
    }

    public function revokeDevice(Request $request, int $tokenId): JsonResponse
    {
        $token = $request->user()->tokens()->whereKey($tokenId)->first();

        if ($token === null) {
            return ApiResponse::error('not_found', 'Device token not found.', 404);
        }

        $token->delete();
        $this->auditLogger->log('auth.mobile.device_revoked', $request->user(), meta: [
            'token_id' => $tokenId,
        ]);

        return ApiResponse::success(['revoked' => true]);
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
        return 'mobile-login:'.Str::lower($request->string('login')->toString()).'|'.$request->ip();
    }
}
