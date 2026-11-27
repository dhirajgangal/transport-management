<?php

namespace App\Domain\Fuel\Enums;

enum FuelMileageMethod: string
{
    case TankBalance = 'tank_balance';
    case FullTankToFullTank = 'full_tank_to_full_tank';
    case PurchasedFuelEstimate = 'purchased_fuel_estimate';
}
