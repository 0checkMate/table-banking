<?php

declare(strict_types=1);

use App\Actions\Loans\DecideLoan;
use App\Enums\ApprovalDecision;
use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\LoanDecisionRejected;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    [$this->borrowerUser, $this->borrower] = loanDecisionParticipant($this->group, GroupRole::Member);
    loanDecisionSavings($this->borrower, $this->borrowerUser, 100000);

    $this->loan = Loan::factory()->create([
        'member_id' => $this->borrower->id,
        'principal' => 150000,
        'requested_by' => $this->borrowerUser->id,
    ]);

    $this->action = app(DecideLoan::class);
});

/**
 * @return array{0: User, 1: Member}
 */
function loanDecisionParticipant(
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

/**
 * @return list<User>
 */
function loanDecisionVoters(Group $group, int $count, GroupRole $role = GroupRole::Admin): array
{
    $users = [];

    foreach (range(1, $count) as $ignored) {
        [$users[]] = loanDecisionParticipant($group, $role);
    }

    return $users;
}

function loanDecisionSavings(Member $member, User $recorder, int $amount): void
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

it('records an approval vote and leaves the loan requested until quorum', function () {
    [$first] = loanDecisionVoters($this->group, 2);

    $loan = $this->action->handle($this->loan, $first, ApprovalDecision::Approved);

    $vote = LoanApproval::query()->where('loan_id', $this->loan->id)->sole();

    expect($loan->status)->toBe(LoanStatus::Requested)
        ->and($loan->approved_at)->toBeNull()
        ->and($vote->approver_user_id)->toBe($first->id)
        ->and($vote->decision)->toBe(ApprovalDecision::Approved)
        ->and($vote->group_id)->toBe($this->group->id)
        ->and($vote->decided_at)->not->toBeNull();
});

it('approves the loan when the required number of approvals is reached', function () {
    [$first, $second] = loanDecisionVoters($this->group, 2);

    $this->action->handle($this->loan, $first, ApprovalDecision::Approved);
    $loan = $this->action->handle($this->loan->fresh(), $second, ApprovalDecision::Approved);

    expect($loan->fresh()->status)->toBe(LoanStatus::Approved)
        ->and($loan->fresh()->approved_at)->not->toBeNull();
});

it('honours a group quorum different from the default', function () {
    $this->group->forceFill(['approvals_required' => 3])->save();
    [$first, $second, $third] = loanDecisionVoters($this->group, 3);

    $this->action->handle($this->loan, $first, ApprovalDecision::Approved);
    $this->action->handle($this->loan->fresh(), $second, ApprovalDecision::Approved);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Requested);

    $this->action->handle($this->loan->fresh(), $third, ApprovalDecision::Approved);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Approved);
});

it('ends the request on a single rejection, even after an approval', function () {
    [$first, $second] = loanDecisionVoters($this->group, 2);

    $this->action->handle($this->loan, $first, ApprovalDecision::Approved);
    $this->action->handle($this->loan->fresh(), $second, ApprovalDecision::Rejected);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Rejected)
        ->and($this->loan->fresh()->approved_at)->toBeNull();
});

it('does not allow the borrower to vote on their own loan', function (ApprovalDecision $decision) {
    [$adminUser, $adminMember] = loanDecisionParticipant($this->group, GroupRole::Admin);
    loanDecisionSavings($adminMember, $adminUser, 100000);
    $ownLoan = Loan::factory()->create([
        'member_id' => $adminMember->id,
        'principal' => 100000,
        'requested_by' => $adminUser->id,
    ]);

    expect(fn () => $this->action->handle($ownLoan, $adminUser, $decision))
        ->toThrow(LoanDecisionRejected::class, 'own loan');

    expect(LoanApproval::count())->toBe(0)
        ->and($ownLoan->fresh()->status)->toBe(LoanStatus::Requested);
})->with([
    'approve' => ApprovalDecision::Approved,
    'reject' => ApprovalDecision::Rejected,
]);

it('rejects a second vote from the same approver', function () {
    [$first] = loanDecisionVoters($this->group, 2);

    $this->action->handle($this->loan, $first, ApprovalDecision::Approved);

    expect(fn () => $this->action->handle($this->loan->fresh(), $first, ApprovalDecision::Approved))
        ->toThrow(LoanDecisionRejected::class, 'already');

    expect(LoanApproval::count())->toBe(1);
});

it('rejects a vote from a user without the approve permission', function () {
    [$plain] = loanDecisionParticipant($this->group, GroupRole::Member);

    $this->action->handle($this->loan, $plain, ApprovalDecision::Approved);
})->throws(LoanDecisionRejected::class, 'permission');

it('rejects a vote from an approver whose membership has exited', function () {
    [$exited] = loanDecisionParticipant($this->group, GroupRole::Admin, MemberStatus::Exited);

    $this->action->handle($this->loan, $exited, ApprovalDecision::Approved);
})->throws(LoanDecisionRejected::class, 'member');

it('rejects a vote from a user who is not a member of the group', function () {
    $outsider = User::factory()->create();

    $this->action->handle($this->loan, $outsider, ApprovalDecision::Approved);
})->throws(LoanDecisionRejected::class);

it('rejects a vote on a loan that is no longer requested', function (LoanStatus $status) {
    [$voter] = loanDecisionVoters($this->group, 1);
    $this->loan->forceFill(['status' => $status])->save();

    $this->action->handle($this->loan->fresh(), $voter, ApprovalDecision::Approved);
})->with([
    'approved' => LoanStatus::Approved,
    'rejected' => LoanStatus::Rejected,
    'disbursed' => LoanStatus::Disbursed,
    'closed' => LoanStatus::Closed,
])->throws(LoanDecisionRejected::class, 'no longer');

it('rejects an approval that exceeds the available limit and records no vote', function () {
    [$voter] = loanDecisionVoters($this->group, 1);
    $this->loan->forceFill(['principal' => 300001])->save();

    expect(fn () => $this->action->handle($this->loan->fresh(), $voter, ApprovalDecision::Approved))
        ->toThrow(LoanDecisionRejected::class, 'exceeds');

    expect(LoanApproval::count())->toBe(0)
        ->and($this->loan->fresh()->status)->toBe(LoanStatus::Requested);
});

it('allows a rejection even when the loan exceeds the available limit', function () {
    [$voter] = loanDecisionVoters($this->group, 1);
    $this->loan->forceFill(['principal' => 300001])->save();

    $this->action->handle($this->loan->fresh(), $voter, ApprovalDecision::Rejected);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Rejected);
});

it('rejects a vote when the group is configured with fewer than one required approval', function () {
    [$voter] = loanDecisionVoters($this->group, 1);
    $this->group->forceFill(['approvals_required' => 0])->save();

    $this->action->handle($this->loan, $voter, ApprovalDecision::Approved);
})->throws(LoanDecisionRejected::class);

it('rejects a loan that belongs to another group', function () {
    [$voter] = loanDecisionVoters($this->group, 1);
    $foreignMember = Member::factory()->for(Group::factory()->create())->create();
    $foreignLoan = Loan::factory()->create(['member_id' => $foreignMember->id]);

    $this->action->handle($foreignLoan, $voter, ApprovalDecision::Approved);
})->throws(LoanDecisionRejected::class);
