<?php

namespace App\Domain\Fleet\Enums;

enum ExpenseClassification: string
{
    case Trip = 'trip';
    case VehicleFixed = 'vehicle_fixed';
    case Office = 'office';
    case Other = 'other';
}
