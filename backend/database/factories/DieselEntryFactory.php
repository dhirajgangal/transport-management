<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DieselEntry>
 */
class DieselEntryFactory extends Factory
{
    protected $model = DieselEntry::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'company_id' => fn (array $attrs) => Vehicle::query()->find($attrs['vehicle_id'])?->company_id,
            'fuel_pump_id' => FuelPump::factory(),
            'filled_on' => now()->toDateString(),
            'filled_at' => now(),
            'litres' => '50.000',
            'rate_per_litre' => '90.00',
            'amount' => '4500.00',
            'rate_overridden' => false,
            'odometer_reading' => '1000.0',
            'is_full_tank' => false,
            'payment_mode' => DieselPaymentMode::Credit,
        ];
    }
}
