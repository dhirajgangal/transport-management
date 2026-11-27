<?php

namespace App\Domain\Accounting\Enums;

enum CapitalTransactionType: string
{
    case Opening = 'opening';
    case Contribution = 'contribution';
    case Withdrawal = 'withdrawal';
    case Adjustment = 'adjustment';
}
