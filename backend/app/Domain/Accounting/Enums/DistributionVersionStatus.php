<?php

namespace App\Domain\Accounting\Enums;

enum DistributionVersionStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Superseded = 'superseded';
    case Archived = 'archived';
}
