<?php

namespace App\Domain\Accounting\Enums;

enum DistributionPostingStatus: string
{
    case NotPosted = 'not_posted';
    case PostingBlocked = 'posting_blocked';
    case Posted = 'posted';
}
