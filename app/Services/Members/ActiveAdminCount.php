<?php

declare(strict_types=1);

namespace App\Services\Members;

use App\Enums\GroupPermission;
use App\Enums\MemberStatus;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

/**
 * The single definition of "active administrator": an active member with a linked
 * user who holds roles.assign in the current group. Used by every last-admin guard.
 */
final class ActiveAdminCount
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
    ) {}

    public function excluding(Member $member): int
    {
        $groupId = $this->currentGroup->id();

        if ($groupId === null) {
            throw new LogicException('A current group is required to count administrators.');
        }

        $userIds = Member::query()
            ->where('status', MemberStatus::Active)
            ->whereNotNull('user_id')
            ->whereKeyNot($member->id)
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return 0;
        }

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($groupId);

            return User::query()
                ->whereIn('id', $userIds)
                ->get()
                ->filter(fn (User $user): bool => $user->checkPermissionTo(GroupPermission::AssignRoles->value))
                ->count();
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }
}
