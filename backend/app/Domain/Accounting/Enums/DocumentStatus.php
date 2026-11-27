<?php

namespace App\Domain\Accounting\Enums;

enum DocumentStatus: string
{
    case Posted = 'posted';
    case Reversed = 'reversed';
    case Open = 'open';
    case Partial = 'partial';
    case Settled = 'settled';
    case Active = 'active';
}
