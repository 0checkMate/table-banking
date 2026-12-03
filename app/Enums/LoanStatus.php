<?php

declare(strict_types=1);

namespace App\Enums;

enum LoanStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Disbursed = 'disbursed';
    case Closed = 'closed';
}
