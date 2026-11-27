<?php

namespace App\Domain\Accounting\Enums;

enum AcquisitionCapitalizationStatus: string
{
    case Uncapitalized = 'uncapitalized';
    case PendingMapping = 'pending_mapping';
    case PartiallyMapped = 'partially_mapped';
    case Capitalized = 'capitalized';
}
