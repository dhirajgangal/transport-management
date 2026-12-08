<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\AccountRecoveryService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TemporaryPinService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\DeviceTokenResource;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        // Once every company of this person is on a PIN (or turned off), or password sign-in is retired,
        // the password opens nothing on mobile. The web console is not affected.
        if (! $user->isPlatformAdmin() && (! config('auth_policy.legacy_password')
            || ($user->activeMemberships()->exists() && ! $user->activeMemberships()->openToSignIn(true)->exists()))) {
            return ApiResponse::error('pin_required', 'Sign in with your mobile number and 6-digit PIN. Update the app if you cannot.', 422);
        }

        return $this->signedIn($request, $user);
    }

    /**
     * Mobile number + PIN for everyone. Companies are named only after the PIN has opened them, and an
     * owner confirms a new phone with the code sent to their email.
     */
    public function pinLogin(Request $request, PinAccessService $pins, AccountRecoveryService $recovery): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string', 'max:20'],
            // 4 digits only for PINs set before the 6-digit policy.
            'pin' => ['required', 'string', 'regex:/^(\d{4}|\d{6})$/'],
            'email_code' => ['nullable', 'string', 'digits:6'],
            'company_id' => ['nullable', 'integer'],
            // Not every phone can make a UUID; accepted as password sign-in accepts it.
            'device_uuid' => ['nullable', 'string', 'max:64'],
            'device_name' => ['nullable', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $matched = $pins->attempt($data['mobile'], $data['pin'], $data['device_uuid'] ?? null);
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }
        if (isset($data['company_id'])) {
            $matched = $matched->where('company_id', (int) $data['company_id'])->values();
        }
        if ($matched->isEmpty()) {
            return ApiResponse::error('pin_invalid', 'The mobile number or PIN is not correct.', 422);
        }

        // Companies are named only after the PIN has opened them.
        if ($matched->count() > 1) {
            return ApiResponse::success(['choose_company' => $matched->map(fn (CompanyMembership $m): array => [
                'id' => $m->company_id, 'name' => $m->company?->name, 'role' => $m->role->value,
            ])->all()]);
        }

        $membership = $matched->first();
        $user = User::query()->findOrFail($membership->user_id);

        // The operator checked who this is before issuing it, so no emailed code is asked for.
        if ($membership->temporaryCredential !== null) {
            return $this->signedIn($request, $user, (int) $membership->company_id, $membership);
        }

        if ($membership->role === TenantRole::Owner && config('auth_policy.owner_device_check')) {
            $deviceUuid = trim((string) ($data['device_uuid'] ?? ''));
            if ($deviceUuid === '' || $user->email === null) {
                return ApiResponse::error('device_check_unavailable', 'This phone cannot be confirmed. Update the app and try again.', 422);
            }
            try {
                $challenge = $this->confirmOwnerDevice($user, (int) $membership->company_id, hash('sha256', $deviceUuid), $data['email_code'] ?? null, $recovery);
            } catch (DomainConflictException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
            }
            if ($challenge !== null) {
                return $challenge;
            }
        }

        if (strlen($data['pin']) === PinAccessService::LENGTH && $membership->pin_migrated_at === null) {
            // This phone signs in with 6 digits: from now on the old ways are refused here.
            $membership->forceFill(['pin_migrated_at' => now()])->save();
        }

        return $this->signedIn($request, $user, (int) $membership->company_id);
    }

    /** Null when the phone is confirmed; otherwise the answer asking for the emailed code. */
    private function confirmOwnerDevice(User $user, int $companyId, string $device, ?string $code, AccountRecoveryService $recovery): ?JsonResponse
    {
        $row = DB::table('pin_known_devices')->where('user_id', $user->id)->where('device_key', $device);
        // Confirmed by an emailed code, or by the password when the account moved to a PIN here.
        if ((clone $row)->whereNotNull('verified_at')->exists()) {
            return null;
        }
        if ($code === null) {
            $recovery->sendCode($user, (string) $user->email, 'device', $device);

            return ApiResponse::success(['verify_device' => ['email_hint' => AccountRecoveryService::hint($user->email)]]);
        }
        if ($recovery->useCode($user, 'device', $code, $device) === null) {
            return ApiResponse::error('code_invalid', 'The code is not correct or has expired.', 422);
        }
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->auditLogger->log('auth.email_verified', $user, $companyId, $user);
        } else {
            $recovery->notify($user, 'new_device');
        }
        $row->update(['verified_at' => now(), 'updated_at' => now()]);
        $this->auditLogger->log('auth.device_authorized', $user, $companyId, $user);

        return null;
    }

    /**
     * @param  int|null  $companyId  set for a PIN sign-in, which is limited to that company
     * @param  CompanyMembership|null  $temporary  opened with a temporary PIN: the session may only set a PIN
     */
    private function signedIn(Request $request, User $user, ?int $companyId = null, ?CompanyMembership $temporary = null): JsonResponse
    {
        $deviceUuid = $request->input('device_uuid') ?? (string) Str::uuid();

        $user->tokens()
            ->where('device_uuid', $deviceUuid)
            ->delete();

        $newToken = $user->createToken(
            name: $request->input('device_name') ?? 'mobile',
            abilities: ['access'],
            expiresAt: $companyId === null ? null : now()->addDays(PinAccessService::SESSION_DAYS),
        );

        $newToken->accessToken->forceFill([
            'device_uuid' => $deviceUuid,
            'device_name' => $request->input('device_name') ?? 'mobile',
            'platform' => $request->input('platform'),
            'company_id' => $companyId,
        ])->save();

        if ($temporary !== null) {
            app(TemporaryPinService::class)->restrict($temporary, PersonalAccessToken::query()->findOrFail($newToken->accessToken->getKey()), $user);
        }

        if ($companyId !== null) {
            $keep = $user->tokens()->where('company_id', $companyId)->orderByDesc('id')->limit(PinAccessService::DEVICES)->pluck('id');
            $user->tokens()->where('company_id', $companyId)->whereNotIn('id', $keep)->delete();
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->auditLogger->log($companyId === null ? 'auth.mobile.login' : 'auth.mobile.pin_login', $user, $companyId, meta: [
            'device_uuid' => $deviceUuid,
        ]);

        $memberships = $user->activeMemberships()->with('company')
            ->openToSignIn($companyId === null)
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))->get();

        return ApiResponse::success([
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'pin_session' => $companyId !== null,
            'has_pin' => $user->pin_hash !== null,
            'pin_setup_required' => $temporary !== null || ($companyId === null && app(PinAccessService::class)->awaitingPin($user)->isNotEmpty()),
            'pin_temporary' => $temporary !== null,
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
        $bound = PersonalAccessToken::boundCompanyId($request->user());
        $tokens = $request->user()->tokens()->when($bound !== null, fn ($q) => $q->where('company_id', $bound))->latest()->get();

        return ApiResponse::success([
            'devices' => DeviceTokenResource::collection($tokens)->resolve(),
        ]);
    }

    public function revokeDevice(Request $request, int $tokenId): JsonResponse
    {
        $bound = PersonalAccessToken::boundCompanyId($request->user());
        $token = $request->user()->tokens()->whereKey($tokenId)->when($bound !== null, fn ($q) => $q->where('company_id', $bound))->first();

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
