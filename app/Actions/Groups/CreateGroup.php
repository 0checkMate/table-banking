<?php

declare(strict_types=1);

namespace App\Actions\Groups;

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class CreateGroup
{
    public function handle(User $creator, string $name): Group
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        try {
            return DB::transaction(function () use ($creator, $name, $registrar): Group {
                // The created event provisions the four roles (ProvisionGroupRoles).
                $group = Group::create(['name' => $name]);

                $member = new Member([
                    'user_id' => $creator->id,
                    'name' => $creator->name,
                    'status' => MemberStatus::Active,
                    'joined_on' => now(),
                ]);
                $member->forceFill(['group_id' => $group->id])->save();

                $registrar->setPermissionsTeamId($group->id);
                $creator->assignRole(GroupRole::Admin->value);

                return $group;
            });
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $creator->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
