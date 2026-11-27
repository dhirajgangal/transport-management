<?php

namespace App\Domain\Trips\Enums;

enum DriverAdvanceEventType: string
{
    case AdvanceIssued = 'advance_issued';
    case AdvanceAdditional = 'advance_additional';
    case ExpenseUtilized = 'expense_utilized';
    case AdvanceReturned = 'advance_returned';
    case ReimbursementPayable = 'reimbursement_payable';
    case ReimbursementPaid = 'reimbursement_paid';
}
