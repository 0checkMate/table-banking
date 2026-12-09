<?php

declare(strict_types=1);

namespace App\Enums;

enum GroupPermission: string
{
    case RecordContribution = 'contributions.record';
    case RequestLoan = 'loans.request';
    case ApproveLoan = 'loans.approve';
    case DisburseLoan = 'loans.disburse';
    case RecordRepayment = 'loans.record_repayment';
    case ViewRepayments = 'loans.view_repayments';
    case ManageMembers = 'members.manage';
    case AssignRoles = 'roles.assign';
    case ViewCashPosition = 'ledger.view_cash_position';
    case ViewStatements = 'members.view_statements';
}
