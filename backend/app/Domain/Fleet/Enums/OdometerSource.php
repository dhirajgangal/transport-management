<?php

namespace App\Domain\Fleet\Enums;

enum OdometerSource: string
{
    case TripStart = 'trip_start';
    case TripEnd = 'trip_end';
    case Diesel = 'diesel';
    case Manual = 'manual';
    case Correction = 'correction';
}
