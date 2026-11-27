<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AccessRevoker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks disabled/suspended users and destroys their current session/token.
 */
class EnsureActiveAccount
{
    public function __construct(private readonly AccessRevoker $accessRevoker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->status === 'active') {
            return $next($request);
        }

        $this->accessRevoker->revokeUser($user);

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::error(
            'account_inactive',
            'Account is inactive or suspended.',
            403,
        );
    }
}
