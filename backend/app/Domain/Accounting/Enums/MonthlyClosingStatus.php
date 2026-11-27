<?php

namespace App\Domain\Accounting\Enums;

enum MonthlyClosingStatus: string
{
    case Draft = 'draft';
    case Validating = 'validating';
    case Calculated = 'calculated';
    case UnderReview = 'under_review';
    case AwaitingApproval = 'awaiting_approval';
    case EligibleForClosing = 'eligible_for_closing';
    case Closed = 'closed';
    case ReopenBlocked = 'reopen_blocked';
}
