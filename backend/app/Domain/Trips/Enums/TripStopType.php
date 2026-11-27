<?php

namespace App\Domain\Trips\Enums;

enum TripStopType: string
{
    case Load = 'load';
    case Unload = 'unload';
    case Other = 'other';
}
