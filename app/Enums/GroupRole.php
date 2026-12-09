<?php

declare(strict_types=1);

namespace App\Enums;

enum GroupRole: string
{
    case Admin = 'admin';
    case Treasurer = 'treasurer';
    case Secretary = 'secretary';
    case Member = 'member';

    /**
     * @return list<GroupPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => [
                GroupPermission::ManageMembers,
                GroupPermission::AssignRoles,
                GroupPermission::ViewCashPosition,
                GroupPermission::ViewStatements,
                GroupPermission::RecordContribution,
                GroupPermission::RecordRepayment,
                GroupPermission::ViewRepayments,
                GroupPermission::ApproveLoan,
                GroupPermission::RequestLoan,
            ],
            self::Treasurer => [
                GroupPermission::ViewCashPosition,
                GroupPermission::ViewStatements,
                GroupPermission::RecordContribution,
                GroupPermission::RecordRepayment,
                GroupPermission::ViewRepayments,
                GroupPermission::ApproveLoan,
                GroupPermission::DisburseLoan,
                GroupPermission::RequestLoan,
            ],
            self::Secretary => [
                GroupPermission::ManageMembers,
                GroupPermission::ApproveLoan,
                GroupPermission::RequestLoan,
            ],
            self::Member => [
                GroupPermission::RequestLoan,
            ],
        };
    }
}
