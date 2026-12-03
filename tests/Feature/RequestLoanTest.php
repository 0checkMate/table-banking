<?php

declare(strict_types=1);

use App\Actions\Loans\RequestLoan;
use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\LoanRequestRejected;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    [$this->borrowerUser, $this->borrower] = loanRequestParticipant($this->group, GroupRole::Member);
    $this->action = app(RequestLoan::class);
});

/**
 * @return array{0: User, 1: Member}
 */
function loanRequestParticipant(
    Group $group,
    GroupRole $role,
    MemberStatus $status = MemberStatus::Active,
): array {
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create([
        'user_id' => $user->id,
        'status' => $status,
    ]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return [$user, $member];
}

function loanRequestApprovers(Group $group, int $count, GroupRole $role = GroupRole::Admin): void
{
    foreach (range(1, $count) as $ignored) {
        loanRequestParticipant($group, $role);
    }
}

function loanRequestSavings(Member $member, User $recorder, int $amount): void
{
    LedgerEntry::create([
        'member_id' => $member->id,
        'type' => LedgerEntryType::Contribution,
        'direction' => LedgerDirection::In,
        'amount' => $amount,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $recorder->id,
    ]);
}

function loanRequestFunded(object $test, int $savings = 100000): void
{
    loanRequestSavings($test->borrower, $test->borrowerUser, $savings);
}

it('creates a requested loan with the group terms snapshotted', function () {
    $this->group->update(['interest_rate_bps' => 1250]);
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this);

    $loan = $this->action->handle($this->borrower, 150000, 6, $this->borrowerUser);

    $fresh = $loan->fresh();

    expect($fresh->status)->toBe(LoanStatus::Requested)
        ->and($fresh->group_id)->toBe($this->group->id)
        ->and($fresh->member_id)->toBe($this->borrower->id)
        ->and($fresh->principal)->toBe(150000)
        ->and($fresh->term_months)->toBe(6)
        ->and($fresh->interest_method)->toBe($this->group->interest_method)
        ->and($fresh->interest_rate_bps)->toBe(1250)
        ->and($fresh->requested_by)->toBe($this->borrowerUser->id)
        ->and($fresh->requested_on->toDateString())->toBe(now()->toDateString())
        ->and($fresh->approved_at)->toBeNull()
        ->and($fresh->disbursed_on)->toBeNull();
});

it('does not later change the loan when the group rate changes', function () {
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this);

    $loan = $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
    $this->group->update(['interest_rate_bps' => 2500]);

    expect($loan->fresh()->interest_rate_bps)->toBe(1000);
});

it('accepts a request that equals the available limit', function () {
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this, 100000);

    $loan = $this->action->handle($this->borrower, 300000, 6, $this->borrowerUser);

    expect($loan->exists)->toBeTrue();
});

it('rejects a request above the available limit', function () {
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this, 100000);

    $this->action->handle($this->borrower, 300001, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class, 'exceeds');

it('rejects a request from a member with no savings', function () {
    loanRequestApprovers($this->group, 2);

    $this->action->handle($this->borrower, 1000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class);

it('rejects a request when there are fewer eligible approvers than required', function () {
    loanRequestApprovers($this->group, 1);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class, 'approvers');

it('excludes the borrower from the eligible approvers', function () {
    [$adminUser, $adminBorrower] = loanRequestParticipant($this->group, GroupRole::Admin);
    loanRequestApprovers($this->group, 1);
    loanRequestSavings($adminBorrower, $adminUser, 100000);

    $this->action->handle($adminBorrower, 100000, 6, $adminUser);
})->throws(LoanRequestRejected::class, 'approvers');

it('does not count approvers whose membership has exited', function () {
    loanRequestApprovers($this->group, 1);
    loanRequestParticipant($this->group, GroupRole::Admin, MemberStatus::Exited);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class, 'approvers');

it('does not count members who lack the approve permission', function () {
    loanRequestApprovers($this->group, 1);
    loanRequestApprovers($this->group, 3, GroupRole::Member);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class, 'approvers');

it('counts every role that holds the approve permission', function (GroupRole $role) {
    loanRequestApprovers($this->group, 2, $role);
    loanRequestFunded($this);

    $loan = $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);

    expect($loan->exists)->toBeTrue();
})->with([
    'admin' => GroupRole::Admin,
    'treasurer' => GroupRole::Treasurer,
    'secretary' => GroupRole::Secretary,
]);

it('honours a group quorum different from the default', function () {
    $this->group->forceFill(['approvals_required' => 3])->save();
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class, 'approvers');

it('rejects a group configured with fewer than one required approval', function () {
    $this->group->forceFill(['approvals_required' => 0])->save();
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class);

it('rejects a borrower who is not an active member', function () {
    loanRequestApprovers($this->group, 2);
    [$exitedUser, $exited] = loanRequestParticipant($this->group, GroupRole::Member, MemberStatus::Exited);
    loanRequestSavings($exited, $exitedUser, 100000);

    $this->action->handle($exited, 100000, 6, $exitedUser);
})->throws(LoanRequestRejected::class);

it('rejects a borrower outside the current group', function () {
    loanRequestApprovers($this->group, 2);
    $foreign = Member::factory()->for(Group::factory()->create())->create();

    $this->action->handle($foreign, 100000, 6, $this->borrowerUser);
})->throws(LoanRequestRejected::class);

it('rejects a non-positive principal', function (int $principal) {
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, $principal, 6, $this->borrowerUser);
})->with([0, -1])->throws(LoanRequestRejected::class);

it('rejects a non-positive term', function (int $term) {
    loanRequestApprovers($this->group, 2);
    loanRequestFunded($this);

    $this->action->handle($this->borrower, 100000, $term, $this->borrowerUser);
})->with([0, -1])->throws(LoanRequestRejected::class);

it('persists nothing when a request is rejected', function () {
    loanRequestApprovers($this->group, 1);
    loanRequestFunded($this);

    try {
        $this->action->handle($this->borrower, 100000, 6, $this->borrowerUser);
    } catch (LoanRequestRejected) {
        // Expected: asserted below.
    }

    expect(Loan::count())->toBe(0);
});
