<?php

namespace App\Domain\Fleet\Enums;

enum PartnerType: string
{
    case Individual = 'individual';
    case Organization = 'organization';
    case Joint = 'joint';
}
