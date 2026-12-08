<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Enums\PartnerType;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePartner;
use App\Domain\Fleet\Services\VehiclePartnershipService;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\OwnerAccessService;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\ArchivesMasters;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class PartnerController extends Controller
{
    use ArchivesMasters;
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
        private readonly VehiclePartnershipService $partnershipService,
        private readonly OwnerAccessService $ownerAccess,
        private readonly PinAccessService $pins,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to list partners.', 403);
        }

        $query = Partner::query();
        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('mobile', 'like', '%'.$search.'%');
            });
        }
        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }

        $paginator = $query->orderBy('name')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'partners' => $paginator->getCollection()->map(fn (Partner $p) => $this->serializePartner($p, $request->user()))->all(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $this->validatePartner($request);
        if (($deny = $this->denyOwnerAccess($request)) !== null) {
            return $deny;
        }

        return $this->saveWithAccess($request, function () use ($request, $data): Partner {
            $partner = Partner::query()->create([
                ...$data,
                'company_id' => $this->tenantContext->companyId(),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->auditLogger->log('partner.created', $request->user(), $partner->company_id, $partner);

            return $partner;
        }, 201);
    }

    /** Owner access for a partner already on file, from the partner or from Team & access. */
    public function enableOwnerAccess(Request $request, int $partner): JsonResponse
    {
        $request->merge(['enable_owner_login' => true]);
        if (($deny = $this->denyOwnerAccess($request)) !== null) {
            return $deny;
        }
        $model = Partner::query()->findOrFail($partner);

        return $this->saveWithAccess($request, fn (): Partner => $model);
    }

    public function show(Request $request, int $partner): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Partner::query()->withTrashed($this->masterAccess->canManage($request->user()))->findOrFail($partner);

        return ApiResponse::success(['partner' => $this->serializePartner($model, $request->user())]);
    }

    public function update(Request $request, int $partner): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Partner::query()->findOrFail($partner);
        $data = $this->validatePartner($request, partial: true);
        if (($deny = $this->denyOwnerAccess($request)) !== null) {
            return $deny;
        }

        return $this->saveWithAccess($request, function () use ($request, $model, $data): Partner {
            $this->keepLoginIdentity($request->user(), $model, $data);
            $model->fill([...$data, 'updated_by' => $request->user()->id])->save();
            $this->auditLogger->log('partner.updated', $request->user(), $model->company_id, $model);

            return $model;
        });
    }

    public function restore(Request $request, int $partner): JsonResponse
    {
        return $this->restoreArchived($request, Partner::class, $partner, 'name', 'partner.restored');
    }

    public function archive(Request $request, int $partner): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Partner::query()->findOrFail($partner);
        $membership = $this->ownerAccess->membershipOf($model);
        if ($membership !== null && $this->ownerAccess->isLive($membership)) {
            return ApiResponse::error('partner_has_access', 'Remove this partner\'s owner access first.', 422);
        }
        $model->forceFill(['status' => MasterStatus::Archived])->save();
        $model->delete();
        $this->auditLogger->log('partner.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    public function configureVehiclePartnership(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'status' => ['required', Rule::enum(PartnershipStatus::class)],
            'notes' => ['nullable', 'string', 'max:500'],
            'shares' => ['required', 'array', 'min:1'],
            'shares.*.partner_id' => ['required', 'integer'],
            'shares.*.share_percent' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'shares.*.share_type' => ['nullable', 'in:profit,ownership'],
        ]);

        $vehicleModel = Vehicle::query()->findOrFail($vehicle);

        $status = $data['status'] instanceof PartnershipStatus
            ? $data['status']
            : PartnershipStatus::from((string) $data['status']);

        try {
            $rows = $this->partnershipService->configure(
                $vehicleModel,
                $data['shares'],
                $data['effective_from'],
                $data['effective_to'] ?? null,
                $status,
                $request->user(),
                $data['notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('partnership_invalid', $e->getMessage(), 422);
        }

        $this->auditLogger->log('vehicle.partnership_configured', $request->user(), $vehicleModel->company_id, $vehicleModel, [
            'count' => count($rows),
            'status' => $data['status'],
        ]);

        return ApiResponse::success([
            'vehicle_partners' => collect($rows)->map(fn (VehiclePartner $row) => $this->serializeShare($row))->all(),
        ], status: 201);
    }

    public function vehiclePartnershipHistory(Request $request, int $vehicle): JsonResponse
    {
        if ($this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $vehicleModel = Vehicle::query()->findOrFail($vehicle);
        $history = VehiclePartner::query()
            ->with('partner:id,name,mobile')
            ->where('vehicle_id', $vehicleModel->id)
            ->orderByDesc('effective_from')
            ->orderBy('id')
            ->get()
            ->map(fn (VehiclePartner $row) => $this->serializeShare($row));

        return ApiResponse::success(['vehicle_partners' => $history]);
    }

    private function managesTeam(User $user): bool
    {
        return $user->can('invite', CompanyMembership::class);
    }

    private function denyOwnerAccess(Request $request): ?JsonResponse
    {
        return $request->boolean('enable_owner_login') && ! $this->managesTeam($request->user())
            ? ApiResponse::error('forbidden', 'Only an owner may give owner access.', 403)
            : null;
    }

    /**
     * Saves the partner and, when asked, their owner access in one transaction: a refused login
     * leaves nothing half made. The owner's PIN is checked first, outside it, so wrong tries count.
     *
     * @param  callable(): Partner  $save
     */
    private function saveWithAccess(Request $request, callable $save, int $status = 200): JsonResponse
    {
        $wanted = $request->boolean('enable_owner_login');
        $actor = $request->user();
        try {
            if ($wanted && $actor->pin_hash !== null) {
                $this->pins->confirmOwnPin($actor, (string) $request->input('current_pin', ''));
            }
            [$partner, $user, $mail] = DB::transaction(function () use ($save, $wanted, $actor): array {
                $partner = $save();
                [$user, $mail] = $wanted ? $this->ownerAccess->enableForPartner($partner, $actor) : [null, null];

                return [$partner, $user, $mail];
            });
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        }
        $emailed = $this->ownerAccess->announce($user, $mail);

        return ApiResponse::success(array_filter([
            'partner' => $this->serializePartner($partner->fresh() ?? $partner, $actor),
            'setup_email_sent' => $emailed,
        ], fn ($value) => $value !== null), status: $status);
    }

    /**
     * While a partner has owner access their number and email are the owner's own sign-in details,
     * so editing the partner cannot move them: another owner could otherwise take the account.
     *
     * @param  array<string, mixed>  $data
     */
    private function keepLoginIdentity(User $actor, Partner $partner, array $data): void
    {
        $membership = $this->ownerAccess->membershipOf($partner);
        if ($membership === null || ! $this->ownerAccess->isLive($membership) || $membership->user === null) {
            return;
        }
        $user = $membership->user;
        $mobile = fn (?string $value): string => PinAccessService::normalizeMobile((string) $value);
        $email = fn (?string $value): string => mb_strtolower(trim((string) $value));
        if ((array_key_exists('mobile', $data) && $mobile($data['mobile']) !== $mobile($user->mobile ?? $partner->mobile))
            || (array_key_exists('email', $data) && $email($data['email']) !== $email($user->email ?? $partner->getAttribute('email')))) {
            throw new DomainConflictException('partner_identity_is_login', 'These are the owner\'s sign-in details. The owner changes them, or remove the owner access first.', [], 422);
        }
        // One name on both screens. Not for an account another company also uses.
        if (isset($data['name']) && $data['name'] !== $partner->name && $this->managesTeam($actor)
            && ! CompanyMembership::query()->where('user_id', $user->id)->where('company_id', '!=', $partner->company_id)->exists()) {
            $user->forceFill(['name' => $data['name']])->save();
        }
    }

    /**
     * Only someone who manages the team is told about the login.
     *
     * @return array<string, mixed>
     */
    private function serializePartner(Partner $partner, User $viewer): array
    {
        $membership = $this->ownerAccess->membershipOf($partner);
        $login = $membership !== null && $this->ownerAccess->isLive($membership) ? $membership->user : null;

        return [
            'id' => $partner->id,
            'uuid' => $partner->uuid,
            'name' => $partner->name,
            'partner_type' => EnumValue::toString($partner->partner_type ?? PartnerType::Individual),
            'mobile' => $login->mobile ?? $partner->mobile,
            'email' => $login->email ?? $partner->email,
            'address' => $partner->address,
            'joined_on' => DateValue::toDateString($partner->joined_on),
            'notes' => $partner->notes,
            'status' => EnumValue::toString($partner->status),
            'created_at' => DateValue::toIso8601($partner->created_at),
            'updated_at' => DateValue::toIso8601($partner->updated_at),
        ] + ($this->managesTeam($viewer) ? ['owner_access' => [
            'state' => $this->ownerAccess->state($membership),
            'membership_id' => $membership?->id,
            'is_self' => $membership?->user_id === $viewer->id,
        ]] : []);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeShare(VehiclePartner $row): array
    {
        return [
            'id' => $row->id,
            'vehicle_id' => $row->vehicle_id,
            'partner_id' => $row->partner_id,
            'partner' => $row->relationLoaded('partner') && $row->partner ? [
                'id' => $row->partner->id,
                'name' => $row->partner->name,
                'mobile' => $row->partner->mobile,
            ] : null,
            'share_percent' => Money::toApiString($row->share_percent),
            'share_type' => EnumValue::toString($row->share_type),
            'effective_from' => DateValue::toDateString($row->effective_from),
            'effective_to' => DateValue::toDateString($row->effective_to),
            'status' => EnumValue::toString($row->status),
            'notes' => $row->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePartner(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:160'],
            'partner_type' => ['sometimes', Rule::enum(PartnerType::class)],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string', 'max:500'],
            'joined_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);
    }
}
