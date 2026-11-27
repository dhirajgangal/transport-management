<?php

namespace App\Domain\Gps\Enums;

enum GpsConsentStatus: string
{
    case Granted = 'granted';
    case Withdrawn = 'withdrawn';
}
