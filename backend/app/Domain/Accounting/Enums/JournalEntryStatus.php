<?php

namespace App\Domain\Accounting\Enums;

enum JournalEntryStatus: string
{
    case Posted = 'posted';
    case Reversed = 'reversed';
}
