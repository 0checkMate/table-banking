<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\Scopes\GroupScope;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function repaymentHistoryPolicyUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $user;
}

function repaymentHistoryPolicyLoan(Group $group, User $borrower): Loan
{
    $member = Member::query()
        ->withoutGlobalScope(GroupScope::class)
        ->where('group_id', $group->id)
        ->where('user_id', $borrower->id)
        ->firstOrFail();

    return Loan::factory()->create(['member_id' => $member->id]);
}

it('answers the view repayments ability by role for a viewer who is not the borrower', function (GroupRole $role, bool $expected) {
    $group = Group::factory()->create();
    $borrower = repaymentHistoryPolicyUser($group, GroupRole::Member);
    $loan = repaymentHistoryPolicyLoan($group, $borrower);
    $viewer = repaymentHistoryPolicyUser($group, $role);
    app(CurrentGroup::class)->set($group);

    expect($viewer->can('viewRepayments', $loan))->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('lets the borrower view their own loan without the permission', function (GroupRole $role) {
    $group = Group::factory()->create();
    $borrower = repaymentHistoryPolicyUser($group, $role);
    $loan = repaymentHistoryPolicyLoan($group, $borrower);
    app(CurrentGroup::class)->set($group);

    expect($borrower->can('viewRepayments', $loan))->toBeTrue();
})->with([
    'member' => [GroupRole::Member],
    'secretary' => [GroupRole::Secretary],
]);

it('denies another plain member on the same loan the borrower may view', function () {
    $group = Group::factory()->create();
    $borrower = repaymentHistoryPolicyUser($group, GroupRole::Member);
    $other = repaymentHistoryPolicyUser($group, GroupRole::Member);
    $loan = repaymentHistoryPolicyLoan($group, $borrower);
    app(CurrentGroup::class)->set($group);

    expect($borrower->can('viewRepayments', $loan))->toBeTrue()
        ->and($other->can('viewRepayments', $loan))->toBeFalse();
});

it('denies the view repayments ability when no current group is set', function () {
    $group = Group::factory()->create();
    $borrower = repaymentHistoryPolicyUser($group, GroupRole::Member);
    $admin = repaymentHistoryPolicyUser($group, GroupRole::Admin);
    $loan = repaymentHistoryPolicyLoan($group, $borrower);
    app(CurrentGroup::class)->forget();

    expect($admin->can('viewRepayments', $loan))->toBeFalse()
        ->and($borrower->can('viewRepayments', $loan))->toBeFalse();
});
