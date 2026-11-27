<?php

namespace App\Domain\Accounting\Enums;

enum DistributionCalculationBasis: string
{
    case OriginalResult = 'original_result';
    case RemainingResult = 'remaining_result';
}
