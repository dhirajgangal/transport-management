<?php

namespace App\Domain\Fleet\Enums;

enum PartnershipStatus: string
{
    case Active = 'active';
    case Draft = 'draft';
    case Ended = 'ended';
}
