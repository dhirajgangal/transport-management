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
 * A company under subscription enforcement without a running trial or paid plan may read,
 * but creates and changes no business records. Compatibility-open companies pass through.
 */
class EnsureSubscriptionWrites
{
    /** What a locked company must still be able to do to get unlocked, stay secure and take its data. */
    private const ALLOWED = [
        'api/v1/subscription/*', 'api/v1/support/*', 'api/v1/notifications/*',
        'api/v1/company', 'api/v1/company/logo', 'api/v1/company/settings',
        'api/v1/memberships/*', 'api/v1/report-exports',
        // A push checks entitlement itself, and says that waiting entries are to be kept.
        'api/v1/sync/push', 'api/v1/sync/devices', 'api/v1/sync/devices/*',
    ];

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
        // Inviting a member keeps its own subscription and quota gate.
        if ($companyId === null || $request->isMethodSafe() || $request->is(...self::ALLOWED)) {
            return $next($request);
        }

        try {
            $this->entitlements->assertOperationalAccess($companyId);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return $next($request);
    }
}
