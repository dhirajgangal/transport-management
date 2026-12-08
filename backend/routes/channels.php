<?php

use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Services\GpsAccess;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private GPS channels — tenant isolation + feature + permission checks.
| Live WebSocket delivery requires a configured BROADCAST_CONNECTION (not claimed deployed here).
*/

Broadcast::channel('gps.company.{companyId}.vehicle.{vehicleId}', function (User $user, int $companyId, int $vehicleId) {
    // A PIN session is limited to its own company here too.
    if (($bound = PersonalAccessToken::boundCompanyId($user)) !== null && $bound !== $companyId) {
        return false;
    }

    $membership = CompanyMembership::query()
        ->where('user_id', $user->id)
        ->where('company_id', $companyId)
        ->where('status', MembershipStatus::Active->value)
        ->openToSignIn(PersonalAccessToken::isPasswordSession($user))
        ->first();

    if ($membership === null) {
        return false;
    }

    app(TenantContext::class)->set($companyId, $membership->id, $membership->role?->value);

    try {
        app(EntitlementService::class)->assertFeature($companyId, 'gps.tracking');
    } catch (SaaSException) {
        return false;
    }

    $access = app(GpsAccess::class);
    if ($access->canRead($user)) {
        return ['id' => $user->id, 'company_id' => $companyId, 'vehicle_id' => $vehicleId];
    }

    if ($access->isDriver($user) && $access->canTrack($user)) {
        $owns = GpsTrackingSession::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->where('user_id', $user->id)
            ->exists();

        return $owns
            ? ['id' => $user->id, 'company_id' => $companyId, 'vehicle_id' => $vehicleId]
            : false;
    }

    return false;
});
