<?php

namespace App\Domain\Trips\Enums;

enum LoadPaymentStatus: string
{
    case Pending = 'pending';
    case Partial = 'partial';
    case Collected = 'collected';
}
