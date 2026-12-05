<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function repaymentPolicyUserWithRole(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $user;
}

it('answers the record repayment ability by role', function (GroupRole $role, bool $expected) {
    $group = Group::factory()->create();
    $user = repaymentPolicyUserWithRole($group, $role);
    app(CurrentGroup::class)->set($group);

    expect($user->can('recordRepayment', Loan::class))->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('denies the record repayment ability when no current group is set', function () {
    $group = Group::factory()->create();
    $user = repaymentPolicyUserWithRole($group, GroupRole::Admin);
    app(CurrentGroup::class)->forget();

    expect($user->can('recordRepayment', Loan::class))->toBeFalse();
});
