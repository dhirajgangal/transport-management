<?php

namespace App\Http\Middleware;

use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional feature/quota gate. Compatibility-open companies pass through.
 */
class EnsureSubscriptionAccess
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $feature = null, ?string $quota = null): Response
    {
        $companyId = $this->tenant->companyId();
        if ($companyId === null) {
            return ApiResponse::error('tenant_required', 'Company context required.', 403);
        }

        try {
            if ($feature !== null && $feature !== '') {
                $this->entitlements->assertFeature($companyId, $feature);
            } else {
                $this->entitlements->assertOperationalAccess($companyId);
            }
            if ($quota !== null && $quota !== '') {
                $this->entitlements->assertQuota($companyId, $quota);
            }
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return $next($request);
    }
}
