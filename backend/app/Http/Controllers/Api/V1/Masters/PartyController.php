<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Parties\Enums\OpeningBalanceType;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\GstinValidator;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\ArchivesMasters;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use App\Http\Resources\Masters\PartyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartyController extends Controller
{
    use ArchivesMasters;
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->authorizeMasters($request)) {
            return ApiResponse::error('forbidden', 'Not allowed to list parties.', 403);
        }

        $query = Party::query();

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('mobile', 'like', '%'.$search.'%')
                    ->orWhere('gstin', 'like', '%'.$search.'%')
                    ->orWhere('city', 'like', '%'.$search.'%');
            });
        }

        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }

        $paginator = $query->orderBy('name')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'parties' => PartyResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $this->validateParty($request);
        $party = Party::query()->create([
            ...$data,
            'company_id' => $this->tenantContext->companyId(),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('party.created', $request->user(), $party->company_id, $party);

        return ApiResponse::success([
            'party' => (new PartyResource($party))->resolve(),
        ], status: 201);
    }

    public function show(Request $request, int $party): JsonResponse
    {
        if (! $this->authorizeMasters($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Party::query()->withTrashed($this->masterAccess->canManage($request->user()))->findOrFail($party);

        return ApiResponse::success([
            'party' => (new PartyResource($model))->resolve(),
        ]);
    }

    public function update(Request $request, int $party): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Party::query()->findOrFail($party);
        $data = $this->validateParty($request, partial: true);
        $model->fill([...$data, 'updated_by' => $request->user()->id])->save();

        $this->auditLogger->log('party.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'party' => (new PartyResource($model->fresh()))->resolve(),
        ]);
    }

    public function restore(Request $request, int $party): JsonResponse
    {
        return $this->restoreArchived($request, Party::class, $party, 'name', 'party.restored');
    }

    public function archive(Request $request, int $party): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Party::query()->findOrFail($party);
        $model->forceFill(['status' => MasterStatus::Archived])->save();
        $model->delete();

        $this->auditLogger->log('party.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    private function authorizeMasters(Request $request): bool
    {
        if ($this->masterAccess->isDriver($request->user())) {
            return false;
        }

        return $this->masterAccess->canRead($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    private function validateParty(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:160'],
            'contact_person' => ['nullable', 'string', 'max:160'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'pin_code' => ['nullable', 'string', 'max:12'],
            'gstin' => ['nullable', 'string', 'max:15'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'opening_balance' => ['nullable', 'numeric'],
            'opening_balance_type' => ['nullable', Rule::enum(OpeningBalanceType::class)],
            'opening_balance_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);

        if (array_key_exists('gstin', $data) && ! GstinValidator::isValid($data['gstin'] ?? null)) {
            abort(response()->json([
                'success' => false,
                'error' => [
                    'code' => 'validation_error',
                    'message' => 'Invalid GSTIN format.',
                    'details' => ['gstin' => ['Invalid GSTIN format.']],
                ],
            ], 422));
        }

        return $data;
    }
}
