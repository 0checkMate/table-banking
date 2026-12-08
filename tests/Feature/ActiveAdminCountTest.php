<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Services\Members\ActiveAdminCount;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function activeAdminPerson(Group $group, GroupRole $role, MemberStatus $status = MemberStatus::Active): Member
{
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id, 'status' => $status]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $member;
}

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);
});

it('counts the other active members whose user holds the assign permission', function () {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    activeAdminPerson($this->group, GroupRole::Admin);

    expect(app(ActiveAdminCount::class)->excluding($subject))->toBe(1);
});

it('does not count the excluded member', function () {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);

    expect(app(ActiveAdminCount::class)->excluding($subject))->toBe(0);
});

it('does not count an exited admin', function () {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    activeAdminPerson($this->group, GroupRole::Admin, MemberStatus::Exited);

    expect(app(ActiveAdminCount::class)->excluding($subject))->toBe(0);
});

it('does not count a member without a linked user', function () {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    Member::factory()->for($this->group)->create(['user_id' => null]);

    expect(app(ActiveAdminCount::class)->excluding($subject))->toBe(0);
});

it('does not count a role that lacks the assign permission', function (GroupRole $role) {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    activeAdminPerson($this->group, $role);

    expect(app(ActiveAdminCount::class)->excluding($subject))->toBe(0);
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('does not count a user who is admin only in another group', function () {
    $other = Group::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($this->group)->create(['user_id' => $user->id]);

    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($other->id);
    $user->assignRole(GroupRole::Admin->value);
    $registrar->setPermissionsTeamId($this->group->id);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');
    $user->assignRole(GroupRole::Member->value);

    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    activeAdminPerson($this->group, GroupRole::Admin);

    expect(app(ActiveAdminCount::class)->excluding($subject))->toBe(1);
});

it('restores the permissions team id it found', function () {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    activeAdminPerson($this->group, GroupRole::Admin);
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId(987654);

    app(ActiveAdminCount::class)->excluding($subject);

    expect($registrar->getPermissionsTeamId())->toBe(987654);
});

it('requires a current group', function () {
    $subject = activeAdminPerson($this->group, GroupRole::Admin);
    app(CurrentGroup::class)->forget();

    expect(fn () => app(ActiveAdminCount::class)->excluding($subject))
        ->toThrow(LogicException::class);
});
