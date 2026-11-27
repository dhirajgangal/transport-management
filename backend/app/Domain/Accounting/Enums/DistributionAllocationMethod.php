<?php

namespace App\Domain\Accounting\Enums;

enum DistributionAllocationMethod: string
{
    case Percentage = 'percentage';
    case EqualSplit = 'equal_split';
}
