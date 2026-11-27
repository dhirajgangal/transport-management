<?php

namespace App\Domain\Fleet\Enums;

enum DriverCompensationType: string
{
    case SalariedDriver = 'salaried_driver';
    case DailyRateDriver = 'daily_rate_driver';
}
