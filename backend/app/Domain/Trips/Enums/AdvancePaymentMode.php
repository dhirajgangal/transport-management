<?php

namespace App\Domain\Trips\Enums;

enum AdvancePaymentMode: string
{
    case Cash = 'cash';
    case Online = 'online';
    case Other = 'other';
}
