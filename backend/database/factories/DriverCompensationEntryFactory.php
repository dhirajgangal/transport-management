<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Trips\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DriverCompensationEntry>
 */
class DriverCompensationEntryFactory extends Factory
{
    protected $model = DriverCompensationEntry::class;

    public function definition(): array
    {
        return [
            'trip_id' => Trip::factory(),
            'driver_id' => Driver::factory(),
            'company_id' => fn (array $attrs) => Trip::query()->find($attrs['trip_id'])?->company_id,
            'compensation_type_snapshot' => DriverCompensationType::SalariedDriver,
            'days' => 1,
            'rate_snapshot' => '900.00',
            'amount' => '900.00',
            'configured_max_days_snapshot' => null,
            'entry_date' => now()->toDateString(),
        ];
    }
}
