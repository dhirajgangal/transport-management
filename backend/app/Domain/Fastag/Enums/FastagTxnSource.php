<?php

namespace App\Domain\Fastag\Enums;

enum FastagTxnSource: string
{
    case Manual = 'manual';
    case StatementImport = 'statement_import';
    case BankApi = 'bank_api';
}
