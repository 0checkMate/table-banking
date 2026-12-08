<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupPermission;
use App\Models\User;
use App\Support\CurrentGroup;

final class LedgerEntryPolicy
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    public function recordContribution(User $user): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        return $user->hasPermissionTo(GroupPermission::RecordContribution->value);
    }

    public function viewCashPosition(User $user): bool
    {
        if ($this->currentGroup->id() === null) {
            return false;
        }

        return $user->hasPermissionTo(GroupPermission::ViewCashPosition->value);
    }
}
