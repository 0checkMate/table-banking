<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupPermission;
use App\Models\User;
use App\Support\CurrentGroup;

final class LoanPolicy
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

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

    private function holds(User $user, GroupPermission $permission): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        return $user->hasPermissionTo($permission->value);
    }
}
