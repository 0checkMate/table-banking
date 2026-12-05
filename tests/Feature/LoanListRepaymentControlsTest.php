<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\LoanStatus;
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

function repaymentControlsUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $user;
}

function repaymentControlsMember(Group $group, User $user): Member
{
    return Member::query()
        ->withoutGlobalScope(GroupScope::class)
        ->where('group_id', $group->id)
        ->where('user_id', $user->id)
        ->firstOrFail();
}

function repaymentControlsLoan(Group $group, User $borrowerUser, LoanStatus $status): Loan
{
    return Loan::factory()->create([
        'member_id' => repaymentControlsMember($group, $borrowerUser)->id,
        'status' => $status->value,
    ]);
}

it('shows the repay control on a disbursed loan to a treasurer', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentControlsUser($group, GroupRole::Member);
    $treasurer = repaymentControlsUser($group, GroupRole::Treasurer);
    $loan = repaymentControlsLoan($group, $borrowerUser, LoanStatus::Disbursed);

    $this->actingAs($treasurer)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee(route('loans.repay', $loan), false)
        ->assertSee('name="amount"', false)
        ->assertSee('name="occurred_on"', false)
        ->assertSee('name="reference"', false);
});

it('hides the repay control from a secretary', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentControlsUser($group, GroupRole::Member);
    $secretary = repaymentControlsUser($group, GroupRole::Secretary);
    $loan = repaymentControlsLoan($group, $borrowerUser, LoanStatus::Disbursed);
    $borrowerName = repaymentControlsMember($group, $borrowerUser)->name;

    $this->actingAs($secretary)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee($borrowerName)
        ->assertDontSee(route('loans.repay', $loan), false);
});

it('hides the repay control from a plain member', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentControlsUser($group, GroupRole::Member);
    $member = repaymentControlsUser($group, GroupRole::Member);
    $loan = repaymentControlsLoan($group, $borrowerUser, LoanStatus::Disbursed);
    $borrowerName = repaymentControlsMember($group, $borrowerUser)->name;

    $this->actingAs($member)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee($borrowerName)
        ->assertDontSee(route('loans.repay', $loan), false);
});

it('hides the repay control on the viewer\'s own loan', function () {
    $group = Group::factory()->create();
    $treasurer = repaymentControlsUser($group, GroupRole::Treasurer);
    $own = repaymentControlsLoan($group, $treasurer, LoanStatus::Disbursed);
    $otherUser = repaymentControlsUser($group, GroupRole::Member);
    $other = repaymentControlsLoan($group, $otherUser, LoanStatus::Disbursed);

    $this->actingAs($treasurer)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee(route('loans.repay', $other), false)
        ->assertDontSee(route('loans.repay', $own), false);
});

it('hides the repay control on loans that are not disbursed', function (LoanStatus $status) {
    $group = Group::factory()->create();
    $borrowerUser = repaymentControlsUser($group, GroupRole::Member);
    $treasurer = repaymentControlsUser($group, GroupRole::Treasurer);
    $loan = repaymentControlsLoan($group, $borrowerUser, $status);
    $borrowerName = repaymentControlsMember($group, $borrowerUser)->name;

    $this->actingAs($treasurer)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee($borrowerName)
        ->assertDontSee(route('loans.repay', $loan), false);
})->with([
    'requested' => [LoanStatus::Requested],
    'approved' => [LoanStatus::Approved],
    'closed' => [LoanStatus::Closed],
]);

it('displays a repayment error above the loan table', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentControlsUser($group, GroupRole::Member);
    $treasurer = repaymentControlsUser($group, GroupRole::Treasurer);
    $loan = repaymentControlsLoan($group, $borrowerUser, LoanStatus::Disbursed);

    $this->actingAs($treasurer)
        ->from(route('loans.index'))
        ->followingRedirects()
        ->post(route('loans.repay', $loan), [
            'amount' => '999999.00',
            'occurred_on' => now()->format('Y-m-d'),
        ])
        ->assertOk()
        ->assertSee('exceeds');
});
