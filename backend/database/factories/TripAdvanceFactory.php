<?php

namespace Database\Factories;

use App\Domain\Trips\Enums\AdvancePaymentMode;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TripAdvance>
 */
class TripAdvanceFactory extends Factory
{
    protected $model = TripAdvance::class;

    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'company_id' => fn (array $attrs) => Trip::query()->find($attrs['trip_id'])?->company_id,
            'amount' => '1000.00',
            'payment_mode' => AdvancePaymentMode::Cash,
            'advance_date' => now()->toDateString(),
        ];
    }
}
