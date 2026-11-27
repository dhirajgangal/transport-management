<?php

namespace App\Domain\Accounting\Enums;

enum ReceiptKind: string
{
    case Settlement = 'settlement';
    case Advance = 'advance';
}
