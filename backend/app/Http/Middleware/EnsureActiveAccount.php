<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AccessRevoker;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks disabled/suspended users and destroys their current session/token.
 */
class EnsureActiveAccount
{
    private const BEFORE_OWN_PIN = [
        'api/v1/me', 'api/v1/me/preferences', 'api/v1/me/pin/migrate',
        'api/v1/memberships', 'api/v1/memberships/select', 'api/v1/auth/mobile/logout',
    ];

    public function __construct(private readonly AccessRevoker $accessRevoker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->status === 'active') {
            $token = $user->currentAccessToken();
            // A session opened with a temporary PIN reaches nothing but setting the person's own PIN.
            if ($token instanceof PersonalAccessToken && $token->pin_change_required && ! $request->is(...self::BEFORE_OWN_PIN)) {
                return ApiResponse::error('pin_change_required', 'Set your own PIN first.', 403);
            }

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
