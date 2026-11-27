<?php

namespace App\Domain\Accounting\Enums;

enum CashCreditTransactionType: string
{
    case Drawdown = 'drawdown';
    case PrincipalRepayment = 'principal_repayment';
    case InterestCharge = 'interest_charge';
    case InterestPayment = 'interest_payment';
}
