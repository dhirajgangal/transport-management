<?php

namespace App\Domain\Fastag\Enums;

enum FastagReconciliationStatus: string
{
    case Unmatched = 'unmatched';
    case MatchSuggested = 'match_suggested';
    case Matched = 'matched';
    case PartiallyMatched = 'partially_matched';
    case Duplicate = 'duplicate';
    case Conflict = 'conflict';
    case ReviewRequired = 'review_required';
    case PendingReview = 'pending_review';
}
