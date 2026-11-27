<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Fleet\Models\VehicleGroupMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleGroupMember>
 */
class VehicleGroupMemberFactory extends Factory
{
    protected $model = VehicleGroupMember::class;

    public function definition(): array
    {
        return [
            'vehicle_group_id' => VehicleGroup::factory(),
            'vehicle_id' => Vehicle::factory(),
            'company_id' => fn (array $attrs) => VehicleGroup::query()->find($attrs['vehicle_group_id'])?->company_id,
            'effective_from' => now()->toDateString(),
            'status' => PartnershipStatus::Active,
        ];
    }
}
