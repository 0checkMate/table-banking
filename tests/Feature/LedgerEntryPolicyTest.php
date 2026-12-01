<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function userWithRole(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return $user;
}

it('allows recording a contribution by role', function (GroupRole $role, bool $allowed) {
    $group = Group::factory()->create();
    $user = userWithRole($group, $role);

    app(CurrentGroup::class)->set($group);
    setPermissionsTeamId($group->id);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    expect($user->can('recordContribution', LedgerEntry::class))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('denies when no current group is set, even with a stale team id holding a role', function () {
    $group = Group::factory()->create();
    $user = userWithRole($group, GroupRole::Treasurer);

    app(CurrentGroup::class)->forget();
    setPermissionsTeamId($group->id);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    expect($user->can('recordContribution', LedgerEntry::class))->toBeFalse();
});
