<?php

namespace App\Domain\Accounting\Enums;

enum PartnerCurrentTransactionType: string
{
    case Opening = 'opening';
    case Credit = 'credit';
    case Debit = 'debit';
    case Payment = 'payment';
    case Adjustment = 'adjustment';
}
