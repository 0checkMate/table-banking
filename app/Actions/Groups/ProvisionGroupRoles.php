<?php

declare(strict_types=1);

namespace App\Actions\Groups;

use App\Enums\GroupPermission;
use App\Enums\GroupRole;
use App\Models\Group;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

final class ProvisionGroupRoles
{
    public function handle(Group $group): void
    {
        foreach (GroupPermission::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (GroupRole::cases() as $groupRole) {
            $role = Role::firstOrCreate([
                'name' => $groupRole->value,
                'guard_name' => 'web',
                'group_id' => $group->id,
            ]);

            $role->syncPermissions(
                array_map(fn (GroupPermission $permission): string => $permission->value, $groupRole->permissions()),
            );
        }
    }
}
