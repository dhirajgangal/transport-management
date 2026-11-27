<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\MembershipSelector;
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

        return $next($request);
    }
}
