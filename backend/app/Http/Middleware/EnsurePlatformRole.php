<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform role authorization (owner decision D1, 28 November 2026).
 *
 * Applied to the whole /platform route group, after `platform` and `platform.mfa`, so every current
 * and future platform route is covered by default. Super admins may read and write. Support may
 * only read: any method other than GET, HEAD or OPTIONS is refused. A platform account without a
 * recognised role is refused everything (fail closed).
 */
class EnsurePlatformRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->user()?->platform_role;

        if (! $role instanceof PlatformRole) {
            return ApiResponse::error('platform_role_missing', 'A platform role is required.', 403);
        }

        // Exhaustive: adding a role to PlatformRole fails static analysis until its access is decided here.
        $allowed = match ($role) {
            PlatformRole::SuperAdmin => true,
            PlatformRole::Support => $request->isMethodSafe() || $request->is(
                'api/v1/platform/support/tickets',
                'api/v1/platform/support/tickets/*',
                'api/v1/platform/notifications/read-all',
                'api/v1/platform/notifications/*/read',
            ),
        };

        return $allowed
            ? $next($request)
            : ApiResponse::error('platform_role_forbidden', 'This platform role is read-only.', 403);
    }
}
