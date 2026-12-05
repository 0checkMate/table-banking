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

function repaymentHistoryLinkUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $user;
}

function repaymentHistoryLinkMember(Group $group, User $user): Member
{
    return Member::query()
        ->withoutGlobalScope(GroupScope::class)
        ->where('group_id', $group->id)
        ->where('user_id', $user->id)
        ->firstOrFail();
}

function repaymentHistoryLinkLoan(Group $group, User $borrowerUser): Loan
{
    return Loan::factory()->create([
        'member_id' => repaymentHistoryLinkMember($group, $borrowerUser)->id,
        'status' => LoanStatus::Disbursed->value,
    ]);
}

function repaymentHistoryLinkHref(Loan $loan): string
{
    return 'href="'.route('loans.show', $loan).'"';
}

it('shows the view link on another member\'s loan to a treasurer, without balances', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentHistoryLinkUser($group, GroupRole::Member);
    $treasurer = repaymentHistoryLinkUser($group, GroupRole::Treasurer);
    $loan = repaymentHistoryLinkLoan($group, $borrowerUser);

    $this->actingAs($treasurer)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee(repaymentHistoryLinkHref($loan), false)
        ->assertDontSee('Remaining')
        ->assertDontSee('Total still owed');
});

it('shows a borrower the link on their own loan only', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentHistoryLinkUser($group, GroupRole::Member);
    $otherUser = repaymentHistoryLinkUser($group, GroupRole::Member);
    $own = repaymentHistoryLinkLoan($group, $borrowerUser);
    $other = repaymentHistoryLinkLoan($group, $otherUser);

    $this->actingAs($borrowerUser)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee(repaymentHistoryLinkHref($own), false)
        ->assertDontSee(repaymentHistoryLinkHref($other), false);
});

it('hides the view link from a secretary', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentHistoryLinkUser($group, GroupRole::Member);
    $secretary = repaymentHistoryLinkUser($group, GroupRole::Secretary);
    $loan = repaymentHistoryLinkLoan($group, $borrowerUser);
    $borrowerName = repaymentHistoryLinkMember($group, $borrowerUser)->name;

    $this->actingAs($secretary)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee($borrowerName)
        ->assertDontSee(repaymentHistoryLinkHref($loan), false);
});

it('hides the view link from a member who is not the borrower', function () {
    $group = Group::factory()->create();
    $borrowerUser = repaymentHistoryLinkUser($group, GroupRole::Member);
    $member = repaymentHistoryLinkUser($group, GroupRole::Member);
    $loan = repaymentHistoryLinkLoan($group, $borrowerUser);
    $borrowerName = repaymentHistoryLinkMember($group, $borrowerUser)->name;

    $this->actingAs($member)
        ->get(route('loans.index'))
        ->assertOk()
        ->assertSee($borrowerName)
        ->assertDontSee(repaymentHistoryLinkHref($loan), false);
});
