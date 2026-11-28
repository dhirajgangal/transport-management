<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform user, invitation and session management: super admins only, reads included
 * (docs/ROLE_MATRIX.md gives support no access).
 */
class EnsurePlatformSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->user()?->platform_role === PlatformRole::SuperAdmin
            ? $next($request)
            : ApiResponse::error('platform_role_forbidden', 'Only a super admin can manage platform users.', 403);
    }
}
