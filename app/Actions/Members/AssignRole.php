<?php

declare(strict_types=1);

namespace App\Actions\Members;

use App\Enums\GroupPermission;
use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Services\Members\ActiveAdminCount;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

final class AssignRole
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly ActiveAdminCount $activeAdminCount,
    ) {}

    public function handle(Member $member, GroupRole $role): Member
    {
        $groupId = $this->currentGroup->id();

        if ($groupId === null) {
            throw new LogicException('A current group is required to assign a role.');
        }

        if ($member->group_id !== $groupId) {
            throw new MemberRejected('That member does not belong to the current group.');
        }

        return DB::transaction(function () use ($member, $role, $groupId): Member {
            Group::query()->whereKey($groupId)->lockForUpdate()->firstOrFail();

            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === MemberStatus::Exited) {
                throw new MemberRejected('An exited member cannot be assigned a role.');
            }

            if ($locked->user_id === null) {
                throw new MemberRejected('That member has no login linked.');
            }

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($groupId);

                $user = User::query()->findOrFail($locked->user_id);
                $assignPermission = GroupPermission::AssignRoles->value;

                $holdsAssign = $user->checkPermissionTo($assignPermission);
                $newRoleCarriesAssign = collect($role->permissions())
                    ->map(fn (mixed $permission): mixed => $permission instanceof GroupPermission ? $permission->value : $permission)
                    ->contains($assignPermission);

                if ($holdsAssign && ! $newRoleCarriesAssign && $this->activeAdminCount->excluding($locked) < 1) {
                    throw new MemberRejected('The last active admin cannot be demoted.');
                }

                $user->syncRoles($role->value);
                $user->unsetRelation('roles');
                $user->unsetRelation('permissions');
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
            }

            return $locked;
        });
    }
}
