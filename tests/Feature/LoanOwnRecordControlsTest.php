<?php

use App\Enums\GroupRole;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\Scopes\GroupScope;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

function loanOwnUser(Group $group, GroupRole $role): User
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

// When $borrowerUser is given, the loan belongs to that user's EXISTING member record
// (members are unique per group and user).
function loanOwnLoan(Group $group, LoanStatus $status, ?User $borrowerUser = null): Loan
{
    $member = $borrowerUser === null
        ? Member::factory()->for($group)->create(['status' => MemberStatus::Active->value])
        : Member::query()->withoutGlobalScope(GroupScope::class)
            ->where('group_id', $group->id)
            ->where('user_id', $borrowerUser->id)
            ->firstOrFail();

    return Loan::factory()->create([
        'member_id' => $member->id,
        'status' => $status->value,
    ]);
}

beforeEach(function () {
    $this->group = Group::factory()->create();
});

it('hides vote controls on the viewer\'s own loan', function () {
    $viewer = loanOwnUser($this->group, GroupRole::Admin);
    $own = loanOwnLoan($this->group, LoanStatus::Requested, $viewer);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertDontSee(route('loans.decide', $own));
});

it('still shows vote controls on other members\' loans', function () {
    $viewer = loanOwnUser($this->group, GroupRole::Admin);
    $other = loanOwnLoan($this->group, LoanStatus::Requested);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee(route('loans.decide', $other));
});

it('hides the disburse control on the viewer\'s own loan', function () {
    $viewer = loanOwnUser($this->group, GroupRole::Treasurer);
    $own = loanOwnLoan($this->group, LoanStatus::Approved, $viewer);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertDontSee(route('loans.disburse', $own));
});

it('still shows the disburse control on other members\' loans', function () {
    $viewer = loanOwnUser($this->group, GroupRole::Treasurer);
    $other = loanOwnLoan($this->group, LoanStatus::Approved);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee(route('loans.disburse', $other));
});
