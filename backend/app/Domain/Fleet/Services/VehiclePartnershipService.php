<?php

namespace App\Domain\Fleet\Services;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Enums\ShareType;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePartner;
use App\Domain\Shared\Support\Money;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ownership and profit-sharing are independent configurations (ADR-032 / DR-A03).
 */
final class VehiclePartnershipService
{
    /**
     * Atomically configure partnership shares for a vehicle for a single share_type.
     *
     * @param  list<array{partner_id: int, share_percent: string|float|int, share_type?: string}>  $shares
     * @return list<VehiclePartner>
     */
    public function configure(
        Vehicle $vehicle,
        array $shares,
        string $effectiveFrom,
        ?string $effectiveTo,
        PartnershipStatus $status,
        ?User $actor = null,
        ?string $notes = null,
    ): array {
        if ($shares === []) {
            throw new InvalidArgumentException('At least one partner share is required.');
        }

        $normalized = [];
        $shareType = null;
        $total = '0.00';

        foreach ($shares as $row) {
            $percent = Money::normalize((string) $row['share_percent']);
            if ((float) $percent <= 0) {
                throw new InvalidArgumentException('Share percent must be positive.');
            }

            $type = ShareType::tryFrom($row['share_type'] ?? ShareType::Profit->value)
                ?? throw new InvalidArgumentException('Invalid share_type.');

            if ($shareType === null) {
                $shareType = $type;
            } elseif ($shareType !== $type) {
                throw new InvalidArgumentException(
                    'Ownership and profit-sharing must be configured separately (ADR-032).',
                );
            }

            $total = Money::add($total, $percent);
            $normalized[] = [
                'partner_id' => (int) $row['partner_id'],
                'share_percent' => $percent,
                'share_type' => $type,
            ];
        }

        if ($status === PartnershipStatus::Active && $total !== '100.00') {
            $label = $shareType === ShareType::Ownership ? 'ownership' : 'profit-sharing';
            throw new InvalidArgumentException(
                "Active {$label} percentages must total exactly 100%.",
            );
        }

        return DB::transaction(function () use ($vehicle, $normalized, $shareType, $effectiveFrom, $effectiveTo, $status, $actor, $notes) {
            $overlapping = VehiclePartner::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('share_type', $shareType)
                ->where('status', PartnershipStatus::Active)
                ->where(function ($q) use ($effectiveFrom, $effectiveTo): void {
                    $q->where(function ($inner) use ($effectiveFrom): void {
                        $inner->whereNull('effective_to')
                            ->orWhere('effective_to', '>=', $effectiveFrom);
                    });
                    if ($effectiveTo !== null) {
                        $q->where('effective_from', '<=', $effectiveTo);
                    }
                })
                ->lockForUpdate()
                ->get();

            foreach ($overlapping as $row) {
                $end = Carbon::parse($effectiveFrom)->subDay()->toDateString();
                if ($row->effective_from->toDateString() > $end) {
                    $row->forceFill([
                        'status' => PartnershipStatus::Ended,
                        'effective_to' => $row->effective_from->toDateString(),
                    ])->save();
                } else {
                    $row->forceFill([
                        'status' => PartnershipStatus::Ended,
                        'effective_to' => $end,
                    ])->save();
                }
            }

            $created = [];

            foreach ($normalized as $row) {
                $partner = Partner::query()->findOrFail($row['partner_id']);
                if ($partner->company_id !== $vehicle->company_id) {
                    throw new InvalidArgumentException('Partner must belong to the same company.');
                }

                $created[] = VehiclePartner::query()->create([
                    'company_id' => $vehicle->company_id,
                    'vehicle_id' => $vehicle->id,
                    'partner_id' => $partner->id,
                    'share_percent' => $row['share_percent'],
                    'share_type' => $row['share_type'],
                    'effective_from' => $effectiveFrom,
                    'effective_to' => $effectiveTo,
                    'status' => $status,
                    'notes' => $notes,
                    'created_by' => $actor?->id,
                ]);
            }

            return $created;
        });
    }
}
