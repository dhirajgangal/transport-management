<?php

namespace App\Domain\Fleet\Enums;

enum VehicleDocumentType: string
{
    case Photo = 'photo';
    case Insurance = 'insurance';
    case Fitness = 'fitness';
    case Permit = 'permit';
    case Puc = 'puc';
    case Rc = 'rc';
    case Other = 'other';
}
