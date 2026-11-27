<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\MembershipSelector;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    public function __construct(
        private readonly MembershipSelector $membershipSelector,
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error('unauthenticated', 'Authentication required.', 401);
        }

        $requestedCompanyId = $request->header('X-Company-Id');
        $requestedCompanyId = $requestedCompanyId !== null && $requestedCompanyId !== ''
            ? (int) $requestedCompanyId
            : null;

        $membership = $this->membershipSelector->resolveFromRequest($user, $requestedCompanyId);

        if ($membership === null) {
            $this->tenantContext->clear();

            return ApiResponse::error(
                'tenant_context_required',
                'Select an active company membership before accessing tenant resources.',
                403,
            );
        }

        if ($membership->role === TenantRole::Driver
            && app(OperationalAccess::class)->driverProfileId($user) === null) {
            // These reads explicitly return empty collections/counts for a missing profile.
            $emptyRead = $request->isMethod('GET') && $request->is(
                'api/v1/trips', 'api/v1/driver/trips', 'api/v1/dashboard/operations',
                'api/v1/diesel-entries', 'api/v1/driver/diesel-entries',
                'api/v1/trip-expenses', 'api/v1/driver/trip-expenses',
            );
            if (! $emptyRead && ! $request->is('api/v1/company', 'api/v1/subscription/*')) {
                return ApiResponse::error('forbidden', 'An active linked driver profile is required.', 403);
            }
        }

        return $next($request);
    }
}
