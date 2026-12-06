<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Fastag\Models\FastagVehicleMapping;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Trips\Models\Trip;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * Vehicle/tag matching — exact normalized registration only (B-10). No GPS in 6.2B.
 */
final class FastagVehicleMatchService
{
    /**
     * @return array{vehicle_id: int|null, status: string, candidates: list<int>}
     */
    public function matchRegistration(int $companyId, ?string $normalizedReg, ?int $fastagAccountId = null): array
    {
        if ($normalizedReg === null || $normalizedReg === '') {
            return ['vehicle_id' => null, 'status' => 'unmatched', 'candidates' => []];
        }

        $normalizedReg = strtoupper(preg_replace('/[\s\-]+/', '', $normalizedReg) ?? '');
        $hits = Vehicle::query()
            ->where('company_id', $companyId)
            ->where('registration_number_normalized', $normalizedReg)
            ->limit(5)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Never match by registration suffix alone (B-10).
        if ($hits === [] && strlen($normalizedReg) >= 4) {
            $suffixHits = Vehicle::query()
                ->where('company_id', $companyId)
                ->where('registration_number_normalized', 'like', '%'.substr($normalizedReg, -4))
                ->where('registration_number_normalized', '!=', $normalizedReg)
                ->count();
            if ($suffixHits > 0) {
                return ['vehicle_id' => null, 'status' => 'unmatched', 'candidates' => []];
            }
        }

        if ($hits === []) {
            return ['vehicle_id' => null, 'status' => 'unmatched', 'candidates' => []];
        }
        if (count($hits) > 1) {
            return ['vehicle_id' => null, 'status' => 'ambiguous', 'candidates' => $hits];
        }

        $vehicleId = $hits[0];
        if ($fastagAccountId !== null) {
            $mapped = FastagVehicleMapping::query()
                ->where('company_id', $companyId)
                ->where('fastag_account_id', $fastagAccountId)
                ->where('vehicle_id', $vehicleId)
                ->where(function ($q) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', BusinessDate::today());
                })
                ->exists();
            // Shared wallet: registration match alone is not enough without mapping evidence.
            $accountMaps = FastagVehicleMapping::query()
                ->where('company_id', $companyId)
                ->where('fastag_account_id', $fastagAccountId)
                ->count();
            if ($accountMaps > 1 && ! $mapped) {
                return ['vehicle_id' => null, 'status' => 'review_required', 'candidates' => $hits];
            }
        }

        return ['vehicle_id' => $vehicleId, 'status' => 'matched', 'candidates' => $hits];
    }

    /**
     * Deterministic trip suggestions — never authorizes posting.
     *
     * @return array{trip_id: int|null, status: string, candidates: list<int>}
     */
    public function suggestTrip(int $companyId, ?int $vehicleId, ?string $transactionAtIso): array
    {
        if ($vehicleId === null || $transactionAtIso === null) {
            return ['trip_id' => null, 'status' => 'unmatched', 'candidates' => []];
        }

        try {
            $at = CarbonImmutable::parse($transactionAtIso);
        } catch (\Throwable) {
            return ['trip_id' => null, 'status' => 'unmatched', 'candidates' => []];
        }

        $day = $at->toDateString();
        $ids = Trip::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->where(function ($q) use ($day, $at) {
                $q->where(function ($q2) use ($day) {
                    $q2->whereDate('planned_start_date', '<=', $day)
                        ->where(function ($q3) use ($day) {
                            $q3->whereNull('planned_end_date')->orWhereDate('planned_end_date', '>=', $day);
                        });
                })->orWhere(function ($q2) use ($at) {
                    $q2->where('started_at', '<=', $at)
                        ->where(function ($q3) use ($at) {
                            $q3->whereNull('completed_at')->orWhere('completed_at', '>=', $at);
                        });
                });
            })
            ->limit(10)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($ids === []) {
            return ['trip_id' => null, 'status' => 'unmatched', 'candidates' => []];
        }
        if (count($ids) > 1) {
            return ['trip_id' => null, 'status' => 'review_required', 'candidates' => $ids];
        }

        return ['trip_id' => $ids[0], 'status' => 'matched', 'candidates' => $ids];
    }
}
