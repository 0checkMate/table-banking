<?php

declare(strict_types=1);

namespace App\Enums;

enum GroupPermission: string
{
    case RecordContribution = 'contributions.record';
    case RequestLoan = 'loans.request';
    case ApproveLoan = 'loans.approve';
    case DisburseLoan = 'loans.disburse';
}
