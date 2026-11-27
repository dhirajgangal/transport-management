<?php

namespace App\Domain\Fastag\Enums;

enum FastagFundingSource: string
{
    case Wallet = 'wallet';
    case PaymentAccount = 'payment_account';
    case Liability = 'liability';
}
