<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Enums\SalaryType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use App\Http\Resources\Masters\DriverResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DriverController extends Controller
{
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to list drivers.', 403);
        }

        $query = Driver::query()->with(['currentAssignment.vehicle', 'membership']);

        if ($this->masterAccess->isDriver($request->user())) {
            $query->where('user_id', $request->user()->id);
        }

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('mobile', 'like', '%'.$search.'%')
                    ->orWhere('licence_number', 'like', '%'.$search.'%');
            });
        }

        if ($request->string('employment_status')->toString() === DriverEmploymentStatus::Archived->value) {
            if (! $this->masterAccess->canManage($request->user())) {
                return ApiResponse::error('forbidden', 'Not allowed to list archived drivers.', 403);
            }
            $query->onlyTrashed();
        }

        if ($request->filled('employment_status')) {
            $query->where('employment_status', $request->string('employment_status')->toString());
        }

        $paginator = $query->orderBy('name')->paginate(
            min(100, max(1, $request->integer('per_page', 20))),
        );

        return ApiResponse::success([
            'drivers' => DriverResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    private const LOGIN_ONLY_FIELDS = ['create_login', 'password', 'user_id', 'email', 'pin', 'pin_confirmation'];

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to create drivers.', 403);
        }

        $companyId = $this->tenantContext->companyId();
        $data = $this->validateDriver($request, $companyId);
        $pin = isset($data['pin']) && $data['pin'] !== '' ? (string) $data['pin'] : null;
        if ($pin !== null && ! $this->mayManageDriverAccess($request)) {
            return ApiResponse::error('forbidden', 'Not allowed to manage driver sign-in.', 403);
        }

        try {
            $driver = $this->createDriver($request, $data, $companyId, $pin);
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        return ApiResponse::success([
            'driver' => (new DriverResource($driver))->resolve(),
        ], status: 201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createDriver(Request $request, array $data, int $companyId, ?string $pin): Driver
    {
        return DB::transaction(function () use ($data, $request, $companyId, $pin) {
            $userId = null;
            $membershipId = null;

            if ($request->boolean('create_login')) {
                $login = $this->createDriverLogin($request, $companyId, $data);
                $userId = $login['user']->id;
                $membershipId = $login['membership']->id;
            } elseif (! empty($data['user_id'])) {
                $membership = CompanyMembership::query()
                    ->where('company_id', $companyId)
                    ->where('user_id', $data['user_id'])
                    ->where('role', TenantRole::Driver)
                    ->first();

                if ($membership === null) {
                    throw ValidationException::withMessages([
                        'user_id' => ['This user is not a driver in this company.'],
                    ]);
                }

                $userId = $membership->user_id;
                $membershipId = $membership->id;
            }

            $driver = Driver::query()->create([
                ...collect($data)->except(self::LOGIN_ONLY_FIELDS)->all(),
                'company_id' => $companyId,
                'user_id' => $userId,
                'membership_id' => $membershipId,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->auditLogger->log('driver.created', $request->user(), $companyId, $driver);
            // App login is part of the same save: a refused PIN leaves no driver half made.
            if ($pin !== null) {
                $this->enableLogin($request, $driver, $pin);
            }

            return $driver->load(['currentAssignment.vehicle', 'membership', 'user']);
        });
    }

    public function show(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Driver::query()->withTrashed($this->masterAccess->canManage($request->user()))->with(['currentAssignment.vehicle', 'membership', 'user'])->findOrFail($driver);

        if ($this->masterAccess->isDriver($request->user()) && $model->user_id !== $request->user()->id) {
            return ApiResponse::error('forbidden', 'Not your driver profile.', 403);
        }

        return ApiResponse::success([
            'driver' => (new DriverResource($model))->resolve(),
        ]);
    }

    public function update(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Driver::query()->findOrFail($driver);
        $data = $this->validateDriver($request, $this->tenantContext->companyId(), $model->id, partial: true);
        $pin = isset($data['pin']) && $data['pin'] !== '' ? (string) $data['pin'] : null;
        $movesLogin = isset($data['mobile']) && $model->user_id !== null
            && PinAccessService::normalizeMobile((string) $data['mobile']) !== PinAccessService::normalizeMobile((string) $model->mobile);
        if (($pin !== null || $movesLogin) && ! $this->mayManageDriverAccess($request)) {
            return ApiResponse::error('forbidden', 'Not allowed to manage driver sign-in.', 403);
        }

        try {
            DB::transaction(function () use ($request, $model, $data, $pin, $movesLogin): void {
                // Other details never touch the login. A new number moves the login with it.
                if ($movesLogin) {
                    $this->moveLoginMobile($request, $model, (string) $data['mobile']);
                }
                $model->fill([
                    ...collect($data)->except(self::LOGIN_ONLY_FIELDS)->all(),
                    'updated_by' => $request->user()->id,
                ])->save();
                $this->auditLogger->log('driver.updated', $request->user(), $model->company_id, $model);
                if ($pin !== null) {
                    $this->enableLogin($request, $model, $pin);
                }
            });
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        return ApiResponse::success([
            'driver' => (new DriverResource($model->fresh(['currentAssignment.vehicle', 'membership', 'user'])))->resolve(),
        ]);
    }

    public function archive(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Driver::query()->findOrFail($driver);
        $model->forceFill(['employment_status' => DriverEmploymentStatus::Archived])->save();
        $model->delete();
        // A removed driver can no longer sign in with the PIN.
        $membership = $model->user_id === null ? null : CompanyMembership::query()
            ->where('company_id', $model->company_id)->where('user_id', $model->user_id)->where('role', TenantRole::Driver)->first();
        if ($membership !== null) {
            app(PinAccessService::class)->remove($membership, $request->user());
        }

        $this->auditLogger->log('driver.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    public function restore(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Driver::onlyTrashed()->findOrFail($driver);
        DB::transaction(function () use ($model): void {
            DriverVehicleAssignment::query()->where('driver_id', $model->id)->whereNull('assigned_to')
                ->update(['assigned_to' => now()]);
            $model->restore();
            $model->forceFill(['employment_status' => DriverEmploymentStatus::Active])->save();
        });

        $this->auditLogger->log('driver.restored', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'driver' => (new DriverResource($model->fresh(['currentAssignment.vehicle', 'membership', 'user'])))->resolve(),
        ]);
    }

    public function createLogin(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to create driver login.', 403);
        }

        $membership = $this->masterAccess->membershipFor($request->user());
        if ($membership === null || ! $membership->can('company.team.manage')) {
            // Owners/staff with masters.manage may still create driver login if they manage masters;
            // tighten: require team.manage OR owner role.
            if ($membership === null || $membership->role === TenantRole::Driver) {
                return ApiResponse::error('forbidden', 'Not allowed to create driver login accounts.', 403);
            }
        }

        $model = Driver::query()->findOrFail($driver);
        if ($model->user_id) {
            return ApiResponse::error('already_linked', 'Driver already has a login account.', 422);
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $login = DB::transaction(function () use ($request, $model, $data) {
            return $this->createDriverLogin($request, $model->company_id, [
                'name' => $model->name,
                'mobile' => $model->mobile,
                'password' => $data['password'],
                'email' => $data['email'] ?? null,
            ]);
        });

        $model->forceFill([
            'user_id' => $login['user']->id,
            'membership_id' => $login['membership']->id,
        ])->save();

        $this->auditLogger->log('driver.login_created', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'driver' => (new DriverResource($model->fresh(['currentAssignment.vehicle', 'membership', 'user'])))->resolve(),
        ], status: 201);
    }

    /**
     * Gives a driver mobile number + PIN sign-in, creating the login for this driver profile first
     * when there is none. The same call resets a forgotten PIN.
     */
    public function setPin(Request $request, int $driver, PinAccessService $pins): JsonResponse
    {
        if (! $this->mayManageDriverAccess($request)) {
            return ApiResponse::error('forbidden', 'Not allowed to manage driver sign-in.', 403);
        }
        $data = $request->validate([
            'pin' => ['required', 'string', 'digits:6'],
            // Optional, so older apps that send the PIN once keep working.
            'pin_confirmation' => ['sometimes', 'string', 'same:pin'],
        ]);
        $model = Driver::query()->findOrFail($driver);

        try {
            DB::transaction(fn () => $this->enableLogin($request, $model, (string) $data['pin']));
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }

        return ApiResponse::success(['driver' => (new DriverResource($model->fresh(['currentAssignment.vehicle', 'membership', 'user'])))->resolve()]);
    }

    /**
     * Mobile number and PIN sign-in for this driver. The login is made from the driver's own number the first
     * time (an existing user with that number is reused, never duplicated); afterwards the same call changes the PIN.
     */
    private function enableLogin(Request $request, Driver $model, string $pin): void
    {
        $pins = app(PinAccessService::class);
        if ($model->user_id === null) {
            $login = $this->createDriverLogin($request, $model->company_id, [
                'name' => $model->name,
                'mobile' => $model->mobile,
                'password' => Str::random(48),
            ]);
            $model->forceFill(['user_id' => $login['user']->id, 'membership_id' => $login['membership']->id])->save();
        }
        $membership = CompanyMembership::query()->where('company_id', $model->company_id)->where('user_id', $model->user_id)->first();
        if ($membership === null || $membership->role !== TenantRole::Driver) {
            throw new DomainConflictException('pin_not_allowed', 'This login is not a driver login.', [], 422);
        }
        $pins->set($membership, $pin, $request->user());
        // Older profiles carry the user but not the membership.
        $model->forceFill(['membership_id' => $membership->id])->save();
    }

    /**
     * A driver who signs in keeps one number: the login follows the profile's new number. Refused when the
     * login is shared with another company or another person already has the number. Sessions end.
     */
    private function moveLoginMobile(Request $request, Driver $model, string $mobile): void
    {
        $user = User::query()->findOrFail($model->user_id);
        $elsewhere = CompanyMembership::query()->where('user_id', $user->id)->where('company_id', '!=', $model->company_id)->exists();
        if ($elsewhere || $user->isPlatformAdmin()) {
            throw new DomainConflictException('login_mobile_shared', 'This login is also used in another company. Turn off app login first, or keep the number.', [], 422);
        }
        $ten = PinAccessService::normalizeMobile($mobile);
        $taken = User::query()->where('id', '!=', $user->id)
            ->where(fn ($q) => $q->where('mobile', $mobile)->orWhere('mobile', $ten)->orWhere('mobile', '+91'.$ten))->exists();
        if ($taken) {
            throw new DomainConflictException('mobile_in_use', 'Another login already uses this mobile number.', [], 422);
        }
        $user->forceFill(['mobile' => $mobile])->save();
        $membership = CompanyMembership::query()->where('company_id', $model->company_id)->where('user_id', $user->id)->first();
        if ($membership !== null) {
            app(PinAccessService::class)->revokeSessions($membership);
        }
        DB::table('pin_known_devices')->where('user_id', $user->id)->whereNull('verified_at')->delete();
        $this->auditLogger->log('driver.login_mobile_changed', $request->user(), $model->company_id, $model);
    }

    public function removePin(Request $request, int $driver, PinAccessService $pins): JsonResponse
    {
        if (! $this->mayManageDriverAccess($request)) {
            return ApiResponse::error('forbidden', 'Not allowed to manage driver sign-in.', 403);
        }
        $model = Driver::query()->findOrFail($driver);
        $membership = CompanyMembership::query()->where('company_id', $model->company_id)->where('user_id', $model->user_id)
            ->where('role', TenantRole::Driver)->first();
        if ($membership !== null) {
            $pins->disable($membership, $request->user());
        }

        return ApiResponse::success(['driver' => (new DriverResource($model->fresh(['currentAssignment.vehicle', 'membership', 'user'])))->resolve()]);
    }

    private function mayManageDriverAccess(Request $request): bool
    {
        $membership = $this->masterAccess->membershipFor($request->user());

        return $membership !== null && $membership->role !== TenantRole::Driver && $this->masterAccess->canManage($request->user());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, membership: CompanyMembership}
     */
    private function createDriverLogin(Request $request, int $companyId, array $data): array
    {
        $existing = User::query()->where('mobile', $data['mobile'])->first();

        if ($existing) {
            $alreadyMember = CompanyMembership::query()
                ->where('company_id', $companyId)
                ->where('user_id', $existing->id)
                ->exists();

            if ($alreadyMember) {
                $membership = CompanyMembership::query()
                    ->where('company_id', $companyId)
                    ->where('user_id', $existing->id)
                    ->firstOrFail();

                if ($membership->role !== TenantRole::Driver) {
                    throw ValidationException::withMessages([
                        'mobile' => ['This mobile number already belongs to a non-driver user in this company.'],
                    ]);
                }

                return ['user' => $existing, 'membership' => $membership];
            }

            $this->entitlements->assertQuota($companyId, 'users');
            $membership = CompanyMembership::query()->create([
                'company_id' => $companyId,
                'user_id' => $existing->id,
                'role' => TenantRole::Driver,
                'status' => MembershipStatus::Active,
                'invited_by' => $request->user()->id,
                'invited_at' => now(),
                'accepted_at' => now(),
            ]);

            return ['user' => $existing, 'membership' => $membership];
        }

        $this->entitlements->assertQuota($companyId, 'users');
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'mobile' => $data['mobile'],
            'password' => Hash::make($data['password'] ?? 'Password1!'),
            'status' => 'active',
        ]);

        $membership = CompanyMembership::query()->create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'role' => TenantRole::Driver,
            'status' => MembershipStatus::Active,
            'invited_by' => $request->user()->id,
            'invited_at' => now(),
            'accepted_at' => now(),
        ]);

        return ['user' => $user, 'membership' => $membership];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDriver(Request $request, ?int $companyId, ?int $ignoreId = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $newLoginUser = $request->boolean('create_login')
            && ! User::query()->where('mobile', $request->input('mobile'))->exists();
        $emailUniqueness = $newLoginUser ? [Rule::unique('users', 'email')] : [];

        return $request->validate([
            'name' => [$required, 'string', 'max:160'],
            'mobile' => [
                $required,
                'string',
                'max:20',
                Rule::unique('drivers', 'mobile')
                    ->where(fn ($q) => $q->where('company_id', $companyId)->whereNull('deleted_at'))
                    ->ignore($ignoreId),
            ],
            'address' => ['nullable', 'string', 'max:500'],
            'licence_number' => ['nullable', 'string', 'max:64'],
            'licence_type' => ['nullable', 'string', 'max:64'],
            'licence_issued_on' => ['nullable', 'date'],
            'licence_expires_on' => ['nullable', 'date', 'after_or_equal:licence_issued_on'],
            'joined_on' => ['nullable', 'date'],
            'salary_type' => ['nullable', Rule::enum(SalaryType::class)],
            'compensation_type' => ['nullable', Rule::enum(DriverCompensationType::class)],
            'salary_amount' => ['nullable', 'numeric', 'min:0'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'],
            'emergency_contact_mobile' => ['nullable', 'string', 'max:20'],
            'employment_status' => ['sometimes', Rule::enum(DriverEmploymentStatus::class)],
            'notes' => ['nullable', 'string'],
            'create_login' => ['sometimes', 'boolean'],
            'password' => ['required_if:create_login,true', 'nullable', 'string', 'min:8'],
            'user_id' => ['sometimes', 'nullable', 'integer'],
            'email' => ['nullable', 'email', 'max:190', ...$emailUniqueness],
            // App login with the driver's own mobile number; the PIN is typed twice.
            'pin' => ['sometimes', 'nullable', 'string', 'digits:6'],
            'pin_confirmation' => ['required_with:pin', 'nullable', 'string', 'same:pin'],
        ]);
    }
}
