<?php

namespace App\Domain\Accounting\Enums;

enum OnlineTollPaymentMode: string
{
    /** Direct bank/UPI/online payment — not via FASTag wallet. */
    case DirectOnline = 'direct_online';

    /** Settle a previously recognized trip toll liability / expense. */
    case LiabilitySettlement = 'liability_settlement';
}
