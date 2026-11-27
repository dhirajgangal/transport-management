<?php

namespace App\Domain\Accounting\Enums;

enum DistributionSchemeStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';
}
