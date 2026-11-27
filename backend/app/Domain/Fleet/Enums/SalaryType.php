<?php

namespace App\Domain\Fleet\Enums;

enum SalaryType: string
{
    case Monthly = 'monthly';
    case Trip = 'trip';
    case Fixed = 'fixed';
    case None = 'none';
}
