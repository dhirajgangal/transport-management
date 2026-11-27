<?php

namespace App\Domain\Accounting\Enums;

enum ReportSnapshotStatus: string
{
    case Draft = 'draft';
    case Preview = 'preview';
    case Final = 'final';
    case Superseded = 'superseded';
}
