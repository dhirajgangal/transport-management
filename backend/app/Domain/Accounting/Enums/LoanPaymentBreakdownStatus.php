<?php

namespace App\Domain\Accounting\Enums;

enum LoanPaymentBreakdownStatus: string
{
    case Complete = 'complete';
    case Pending = 'pending';
}
