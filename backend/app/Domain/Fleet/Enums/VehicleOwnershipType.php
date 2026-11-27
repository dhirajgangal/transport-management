<?php

namespace App\Domain\Fleet\Enums;

enum VehicleOwnershipType: string
{
    case Owned = 'owned';
    case Rented = 'rented';
}
