<?php

namespace App\Domain\Fleet\Enums;

enum ExpenseEntryMode: string
{
    case AmountOnly = 'amount_only';
    case NameAndAmount = 'name_and_amount';
    case DescriptionAndAmount = 'description_and_amount';
}
