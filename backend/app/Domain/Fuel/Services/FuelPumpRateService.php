<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Fuel\Models\FuelPumpRate;
use App\Domain\Shared\Support\Money;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class FuelPumpRateService
{
    public function addRate(
        FuelPump $pump,
        string $ratePerLitre,
        CarbonInterface $effectiveAt,
        ?User $actor = null,
        ?string $notes = null,
    ): FuelPumpRate {
        $normalized = Money::normalize($ratePerLitre);

        if ((float) $normalized <= 0) {
            throw new InvalidArgumentException('Fuel rate must be positive.');
        }

        return DB::transaction(function () use ($pump, $normalized, $effectiveAt, $actor, $notes) {
            $exists = FuelPumpRate::query()
                ->where('fuel_pump_id', $pump->id)
                ->where('effective_at', $effectiveAt->utc())
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw new InvalidArgumentException('A rate already exists for this effective timestamp.');
            }

            $rate = FuelPumpRate::query()->create([
                'company_id' => $pump->company_id,
                'fuel_pump_id' => $pump->id,
                'rate_per_litre' => $normalized,
                'effective_at' => $effectiveAt->utc(),
                'created_by' => $actor?->id,
                'notes' => $notes,
            ]);

            $latest = FuelPumpRate::query()
                ->where('fuel_pump_id', $pump->id)
                ->orderByDesc('effective_at')
                ->first();

            if ($latest && $latest->id === $rate->id) {
                $pump->forceFill(['current_diesel_rate' => $normalized])->save();
            }

            return $rate;
        });
    }

    public function applicableRate(FuelPump $pump, CarbonInterface $at): ?FuelPumpRate
    {
        return FuelPumpRate::query()
            ->where('fuel_pump_id', $pump->id)
            ->where('effective_at', '<=', $at->utc())
            ->orderByDesc('effective_at')
            ->first();
    }
}
