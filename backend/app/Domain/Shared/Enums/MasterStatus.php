<?php

namespace App\Domain\Shared\Enums;

enum MasterStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';
}
