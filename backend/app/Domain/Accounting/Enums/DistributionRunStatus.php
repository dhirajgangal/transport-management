<?php

namespace App\Domain\Accounting\Enums;

enum DistributionRunStatus: string
{
    case Preview = 'preview';
    case Calculated = 'calculated';
    case SnapshotLocked = 'snapshot_locked';
    case Reversed = 'reversed';
}
