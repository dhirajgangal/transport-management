<?php

namespace App\Domain\Fastag\Enums;

enum FastagWalletScope: string
{
    case Individual = 'individual';
    case Shared = 'shared';
}
