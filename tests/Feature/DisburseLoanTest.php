<?php

declare(strict_types=1);

use App\Actions\Loans\DisburseLoan;
use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\LoanDisbursementRejected;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use App\Services\Ledger\CashPosition;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    [$this->treasurer, $this->treasurerMember] = loanDisbursementParticipant($this->group, GroupRole::Treasurer);
    [$this->borrowerUser, $this->borrower] = loanDisbursementParticipant($this->group, GroupRole::Member);

    // Limit: 3 x 100000 = 300000. Group cash: 100000 + 100000 = 200000.
    loanDisbursementContribution($this->borrower, $this->treasurer, 100000);
    loanDisbursementContribution($this->treasurerMember, $this->treasurer, 100000);

    $this->loan = loanDisbursementApprovedLoan($this->borrower, $this->borrowerUser, 150000);
    $this->action = app(DisburseLoan::class);
});

/**
 * @return array{0: User, 1: Member}
 */
function loanDisbursementParticipant(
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

function loanDisbursementContribution(Member $member, User $recorder, int $amount): void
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

function loanDisbursementApprovedLoan(
    Member $member,
    User $requester,
    int $principal,
    LoanStatus $status = LoanStatus::Approved,
): Loan {
    return Loan::factory()->create([
        'member_id' => $member->id,
        'principal' => $principal,
        'term_months' => 6,
        'status' => $status,
        'requested_by' => $requester->id,
    ]);
}

it('disburses an approved loan and records the outgoing ledger entry', function () {
    $this->action->handle($this->loan, $this->treasurer);

    $loan = $this->loan->fresh();
    $entry = LedgerEntry::query()->where('type', LedgerEntryType::Disbursement)->sole();

    expect($loan->status)->toBe(LoanStatus::Disbursed)
        ->and($loan->disbursed_on->toDateString())->toBe(now()->toDateString())
        ->and($entry->direction)->toBe(LedgerDirection::Out)
        ->and($entry->amount)->toBe(150000)
        ->and($entry->loan_id)->toBe($loan->id)
        ->and($entry->member_id)->toBe($this->borrower->id)
        ->and($entry->group_id)->toBe($this->group->id)
        ->and($entry->recorded_by)->toBe($this->treasurer->id)
        ->and($entry->occurred_on->toDateString())->toBe(now()->toDateString());
});

it('generates the installment schedule from the loan snapshot', function () {
    $this->action->handle($this->loan, $this->treasurer);

    $installments = LoanInstallment::query()
        ->where('loan_id', $this->loan->id)
        ->orderBy('sequence')
        ->get();

    expect($installments)->toHaveCount(6)
        ->and($installments->pluck('sequence')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($installments->sum('principal_due'))->toBe(150000)
        ->and($installments->first()->principal_due)->toBe(25000)
        ->and($installments->first()->interest_due)->toBe(15000)
        ->and($installments->first()->due_on->toDateString())
        ->toBe(now()->addMonthsNoOverflow(1)->toDateString())
        ->and($installments->first()->group_id)->toBe($this->group->id);
});

it('reduces the group cash position by the principal', function () {
    $this->action->handle($this->loan, $this->treasurer);

    expect(app(CashPosition::class)->balance())->toBe(50000);
});

it('cannot disburse the same loan twice', function () {
    $this->action->handle($this->loan, $this->treasurer);

    expect(fn () => $this->action->handle($this->loan->fresh(), $this->treasurer))
        ->toThrow(LoanDisbursementRejected::class, 'approved');

    expect(LedgerEntry::query()->where('type', LedgerEntryType::Disbursement)->count())->toBe(1)
        ->and(LoanInstallment::count())->toBe(6);
});

it('rejects a loan that is not approved', function (LoanStatus $status) {
    $loan = loanDisbursementApprovedLoan($this->borrower, $this->borrowerUser, 50000, $status);

    $this->action->handle($loan, $this->treasurer);
})->with([
    'requested' => LoanStatus::Requested,
    'rejected' => LoanStatus::Rejected,
    'disbursed' => LoanStatus::Disbursed,
    'closed' => LoanStatus::Closed,
])->throws(LoanDisbursementRejected::class, 'approved');

it('rejects a disburser without the disburse permission', function (GroupRole $role) {
    [$user] = loanDisbursementParticipant($this->group, $role);

    $this->action->handle($this->loan, $user);
})->with([
    'admin' => GroupRole::Admin,
    'secretary' => GroupRole::Secretary,
    'member' => GroupRole::Member,
])->throws(LoanDisbursementRejected::class, 'permission');

it('rejects a disburser whose membership has exited', function () {
    [$exited] = loanDisbursementParticipant($this->group, GroupRole::Treasurer, MemberStatus::Exited);

    $this->action->handle($this->loan, $exited);
})->throws(LoanDisbursementRejected::class, 'member');

it('rejects a disburser who is not a member of the group', function () {
    $this->action->handle($this->loan, User::factory()->create());
})->throws(LoanDisbursementRejected::class);

it('does not allow the borrower to disburse their own loan', function () {
    loanDisbursementContribution($this->treasurerMember, $this->treasurer, 100000);
    $ownLoan = loanDisbursementApprovedLoan($this->treasurerMember, $this->treasurer, 100000);

    expect(fn () => $this->action->handle($ownLoan, $this->treasurer))
        ->toThrow(LoanDisbursementRejected::class, 'own loan');

    expect($ownLoan->fresh()->status)->toBe(LoanStatus::Approved)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Disbursement)->count())->toBe(0);
});

