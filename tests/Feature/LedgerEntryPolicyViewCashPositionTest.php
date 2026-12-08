<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

function viewCashPolicyUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $user;
}

it('answers the cash position ability per role', function (GroupRole $role, bool $expected) {
    $user = viewCashPolicyUser($this->group, $role);

    expect($user->can('viewCashPosition', LedgerEntry::class))->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('denies the cash position ability when no current group is set', function () {
    $user = viewCashPolicyUser($this->group, GroupRole::Admin);

    app(CurrentGroup::class)->forget();

    expect($user->can('viewCashPosition', LedgerEntry::class))->toBeFalse();
});
