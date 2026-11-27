<?php

namespace App\Domain\Parties\Enums;

enum OpeningBalanceType: string
{
    case Receivable = 'receivable';
    case Payable = 'payable';
}
