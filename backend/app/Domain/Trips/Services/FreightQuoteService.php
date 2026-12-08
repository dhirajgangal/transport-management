<?php

namespace App\Domain\Trips\Services;

use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\FreightBasis;
use InvalidArgumentException;

/**
 * Server-authoritative freight calculation (Phase 3.1B). Clients may suggest; server decides.
 */
final class FreightQuoteService
{
    /**
     * @param  array{
     *     freight_basis?: string,
     *     freight_amount?: string|null,
     *     quantity?: string|null,
     *     rate?: string|null,
     *     distance_km?: string|null
     * }  $input
     * @return array{freight_basis: string, freight_amount: string, formula: string}
     */
    public function quote(array $input): array
    {
        $basis = FreightBasis::tryFrom((string) ($input['freight_basis'] ?? FreightBasis::Fixed->value))
            ?? throw new InvalidArgumentException('Invalid freight basis.');

        return match ($basis) {
            FreightBasis::Fixed => $this->fixed($input),
            FreightBasis::QuantityRate => $this->quantityRate($input),
            FreightBasis::DistanceRate => $this->distanceRate($input),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{freight_basis: string, freight_amount: string, formula: string}
     */
    private function fixed(array $input): array
    {
        $freightAmount = $input['freight_amount'] ?? null;
        if ($freightAmount === null || $freightAmount === '') {
            throw new CodedInvalidArgumentException('freight_inputs_missing', 'freight_amount is required for fixed freight basis.', 'freight_amount');
        }

        $amount = Money::normalize((string) $freightAmount);

        return [
            'freight_basis' => FreightBasis::Fixed->value,
            'freight_amount' => $amount,
            'formula' => 'fixed',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{freight_basis: string, freight_amount: string, formula: string}
     */
    private function quantityRate(array $input): array
    {
        if (empty($input['quantity']) || empty($input['rate'])) {
            throw new CodedInvalidArgumentException('freight_inputs_missing', 'quantity and rate are required for quantity_rate freight basis.', empty($input['quantity']) ? 'quantity' : 'rate');
        }

        $quantity = Money::normalizeQuantity((string) $input['quantity'], 3);
        $rate = number_format((float) $input['rate'], 4, '.', '');
        $amount = Money::multiply($quantity, $rate, 2);

        return [
            'freight_basis' => FreightBasis::QuantityRate->value,
            'freight_amount' => $amount,
            'formula' => 'quantity × rate',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{freight_basis: string, freight_amount: string, formula: string}
     */
    private function distanceRate(array $input): array
    {
        if (empty($input['distance_km']) || empty($input['rate'])) {
            throw new CodedInvalidArgumentException('freight_inputs_missing', 'distance_km and rate are required for distance_rate freight basis.', empty($input['distance_km']) ? 'distance_km' : 'rate');
        }

        $distance = number_format((float) $input['distance_km'], 1, '.', '');
        $rate = number_format((float) $input['rate'], 4, '.', '');
        $amount = Money::multiply($distance, $rate, 2);

        return [
            'freight_basis' => FreightBasis::DistanceRate->value,
            'freight_amount' => $amount,
            'formula' => 'distance_km × rate',
        ];
    }
}
