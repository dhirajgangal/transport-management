<?php

namespace App\Domain\Accounting\Enums;

enum AccountingPeriodStatus: string
{
    case Open = 'open';
    case SoftClosed = 'soft_closed';
    case Locked = 'locked';
}
