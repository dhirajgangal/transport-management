<?php

namespace App\Domain\Fleet\Enums;

enum DriverDocumentType: string
{
    case Photo = 'photo';
    case Licence = 'licence';
    case Aadhaar = 'aadhaar';
    case Other = 'other';
}
