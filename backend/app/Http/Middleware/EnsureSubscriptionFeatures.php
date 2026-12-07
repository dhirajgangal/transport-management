<?php

namespace App\Http\Middleware;

use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Support\FeatureAccessRules;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies FeatureAccessRules to company routes. A locked subscription is left to
 * EnsureSubscriptionWrites, so what such a company may still read or export is unchanged.
 */
class EnsureSubscriptionFeatures
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $companyId = $this->tenant->companyId();
        $route = $request->route();
        if ($companyId === null || ! $route instanceof Route) {
            return $next($request);
        }

        $method = $request->isMethod('HEAD') ? 'GET' : $request->getMethod();
        $rule = $method.' '.preg_replace('#^api/v1/#', '', $route->uri());
        $features = FeatureAccessRules::RULES[$rule] ?? null;
        if ($features === null || $this->settlesOutstanding($request, $rule)) {
            return $next($request);
        }

        try {
            $this->entitlements->assertAnyFeature($companyId, $features);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return $next($request);
    }

    /** Both queries are company scoped, so another company's party or pump finds nothing. */
    private function settlesOutstanding(Request $request, string $rule): bool
    {
        $field = FeatureAccessRules::SETTLES_OUTSTANDING[$rule] ?? null;
        if ($field === null || ($id = $request->integer($field)) <= 0) {
            return false;
        }
        $query = $field === 'party_id' ? Receivable::query() : Payable::query();

        return $query->where($field, $id)->where('outstanding_amount', '>', 0)->exists();
    }
}
