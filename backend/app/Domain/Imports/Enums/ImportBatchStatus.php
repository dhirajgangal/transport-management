<?php

namespace App\Domain\Imports\Enums;

enum ImportBatchStatus: string
{
    case Uploaded = 'uploaded';
    case Parsing = 'parsing';
    case Parsed = 'parsed';
    case Validating = 'validating';
    case Validated = 'validated';
    case Previewed = 'previewed';
    case Approved = 'approved';
    case OperationalCommitted = 'operational_committed';
    case ApplyBlocked = 'apply_blocked';
    case Failed = 'failed';
}
