<?php

namespace App\Domain\Trips\Enums;

enum AdvanceKind: string
{
    case Initial = 'initial';
    case Additional = 'additional';
}
