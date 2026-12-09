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

    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

/**
 * @return array{0: User, 1: Member}
 */
function statementPolicyPerson(Group $group, GroupRole $role): array
{
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return [$user, $member];
}

it('answers the statement ability for another member per role', function (GroupRole $role, bool $expected) {
    [$user] = statementPolicyPerson($this->group, $role);
    $other = Member::factory()->for($this->group)->create();

    expect($user->can('viewStatement', $other))->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('lets every role view the statement of its own member record', function (GroupRole $role) {
    [$user, $member] = statementPolicyPerson($this->group, $role);

    expect($user->can('viewStatement', $member))->toBeTrue();
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('denies the statement ability when no current group is set', function () {
    [$user, $member] = statementPolicyPerson($this->group, GroupRole::Admin);

    expect($user->can('viewStatement', $member))->toBeTrue();

    app(CurrentGroup::class)->forget();

    expect($user->can('viewStatement', $member))->toBeFalse();
});

it('denies the statement of a member from another group even to an officer', function () {
    [$user, $member] = statementPolicyPerson($this->group, GroupRole::Admin);
    $foreign = Member::factory()->create();

    expect($user->can('viewStatement', $member))->toBeTrue()
        ->and($user->can('viewStatement', $foreign))->toBeFalse();
});
