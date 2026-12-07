<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\ComplimentaryAccessService;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Free access for the company named in the path. The platform route group already limits writes to
 * super admins; support may only read.
 */
class ComplimentaryAccessController extends Controller
{
    public function __construct(
        private readonly ComplimentaryAccessService $complimentary,
        private readonly EntitlementService $entitlements,
        private readonly TenantContext $tenant,
    ) {}

    public function show(int $company): JsonResponse
    {
        $row = Company::query()->whereKey($company)->firstOrFail();
        $current = SaasSubscription::query()->withoutGlobalScope('company')
            ->where('company_id', $row->id)->orderByDesc('id')->first();

        return ApiResponse::success([
            'company' => ['id' => $row->id, 'name' => $row->name, 'status' => $row->status->value],
            'access_type' => $current?->accessType() ?? 'none',
            // True when the newest subscription is free access, so history.0 is the current one.
            'current_is_complimentary' => $current->is_complimentary ?? false,
            'history' => $this->complimentary->history($row->id),
            'approved_features' => $this->complimentary->approvedFeatures(),
            // Left as they are by any free-access action; shown so the admin can decide about them.
            'unpaid_invoices' => SaasInvoice::query()->withoutGlobalScope('company')
                ->where('company_id', $row->id)->where('status', 'issued')->count(),
        ]);
    }

    public function grant(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['nullable', 'integer'],
            ...$this->entitlementRules(),
            ...$this->durationRules(),
            'reason' => $this->reasonRule(),
        ]);

        return $this->run($company, fn () => $this->complimentary->grant($company, $data, $request->user()), 201);
    }

    public function extend(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([...$this->durationRules(), 'reason' => $this->reasonRule()]);

        return $this->run($company, fn () => $this->complimentary->extend($company, $data, $request->user()));
    }

    public function update(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([...$this->entitlementRules(), 'reason' => $this->reasonRule()]);

        return $this->run($company, fn () => $this->complimentary->updateEntitlements($company, $data, $request->user()));
    }

    public function revoke(Request $request, int $company): JsonResponse
    {
        $data = $request->validate(['reason' => $this->reasonRule()]);

        return $this->run($company, fn () => $this->complimentary->revoke($company, $data['reason'], $request->user()));
    }

    public function convertToPaid(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'billing_interval' => ['required', 'in:monthly,yearly'],
            'payment_reference' => ['nullable', 'string', 'max:120', 'unique:saas_payment_attempts,provider_reference'],
            'reason' => $this->reasonRule(),
        ]);

        return $this->run($company, fn () => $this->complimentary->convertToPaid(
            $company,
            (int) $data['plan_id'],
            BillingInterval::from($data['billing_interval']),
            $data['reason'],
            $data['payment_reference'] ?? null,
            $request->user(),
        ));
    }

    /** @return array<string, list<string>> */
    private function entitlementRules(): array
    {
        return [
            'all_features' => ['sometimes', 'boolean'],
            'feature_codes' => ['sometimes', 'array', 'max:100'],
            'feature_codes.*' => ['string', 'max:64'],
            'limits' => ['sometimes', 'array:vehicles,drivers,users,storage_bytes'],
            'limits.vehicles' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'limits.drivers' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'limits.users' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'limits.storage_bytes' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, list<string>> */
    private function durationRules(): array
    {
        return [
            'lifetime' => ['sometimes', 'boolean'],
            // The end date column is a MySQL TIMESTAMP, which stops in 2038.
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:2037-12-31'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ];
    }

    /** @return list<string> */
    private function reasonRule(): array
    {
        return ['required', 'string', 'min:3', 'max:500'];
    }

    /**
     * @param  callable(): (SaasSubscription|array{subscription: SaasSubscription, invoice: SaasInvoice})  $action
     */
    private function run(int $companyId, callable $action, int $status = 200): JsonResponse
    {
        Company::query()->whereKey($companyId)->firstOrFail();
        $this->tenant->set($companyId, null, 'owner');
        try {
            $result = $action();
            $payload = $result instanceof SaasSubscription
                ? ['subscription' => $result]
                : ['subscription' => $result['subscription'], 'invoice' => [
                    'id' => $result['invoice']->id,
                    'invoice_number' => $result['invoice']->invoice_number,
                    'total' => (string) $result['invoice']->total,
                    'status' => $result['invoice']->status,
                ]];
            $payload['access_type'] = $payload['subscription']->accessType();
            $payload['entitlements'] = $this->entitlements->snapshot($companyId)->toArray();

            return ApiResponse::success($payload, status: $status);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        } finally {
            $this->tenant->clear();
        }
    }
}
