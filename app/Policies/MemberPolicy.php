<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupPermission;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;

final class MemberPolicy
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    public function manageMembers(User $user): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        return $user->hasPermissionTo(GroupPermission::ManageMembers->value);
    }

    public function assignRoles(User $user): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        return $user->hasPermissionTo(GroupPermission::AssignRoles->value);
    }

    public function viewStatement(User $user, Member $member): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        if ($member->group_id !== $this->currentGroup->id()) {
            return false;
        }

        if ($user->hasPermissionTo(GroupPermission::ViewStatements->value)) {
            return true;
        }

        return $member->user_id !== null && $member->user_id === $user->id;
    }
}
