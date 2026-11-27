<?php

namespace App\Domain\Fuel\Enums;

enum DieselPaymentMode: string
{
    case Cash = 'cash';
    case Credit = 'credit';
}
