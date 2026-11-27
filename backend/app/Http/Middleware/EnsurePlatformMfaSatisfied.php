<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformMfaSatisfied
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error('unauthenticated', 'Authentication required.', 401);
        }

        if ($user->isPlatformAdmin() && $user->hasMfaEnabled() && ! $user->mfaIsSatisfied()) {
            return ApiResponse::error(
                'mfa_required',
                'Multi-factor authentication verification is required.',
                403,
            );
        }

        return $next($request);
    }
}
