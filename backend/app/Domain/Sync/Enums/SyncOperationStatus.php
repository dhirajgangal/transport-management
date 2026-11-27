<?php

namespace App\Domain\Sync\Enums;

enum SyncOperationStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Conflict = 'conflict';
    case Rejected = 'rejected';
    case BlockedDependency = 'blocked_dependency';
    case Failed = 'failed';
}
