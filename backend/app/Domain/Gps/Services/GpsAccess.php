<?php

namespace App\Domain\Gps\Services;

use App\Domain\Tenancy\Services\OperationalAccess;
use App\Models\User;

/**
 * GPS permission helpers. Office staff / data operators do not auto-receive GPS access.
 */
final class GpsAccess
{
    public function __construct(private readonly OperationalAccess $ops) {}

    public function canTrack(User $user): bool
    {
        return $this->ops->can($user, 'gps.track') || $this->ops->can($user, 'gps.manage');
    }

    public function canRead(User $user): bool
    {
        return $this->ops->can($user, 'gps.read')
            || $this->ops->can($user, 'gps.history')
            || $this->ops->can($user, 'gps.manage');
    }

    public function canHistory(User $user): bool
    {
        return $this->ops->can($user, 'gps.history') || $this->ops->can($user, 'gps.manage');
    }

    public function canManage(User $user): bool
    {
        return $this->ops->can($user, 'gps.manage');
    }

    public function isDriver(User $user): bool
    {
        return $this->ops->isDriver($user);
    }

    public function driverId(User $user): ?int
    {
        return $this->ops->driverProfileId($user);
    }
}
