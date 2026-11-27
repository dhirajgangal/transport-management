<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Support\Money;
use InvalidArgumentException;

/**
 * Full-tank mileage: distance between consecutive full-tank fills /
 * litres filled after the first full tank through the second (incl. partials).
 */
final class FuelMileageService
{
    /**
     * @return array{
     *     vehicle_id: int,
     *     from_entry_id: int,
     *     to_entry_id: int,
     *     from_odometer: string,
     *     to_odometer: string,
     *     distance_km: string,
     *     litres_consumed: string,
     *     km_per_litre: string|null,
     *     entries_included: list<int>,
     *     amount_consumed: string
     * }
     */
    public function betweenFullTanks(Vehicle $vehicle, ?int $toEntryId = null): array
    {
        $fullTanks = DieselEntry::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('is_full_tank', true)
            ->orderBy('filled_at')
            ->orderBy('id')
            ->get();

        if ($fullTanks->count() < 2) {
            throw new InvalidArgumentException('At least two full-tank diesel entries are required.');
        }

        if ($toEntryId !== null) {
            $toIndex = $fullTanks->search(fn (DieselEntry $e) => $e->id === $toEntryId);
            if ($toIndex === false || $toIndex < 1) {
                throw new InvalidArgumentException('Invalid full-tank end entry for mileage calculation.');
            }
            $from = $fullTanks[$toIndex - 1];
            $to = $fullTanks[$toIndex];
        } else {
            $from = $fullTanks[$fullTanks->count() - 2];
            $to = $fullTanks[$fullTanks->count() - 1];
        }

        // Litres after first full tank through and including second full tank.
        $included = DieselEntry::query()
            ->where('vehicle_id', $vehicle->id)
            ->where(function ($q) use ($from): void {
                $q->where('filled_at', '>', $from->filled_at)
                    ->orWhere(function ($same) use ($from): void {
                        $same->where('filled_at', $from->filled_at)
                            ->where('id', '>', $from->id);
                    });
            })
            ->where(function ($q) use ($to): void {
                $q->where('filled_at', '<', $to->filled_at)
                    ->orWhere(function ($same) use ($to): void {
                        $same->where('filled_at', $to->filled_at)
                            ->where('id', '<=', $to->id);
                    });
            })
            ->orderBy('filled_at')
            ->orderBy('id')
            ->get();

        $litres = '0.000';
        $amountSum = 0.0;
        foreach ($included as $entry) {
            $litres = number_format((float) $litres + (float) $entry->litres, 3, '.', '');
            $amountSum += (float) $entry->amount;
        }

        $distance = number_format(
            (float) $to->odometer_reading - (float) $from->odometer_reading,
            1,
            '.',
            '',
        );

        if ((float) $distance < 0) {
            throw new InvalidArgumentException('Invalid odometer span between full-tank readings.');
        }

        $kmPerLitre = null;
        if ((float) $litres > 0) {
            $kmPerLitre = number_format((float) $distance / (float) $litres, 3, '.', '');
        }

        return [
            'vehicle_id' => $vehicle->id,
            'from_entry_id' => $from->id,
            'to_entry_id' => $to->id,
            'from_odometer' => (string) $from->odometer_reading,
            'to_odometer' => (string) $to->odometer_reading,
            'distance_km' => $distance,
            'litres_consumed' => $litres,
            'km_per_litre' => $kmPerLitre,
            'entries_included' => $included->pluck('id')->all(),
            'amount_consumed' => Money::toApiString($amountSum),
        ];
    }
}
