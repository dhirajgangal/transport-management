<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Models\User;

final class AccountingAccess
{
    public function __construct(private readonly OperationalAccess $access) {}

    public function canRead(User $user): bool
    {
        return $this->access->can($user, 'accounting.read')
            || $this->access->can($user, 'accounting.manage');
    }

    public function canManage(User $user): bool
    {
        return $this->access->can($user, 'accounting.manage');
    }

    public function canReverse(User $user): bool
    {
        return $this->access->can($user, 'accounting.reverse')
            || $this->access->can($user, 'accounting.manage');
    }

    public function canReconcile(User $user): bool
    {
        return $this->access->can($user, 'accounting.reconcile')
            || $this->access->can($user, 'accounting.manage');
    }

    public function canManageCapital(User $user): bool
    {
        return $this->access->can($user, 'capital.manage')
            || $this->access->can($user, 'accounting.manage');
    }

    public function canReadCapital(User $user): bool
    {
        return $this->access->can($user, 'capital.read')
            || $this->canManageCapital($user)
            || $this->canRead($user);
    }

    public function canManageDistribution(User $user): bool
    {
        return $this->access->can($user, 'distribution.schemes.manage')
            || $this->access->can($user, 'partners.distribute')
            || $this->canManage($user);
    }

    public function canReadDistribution(User $user): bool
    {
        return $this->access->can($user, 'distribution.schemes.read')
            || $this->canManageDistribution($user)
            || $this->access->can($user, 'reports.profit.read')
            || $this->canRead($user);
    }

    public function canFinalizeDistribution(User $user): bool
    {
        return $this->access->can($user, 'distribution.runs.finalize')
            || $this->canManageDistribution($user);
    }

    public function canReadPhase4E(User $user, string $area): bool
    {
        $map = [
            'loans' => 'loans.read',
            'fastag' => 'fastag.read',
            'driver_salary' => 'driver_salary.read',
            'driver_compensation' => 'driver_compensation.manage',
            'driver_advances' => 'driver_advances.read',
            'driver_settlements' => 'driver_advances.read',
            'reports' => 'accounting.read',
        ];
        $perm = $map[$area] ?? 'accounting.read';

        return $this->access->can($user, $perm)
            || $this->canManagePhase4E($user, $area)
            || $this->canRead($user);
    }

    public function canManagePhase4E(User $user, string $area): bool
    {
        $map = [
            'loans' => 'loans.manage',
            'fastag' => 'fastag.manage',
            'driver_salary' => 'driver_salary.manage',
            'driver_compensation' => 'driver_compensation.manage',
            'driver_advances' => 'driver_advances.manage',
            'driver_settlements' => 'driver_settlements.manage',
        ];
        $perm = $map[$area] ?? 'accounting.manage';

        return $this->access->can($user, $perm) || $this->canManage($user);
    }

    public function canImportFastag(User $user): bool
    {
        return $this->access->can($user, 'fastag.import')
            || $this->canManagePhase4E($user, 'fastag');
    }

    public function canReconcileFastag(User $user): bool
    {
        return $this->access->can($user, 'fastag.reconcile')
            || $this->canManagePhase4E($user, 'fastag')
            || $this->canReconcile($user);
    }

    public function canReadDriverFinancials(User $user, int $driverId): bool
    {
        if ($this->access->can($user, 'driver_salary.read') || $this->canManage($user)) {
            return true;
        }

        // Own-driver restricted view if membership is driver and linked profile matches.
        if ($this->access->can($user, 'trips.read.own')) {
            $profile = Driver::query()
                ->where('user_id', $user->id)
                ->whereKey($driverId)
                ->first();

            return $profile !== null;
        }

        return false;
    }

    public function canReadReports(User $user): bool
    {
        return $this->access->can($user, 'reports.read')
            || $this->access->can($user, 'reports.profit.read')
            || $this->canRead($user);
    }

    public function canExportReports(User $user): bool
    {
        return $this->access->can($user, 'reports.export')
            || $this->canManage($user);
    }

    public function canClosePeriod(User $user): bool
    {
        return $this->access->can($user, 'accounting.close')
            || $this->access->can($user, 'period.lock')
            || $this->canManage($user);
    }

    public function canReviewClosing(User $user): bool
    {
        return $this->access->can($user, 'accounting.review')
            || $this->canClosePeriod($user);
    }
}
