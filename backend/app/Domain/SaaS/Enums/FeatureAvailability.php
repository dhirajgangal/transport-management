<?php

namespace App\Domain\SaaS\Enums;

enum FeatureAvailability: string
{
    case Planned = 'planned';
    case Implemented = 'implemented';
    case Available = 'available';
}
