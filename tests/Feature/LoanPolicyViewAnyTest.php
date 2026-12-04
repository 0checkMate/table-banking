<?php

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function loanViewPolicyUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create([
        'user_id' => $user->id,
        'status' => MemberStatus::Active->value,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return $user->unsetRelation('roles')->unsetRelation('permissions');
}

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);
});

it('lets every role view the loan list', function (GroupRole $role) {
    $user = loanViewPolicyUser($this->group, $role);

    expect($user->can('viewAny', Loan::class))->toBeTrue();
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('fails closed when there is no current group', function () {
    $user = loanViewPolicyUser($this->group, GroupRole::Admin);
    app(CurrentGroup::class)->forget();

    expect($user->can('viewAny', Loan::class))->toBeFalse();
});
