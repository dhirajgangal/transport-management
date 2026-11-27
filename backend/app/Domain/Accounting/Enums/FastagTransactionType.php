<?php

namespace App\Domain\Accounting\Enums;

enum FastagTransactionType: string
{
    case Recharge = 'recharge';
    case Toll = 'toll';
    case Refund = 'refund';
    case Adjustment = 'adjustment';
    case Opening = 'opening';
}
