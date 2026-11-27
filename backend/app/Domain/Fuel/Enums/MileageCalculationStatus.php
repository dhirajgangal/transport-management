<?php

namespace App\Domain\Fuel\Enums;

enum MileageCalculationStatus: string
{
    case Complete = 'complete';
    case Incomplete = 'incomplete';
    case Unavailable = 'unavailable';
    case Estimated = 'estimated';
    case Invalid = 'invalid';
}
