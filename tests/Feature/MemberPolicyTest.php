<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function memberPolicyUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    app(CurrentGroup::class)->set($group);

    return $user;
}

it('allows member management by role', function (GroupRole $role, bool $allowed) {
    $user = memberPolicyUser(Group::factory()->create(), $role);

    expect($user->can('manageMembers', Member::class))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, false],
    'secretary' => [GroupRole::Secretary, true],
    'member' => [GroupRole::Member, false],
]);

it('denies member management when no group is current', function () {
    $user = memberPolicyUser(Group::factory()->create(), GroupRole::Admin);

    expect($user->can('manageMembers', Member::class))->toBeTrue();

    app(CurrentGroup::class)->forget();

    expect($user->can('manageMembers', Member::class))->toBeFalse();
});

it('allows role assignment for the admin only', function (GroupRole $role, bool $allowed) {
    $user = memberPolicyUser(Group::factory()->create(), $role);

    expect($user->can('assignRoles', Member::class))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, false],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('denies role assignment when no group is current', function () {
    $user = memberPolicyUser(Group::factory()->create(), GroupRole::Admin);

    expect($user->can('assignRoles', Member::class))->toBeTrue();

    app(CurrentGroup::class)->forget();

    expect($user->can('assignRoles', Member::class))->toBeFalse();
});
