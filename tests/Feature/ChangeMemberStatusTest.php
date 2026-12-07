<?php

declare(strict_types=1);

use App\Actions\Members\ChangeMemberStatus;
use App\Enums\GroupRole;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function memberStatusPerson(Group $group, ?GroupRole $role = null, MemberStatus $status = MemberStatus::Active): Member
{
    if ($role === null) {
        return Member::factory()->for($group)->create(['status' => $status]);
    }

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

it('exits an active member who has no loans', function () {
    $member = memberStatusPerson($this->group);

    app(ChangeMemberStatus::class)->handle($member, MemberStatus::Exited);

    expect($member->fresh()->status)->toBe(MemberStatus::Exited);
});

it('reactivates an exited member', function () {
    $member = memberStatusPerson($this->group, null, MemberStatus::Exited);

    app(ChangeMemberStatus::class)->handle($member, MemberStatus::Active);

    expect($member->fresh()->status)->toBe(MemberStatus::Active);
});

it('rejects exiting a member who has already exited', function () {
    $member = memberStatusPerson($this->group, null, MemberStatus::Exited);

    expect(fn () => app(ChangeMemberStatus::class)->handle($member, MemberStatus::Exited))
        ->toThrow(MemberRejected::class, 'already');
});

it('rejects reactivating a member who is already active', function () {
    $member = memberStatusPerson($this->group);

    expect(fn () => app(ChangeMemberStatus::class)->handle($member, MemberStatus::Active))
        ->toThrow(MemberRejected::class, 'already');
});

it('refuses an exit while the member has an open loan', function (LoanStatus $status) {
    $member = memberStatusPerson($this->group);
    Loan::factory()->create(['member_id' => $member->id, 'status' => $status]);

    expect(fn () => app(ChangeMemberStatus::class)->handle($member, MemberStatus::Exited))
        ->toThrow(MemberRejected::class, 'loan');

    expect($member->fresh()->status)->toBe(MemberStatus::Active);
})->with([
    'requested' => [LoanStatus::Requested],
    'approved' => [LoanStatus::Approved],
    'disbursed' => [LoanStatus::Disbursed],
]);

it('allows an exit when every loan is closed or rejected', function () {
    $member = memberStatusPerson($this->group);
    Loan::factory()->create(['member_id' => $member->id, 'status' => LoanStatus::Closed]);
    Loan::factory()->create(['member_id' => $member->id, 'status' => LoanStatus::Rejected]);

    app(ChangeMemberStatus::class)->handle($member, MemberStatus::Exited);

    expect($member->fresh()->status)->toBe(MemberStatus::Exited);
});

it('ignores open loans that belong to other members', function () {
    $member = memberStatusPerson($this->group);
    $other = memberStatusPerson($this->group);
    Loan::factory()->create(['member_id' => $other->id, 'status' => LoanStatus::Disbursed]);

    app(ChangeMemberStatus::class)->handle($member, MemberStatus::Exited);

    expect($member->fresh()->status)->toBe(MemberStatus::Exited);
});

it('refuses to exit the last active admin', function () {
    $admin = memberStatusPerson($this->group, GroupRole::Admin);
    memberStatusPerson($this->group, GroupRole::Treasurer);

    expect(fn () => app(ChangeMemberStatus::class)->handle($admin, MemberStatus::Exited))
        ->toThrow(MemberRejected::class, 'admin');

    expect($admin->fresh()->status)->toBe(MemberStatus::Active);
});

it('allows an admin to exit when another active admin remains', function () {
    $admin = memberStatusPerson($this->group, GroupRole::Admin);
    memberStatusPerson($this->group, GroupRole::Admin);

    app(ChangeMemberStatus::class)->handle($admin, MemberStatus::Exited);

    expect($admin->fresh()->status)->toBe(MemberStatus::Exited);
});

it('does not count an exited admin as the remaining admin', function () {
    $admin = memberStatusPerson($this->group, GroupRole::Admin);
    memberStatusPerson($this->group, GroupRole::Admin, MemberStatus::Exited);

    expect(fn () => app(ChangeMemberStatus::class)->handle($admin, MemberStatus::Exited))
        ->toThrow(MemberRejected::class, 'admin');
});

it('rejects a member who belongs to another group', function () {
    $outsider = Member::factory()->create();

    expect(fn () => app(ChangeMemberStatus::class)->handle($outsider, MemberStatus::Exited))
        ->toThrow(MemberRejected::class, 'current group');
});

it('requires a current group', function () {
    $member = memberStatusPerson($this->group);
    app(CurrentGroup::class)->forget();

    expect(fn () => app(ChangeMemberStatus::class)->handle($member, MemberStatus::Exited))
        ->toThrow(LogicException::class);
});

it('restores the caller\'s permissions team id after the admin check', function () {
    $admin = memberStatusPerson($this->group, GroupRole::Admin);
    memberStatusPerson($this->group, GroupRole::Admin);
    app(PermissionRegistrar::class)->setPermissionsTeamId(999);

    app(ChangeMemberStatus::class)->handle($admin, MemberStatus::Exited);

    expect(app(PermissionRegistrar::class)->getPermissionsTeamId())->toBe(999);
});
