<?php

namespace App\Domain\SaaS\Enums;

enum PlanStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
