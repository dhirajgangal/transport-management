<?php

namespace App\Domain\Trips\Enums;

enum FreightBasis: string
{
    case Fixed = 'fixed';
    case QuantityRate = 'quantity_rate';
    case DistanceRate = 'distance_rate';
}
