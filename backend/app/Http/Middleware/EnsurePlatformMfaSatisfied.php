<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Services\PlatformMfaRequirement;
use App\Domain\Platform\Services\PlatformMfaSession;
use App\Domain\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MFA is mandatory for every platform account (owner decision, 28 November 2026) and must have
 * been passed in this browser session.
 */
class EnsurePlatformMfaSatisfied
{
    public function __construct(
        private readonly PlatformMfaSession $mfa,
        private readonly PlatformMfaRequirement $requirement,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->requirement->enforced()) {
            return $next($request);
        }

        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error('unauthenticated', 'Authentication required.', 401);
        }

        if ($user->isPlatformAdmin() && ! $user->hasMfaEnabled()) {
            return ApiResponse::error('mfa_setup_required', 'Set up multi-factor authentication to continue.', 403);
        }

        if ($user->isPlatformAdmin() && ! $this->mfa->satisfied($request, $user)) {
            return ApiResponse::error('mfa_required', 'Multi-factor authentication verification is required.', 403);
        }

        return $next($request);
    }
}
