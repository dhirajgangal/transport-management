<?php

namespace App\Domain\Trips\Enums;

enum DriverAdvanceSettlementStatus: string
{
    case Open = 'open';
    case Partial = 'partial';
    case Settled = 'settled';
}
