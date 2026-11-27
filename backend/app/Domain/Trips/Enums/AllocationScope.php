<?php

namespace App\Domain\Trips\Enums;

enum AllocationScope: string
{
    case Trip = 'trip';
    case Load = 'load';
}
