<?php

namespace Database\Factories;

use App\Domain\Trips\Enums\FreightBasis;
use App\Domain\Trips\Enums\LoadPaymentStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TripLoad>
 */
class TripLoadFactory extends Factory
{
    protected $model = TripLoad::class;

    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'company_id' => fn (array $attrs) => Trip::query()->find($attrs['trip_id'])?->company_id,
            'sequence' => 1,
            'freight_basis' => FreightBasis::Fixed,
            'freight_amount' => '1000.00',
            'payment_status' => LoadPaymentStatus::Pending,
            'is_legacy_single_load' => false,
        ];
    }
}
