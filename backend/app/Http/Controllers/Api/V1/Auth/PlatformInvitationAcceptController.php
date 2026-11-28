<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Platform\Services\PlatformInvitationService;
use App\Domain\Platform\Support\PlatformPasswordPolicy;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public endpoints. The token travels in the body so it stays out of URLs and access logs. */
class PlatformInvitationAcceptController extends Controller
{
    public function __construct(private readonly PlatformInvitationService $invitations) {}

    public function inspect(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);
        $invitation = $this->invitations->inspect($data['token']);

        return ApiResponse::success(['invitation' => [
            'name' => $invitation->name,
            'email' => $invitation->email,
            'platform_role' => $invitation->platform_role->value,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]]);
    }

    /** Creates the account without signing in. The first sign-in requires MFA setup. */
    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'confirmed', PlatformPasswordPolicy::rule()],
        ]);
        $user = $this->invitations->accept($data['token'], $data['password']);

        return ApiResponse::success(['email' => $user->email, 'mfa_setup_required' => true], status: 201);
    }
}
