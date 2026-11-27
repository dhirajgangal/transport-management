<?php

namespace App\Domain\Fleet\Enums;

enum DriverEmploymentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case OnLeave = 'on_leave';
    case Terminated = 'terminated';
    case Archived = 'archived';
}
