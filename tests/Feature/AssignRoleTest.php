<?php

declare(strict_types=1);

use App\Actions\Members\AssignRole;
use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function assignRolePerson(Group $group, ?GroupRole $role = null, MemberStatus $status = MemberStatus::Active, bool $linked = true): Member
{
    $user = $linked ? User::factory()->create() : null;
    $member = Member::factory()->for($group)->create(['user_id' => $user?->id, 'status' => $status]);

    if ($user !== null && $role !== null) {
        app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
        $user->assignRole($role->value);
    }

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);

    return $member;
}

/**
 * @return list<string>
 */
function assignRoleNamesOf(Member $member, Group $group): array
{
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);

    return User::query()->findOrFail($member->user_id)->getRoleNames()->values()->all();
}

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);
});

it('assigns a role to a member with a linked login', function (GroupRole $role) {
    $member = assignRolePerson($this->group);

    app(AssignRole::class)->handle($member, $role);

    expect(assignRoleNamesOf($member, $this->group))->toBe([$role->value]);
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('replaces the existing role so a member holds exactly one', function () {
    $member = assignRolePerson($this->group, GroupRole::Treasurer);

    app(AssignRole::class)->handle($member, GroupRole::Secretary);

    expect(assignRoleNamesOf($member, $this->group))->toBe(['secretary']);
});

it('is idempotent when the member already holds the role', function () {
    $member = assignRolePerson($this->group, GroupRole::Treasurer);

    app(AssignRole::class)->handle($member, GroupRole::Treasurer);
    app(AssignRole::class)->handle($member, GroupRole::Treasurer);

    expect(assignRoleNamesOf($member, $this->group))->toBe(['treasurer']);
});

it('refuses a member without a linked login', function () {
    $member = assignRolePerson($this->group, null, MemberStatus::Active, false);

    expect(fn () => app(AssignRole::class)->handle($member, GroupRole::Treasurer))
        ->toThrow(MemberRejected::class, 'login');
});

it('refuses an exited member', function () {
    $member = assignRolePerson($this->group, null, MemberStatus::Exited);

    expect(fn () => app(AssignRole::class)->handle($member, GroupRole::Treasurer))
        ->toThrow(MemberRejected::class, 'exited');
});

it('refuses a member of another group', function () {
    $other = Group::factory()->create();
    $member = assignRolePerson($other);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    expect(fn () => app(AssignRole::class)->handle($member, GroupRole::Treasurer))
        ->toThrow(MemberRejected::class, 'current group');
});

it('requires a current group', function () {
    $member = assignRolePerson($this->group);
    app(CurrentGroup::class)->forget();

    expect(fn () => app(AssignRole::class)->handle($member, GroupRole::Treasurer))
        ->toThrow(LogicException::class);
});

it('refuses to demote the last active admin', function () {
    $admin = assignRolePerson($this->group, GroupRole::Admin);
    assignRolePerson($this->group, GroupRole::Treasurer);

    expect(fn () => app(AssignRole::class)->handle($admin, GroupRole::Member))
        ->toThrow(MemberRejected::class, 'admin');

    expect(assignRoleNamesOf($admin, $this->group))->toBe(['admin']);
});

it('allows a demotion while another active admin remains', function () {
    $admin = assignRolePerson($this->group, GroupRole::Admin);
    assignRolePerson($this->group, GroupRole::Admin);

    app(AssignRole::class)->handle($admin, GroupRole::Treasurer);

    expect(assignRoleNamesOf($admin, $this->group))->toBe(['treasurer']);
});

it('allows the last admin to be assigned the admin role again', function () {
    $admin = assignRolePerson($this->group, GroupRole::Admin);

    app(AssignRole::class)->handle($admin, GroupRole::Admin);

    expect(assignRoleNamesOf($admin, $this->group))->toBe(['admin']);
});

it('does not count an exited admin as the remaining admin', function () {
    $admin = assignRolePerson($this->group, GroupRole::Admin);
    assignRolePerson($this->group, GroupRole::Admin, MemberStatus::Exited);

    expect(fn () => app(AssignRole::class)->handle($admin, GroupRole::Member))
        ->toThrow(MemberRejected::class, 'admin');
});

it('leaves the same user\'s role in another group untouched', function () {
    $other = Group::factory()->create();
    $user = User::factory()->create();
    $here = Member::factory()->for($this->group)->create(['user_id' => $user->id]);
    $there = Member::factory()->for($other)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($other->id);
    $user->assignRole(GroupRole::Admin->value);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    app(AssignRole::class)->handle($here, GroupRole::Treasurer);

    expect(assignRoleNamesOf($here, $this->group))->toBe(['treasurer'])
        ->and(assignRoleNamesOf($there, $other))->toBe(['admin']);
});

it('restores the caller\'s permissions team id', function () {
    $member = assignRolePerson($this->group);
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId(987654);

    app(AssignRole::class)->handle($member, GroupRole::Treasurer);

    expect($registrar->getPermissionsTeamId())->toBe(987654);
});
