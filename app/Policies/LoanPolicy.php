<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupPermission;
use App\Models\Loan;
use App\Models\User;
use App\Support\CurrentGroup;

final class LoanPolicy
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    public function viewAny(User $user): bool
    {
        // SetCurrentGroup resolves a group only from ACTIVE memberships (decision 13),
        // so a non-null current group is the proof of active membership.
        return $this->currentGroup->id() !== null;
    }

    public function requestLoan(User $user): bool
    {
        return $this->holds($user, GroupPermission::RequestLoan);
    }

    public function decideLoan(User $user): bool
    {
        return $this->holds($user, GroupPermission::ApproveLoan);
    }

    public function disburseLoan(User $user): bool
    {
        return $this->holds($user, GroupPermission::DisburseLoan);
    }

    public function recordRepayment(User $user): bool
    {
        return $this->holds($user, GroupPermission::RecordRepayment);
    }

    public function viewRepayments(User $user, Loan $loan): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        if ($this->holds($user, GroupPermission::ViewRepayments)) {
            return true;
        }

        // Ownership rule (decision 59): the borrower may view their own loan.
        // Compared by user id; a member with no linked user (null) never matches.
        return $loan->member->user_id === $user->id;
    }

    private function holds(User $user, GroupPermission $permission): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        return $user->hasPermissionTo($permission->value);
    }
}
