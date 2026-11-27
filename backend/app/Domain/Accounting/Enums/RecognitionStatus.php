<?php

namespace App\Domain\Accounting\Enums;

enum RecognitionStatus: string
{
    case Pending = 'pending';
    case Recognized = 'recognized';
    case Reversed = 'reversed';
}