it('rejects a loan above the available limit and persists nothing', function () {
    $loan = loanDisbursementApprovedLoan($this->borrower, $this->borrowerUser, 300001);

    expect(fn () => $this->action->handle($loan, $this->treasurer))
        ->toThrow(LoanDisbursementRejected::class, 'exceeds');

    expect($loan->fresh()->status)->toBe(LoanStatus::Approved)
        ->and(LoanInstallment::count())->toBe(0)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Disbursement)->count())->toBe(0);
});

it('re-checks the limit against loans disbursed since approval', function () {
    // Savings 100000 gives a ceiling of 300000; 200000 is already outstanding.
    loanDisbursementApprovedLoan($this->borrower, $this->borrowerUser, 200000, LoanStatus::Disbursed);

    $this->action->handle($this->loan, $this->treasurer);
})->throws(LoanDisbursementRejected::class, 'exceeds');

it('rejects a disbursement that exceeds the group cash and persists nothing', function () {
    // Within the limit (300000) but above the group cash (200000).
    $loan = loanDisbursementApprovedLoan($this->borrower, $this->borrowerUser, 250000);

    expect(fn () => $this->action->handle($loan, $this->treasurer))
        ->toThrow(LoanDisbursementRejected::class, 'cash');

    expect($loan->fresh()->status)->toBe(LoanStatus::Approved)
        ->and($loan->fresh()->disbursed_on)->toBeNull()
        ->and(LoanInstallment::count())->toBe(0)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Disbursement)->count())->toBe(0);
});

it('rejects a loan that belongs to another group', function () {
    $foreignMember = Member::factory()->for(Group::factory()->create())->create();
    $foreignLoan = Loan::factory()->create([
        'member_id' => $foreignMember->id,
        'status' => LoanStatus::Approved,
    ]);

    $this->action->handle($foreignLoan, $this->treasurer);
})->throws(LoanDisbursementRejected::class);

it('locks the group row before any other disbursement query', function () {
    DB::enableQueryLog();

    $this->action->handle($this->loan, $this->treasurer);

    $queries = collect(DB::getQueryLog())
        ->pluck('query')
        ->map(fn (string $sql): string => strtolower($sql))
        ->values();

    expect($queries->first())
        ->toContain('from `groups`')
        ->toContain('for update');
});
