<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\VehicleAcquisition;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\VehicleAcquisitionService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VehicleAcquisitionController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly VehicleAcquisitionService $acquisitions,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $query = VehicleAcquisition::query()->orderByDesc('id');
        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->integer('vehicle_id'));
        }

        return ApiResponse::success([
            'vehicle_acquisitions' => $query->limit(100)->get()->map(fn (VehicleAcquisition $a) => $this->serialize($a)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital manage required.', 403);
        }

        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'acquisition_date' => ['required', 'date'],
            'investment_basis_amount' => ['required', 'string'],
            'purchase_price_amount' => ['nullable', 'string'],
            'other_costs_amount' => ['nullable', 'string'],
            'source_reference' => ['nullable', 'string', 'max:128'],
            'component_breakdown' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data): JsonResponse {
            try {
                $row = $this->acquisitions->record([
                    ...$data,
                    'company_id' => (int) $this->tenantContext->companyId(),
                ], $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['vehicle_acquisition' => $this->serialize($row)], status: 201);
        }));
    }

    public function show(Request $request, int $vehicleAcquisition): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'vehicle_acquisition' => $this->serialize(
                VehicleAcquisition::query()->findOrFail($vehicleAcquisition),
            ),
        ]);
    }

    public function attemptCapitalize(Request $request, int $vehicleAcquisition): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital manage required.', 403);
        }

        try {
            $this->acquisitions->attemptCapitalize(
                VehicleAcquisition::query()->findOrFail($vehicleAcquisition),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    public function markPendingMapping(Request $request, int $vehicleAcquisition): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital manage required.', 403);
        }

        try {
            $row = $this->acquisitions->markPendingMapping(
                VehicleAcquisition::query()->findOrFail($vehicleAcquisition),
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['vehicle_acquisition' => $this->serialize($row)]);
    }

    private function denyRead(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access vehicle acquisitions.', 403);
        }
        if (! $this->accountingAccess->canReadCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital read required.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(VehicleAcquisition $a): array
    {
        return [
            'id' => $a->id,
            'vehicle_id' => $a->vehicle_id,
            'acquisition_date' => DateValue::toDateString($a->acquisition_date),
            'investment_basis_amount' => Money::toApiString($a->investment_basis_amount),
            'purchase_price_amount' => $a->purchase_price_amount !== null
                ? Money::toApiString($a->purchase_price_amount)
                : null,
            'other_costs_amount' => $a->other_costs_amount !== null
                ? Money::toApiString($a->other_costs_amount)
                : null,
            'capitalization_status' => $a->capitalization_status->value,
            'capitalized_amount' => $a->capitalized_amount !== null
                ? Money::toApiString($a->capitalized_amount)
                : null,
            'capitalization_journal_entry_id' => $a->capitalization_journal_entry_id,
            'source_reference' => $a->source_reference,
            'component_breakdown' => $a->component_breakdown,
            'notes' => $a->notes,
            'is_auto_capitalized' => false,
        ];
    }
}
