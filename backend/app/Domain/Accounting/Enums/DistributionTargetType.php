<?php

namespace App\Domain\Accounting\Enums;

enum DistributionTargetType: string
{
    case Vehicle = 'vehicle';
    case VehicleGroup = 'vehicle_group';
}
