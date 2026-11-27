<?php

namespace App\Domain\Accounting\Enums;

enum PaymentAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
}
