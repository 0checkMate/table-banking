<?php

declare(strict_types=1);

use App\Actions\Loans\RecordRepayment;
use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\RepaymentRejected;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\RepaymentAllocation;
use App\Models\User;
use App\Services\Ledger\CashPosition;
use App\Services\Loans\LoanLimit;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    [$this->treasurer, $this->treasurerMember] = repaymentActionParticipant($this->group, GroupRole::Treasurer);
    [$this->borrowerUser, $this->borrower] = repaymentActionParticipant($this->group, GroupRole::Member);

    // Three installments of 10000 principal and 1000 interest: 33000 owed in total.
    $this->loan = repaymentActionLoan($this->borrower, $this->borrowerUser);
    $this->action = app(RecordRepayment::class);
});

/**
 * @return array{0: User, 1: Member}
 */
function repaymentActionParticipant(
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

function repaymentActionLoan(
    Member $member,
    User $requester,
    LoanStatus $status = LoanStatus::Disbursed,
): Loan {
    $loan = Loan::factory()->create([
        'member_id' => $member->id,
        'principal' => 30000,
        'term_months' => 3,
        'status' => $status,
        'requested_by' => $requester->id,
    ]);

    foreach ([1, 2, 3] as $sequence) {
        LoanInstallment::factory()->create([
            'loan_id' => $loan->id,
            'sequence' => $sequence,
            'principal_due' => 10000,
            'interest_due' => 1000,
        ]);
    }

    return $loan;
}

/**
 * @return array<int, array{0: int, 1: int}> installment sequence => [interest, principal]
 */
function repaymentActionPaid(): array
{
    return RepaymentAllocation::query()
        ->with('installment')
        ->get()
        ->groupBy(fn (RepaymentAllocation $a): int => $a->installment->sequence)
        ->map(fn ($group): array => [$group->sum('interest_paid'), $group->sum('principal_paid')])
        ->all();
}

function repaymentActionCount(): int
{
    return LedgerEntry::query()->where('type', LedgerEntryType::Repayment)->count();
}

it('records one incoming repayment entry for the payment received', function () {
    $entry = $this->action->handle($this->loan, 5000, now(), $this->treasurer, 'QWE123XYZ9');

    $fresh = $entry->fresh();

    expect($fresh->type)->toBe(LedgerEntryType::Repayment)
        ->and($fresh->direction)->toBe(LedgerDirection::In)
        ->and($fresh->amount)->toBe(5000)
        ->and($fresh->loan_id)->toBe($this->loan->id)
        ->and($fresh->member_id)->toBe($this->borrower->id)
        ->and($fresh->recorded_by)->toBe($this->treasurer->id)
        ->and($fresh->reference)->toBe('QWE123XYZ9')
        ->and($fresh->group_id)->toBe($this->group->id)
        ->and(repaymentActionCount())->toBe(1);
});

it('applies interest first, then principal, to the oldest installment', function () {
    $this->action->handle($this->loan, 5000, now(), $this->treasurer, null);

    expect(repaymentActionPaid())->toBe([1 => [1000, 4000]]);
});

it('spills into the next installment once the oldest is settled', function () {
    $this->action->handle($this->loan, 15000, now(), $this->treasurer, null);

    expect(repaymentActionPaid())->toBe([1 => [1000, 10000], 2 => [1000, 3000]])
        ->and(repaymentActionCount())->toBe(1);
});

it('continues at the oldest unpaid portion on a later payment', function () {
    $this->action->handle($this->loan, 5000, now(), $this->treasurer, null);
    $this->action->handle($this->loan, 5000, now(), $this->treasurer, null);

    expect(repaymentActionPaid())->toBe([1 => [1000, 9000]]);
});

it('keeps the loan disbursed while an amount is still owed', function () {
    $this->action->handle($this->loan, 32999, now(), $this->treasurer, null);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Disbursed);
});

it('closes the loan when nothing remains owed', function () {
    $this->action->handle($this->loan, 33000, now(), $this->treasurer, null);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Closed)
        ->and((int) RepaymentAllocation::query()->sum('principal_paid'))->toBe(30000)
        ->and((int) RepaymentAllocation::query()->sum('interest_paid'))->toBe(3000);
});

it('closes the loan when the final payment settles the balance', function () {
    $this->action->handle($this->loan, 20000, now(), $this->treasurer, null);
    $this->action->handle($this->loan, 13000, now(), $this->treasurer, null);

    expect($this->loan->fresh()->status)->toBe(LoanStatus::Closed);
});

it('rejects a payment above the total still owed and persists nothing', function () {
    expect(fn () => $this->action->handle($this->loan, 33001, now(), $this->treasurer, null))
        ->toThrow(RepaymentRejected::class, 'exceeds');

    expect(repaymentActionCount())->toBe(0)
        ->and(RepaymentAllocation::count())->toBe(0)
        ->and($this->loan->fresh()->status)->toBe(LoanStatus::Disbursed);
});

it('measures the overpayment against what earlier payments left owed', function () {
    $this->action->handle($this->loan, 30000, now(), $this->treasurer, null);

    $this->action->handle($this->loan, 3001, now(), $this->treasurer, null);
})->throws(RepaymentRejected::class, 'exceeds');

it('rejects a non-positive amount', function (int $amount) {
    $this->action->handle($this->loan, $amount, now(), $this->treasurer, null);
})->with([
    'zero' => 0,
    'negative' => -100,
])->throws(RepaymentRejected::class, 'positive');

it('rejects a loan that is not disbursed', function (LoanStatus $status) {
    $loan = repaymentActionLoan($this->borrower, $this->borrowerUser, $status);

    $this->action->handle($loan, 1000, now(), $this->treasurer, null);
})->with([
    'requested' => LoanStatus::Requested,
    'approved' => LoanStatus::Approved,
    'rejected' => LoanStatus::Rejected,
    'closed' => LoanStatus::Closed,
])->throws(RepaymentRejected::class, 'disbursed');

it('rejects a recorder without the repayment permission', function (GroupRole $role) {
    [$user] = repaymentActionParticipant($this->group, $role);

    $this->action->handle($this->loan, 1000, now(), $user, null);
})->with([
    'secretary' => GroupRole::Secretary,
    'member' => GroupRole::Member,
])->throws(RepaymentRejected::class, 'permission');

it('accepts an admin as recorder', function () {
    [$admin] = repaymentActionParticipant($this->group, GroupRole::Admin);

    $this->action->handle($this->loan, 1000, now(), $admin, null);

    expect(repaymentActionCount())->toBe(1);
});

it('rejects a recorder whose membership has exited', function () {
    [$exited] = repaymentActionParticipant($this->group, GroupRole::Treasurer, MemberStatus::Exited);

    $this->action->handle($this->loan, 1000, now(), $exited, null);
})->throws(RepaymentRejected::class, 'member');

it('rejects a recorder who is not a member of the group', function () {
    $this->action->handle($this->loan, 1000, now(), User::factory()->create(), null);
})->throws(RepaymentRejected::class);

it('does not allow the borrower to record their own repayment', function () {
    $ownLoan = repaymentActionLoan($this->treasurerMember, $this->treasurer);

    expect(fn () => $this->action->handle($ownLoan, 1000, now(), $this->treasurer, null))
        ->toThrow(RepaymentRejected::class, 'own loan');

    expect(repaymentActionCount())->toBe(0);
});

it('rejects a duplicate repayment reference', function () {
    $this->action->handle($this->loan, 1000, now(), $this->treasurer, 'QWE123XYZ9');

    expect(fn () => $this->action->handle($this->loan, 1000, now(), $this->treasurer, 'QWE123XYZ9'))
        ->toThrow(RepaymentRejected::class, 'reference');

    expect(repaymentActionCount())->toBe(1);
});

it('allows several repayments without a reference', function () {
    $this->action->handle($this->loan, 1000, now(), $this->treasurer, null);
    $this->action->handle($this->loan, 1000, now(), $this->treasurer, null);

    expect(repaymentActionCount())->toBe(2);
});

it('rejects a loan that belongs to another group', function () {
    $foreignMember = Member::factory()->for(Group::factory()->create())->create();
    $foreignLoan = Loan::factory()->create([
        'member_id' => $foreignMember->id,
        'status' => LoanStatus::Disbursed,
    ]);

    $this->action->handle($foreignLoan, 1000, now(), $this->treasurer, null);
})->throws(RepaymentRejected::class);

it('increases the group cash position by the amount received', function () {
    $this->action->handle($this->loan, 5000, now(), $this->treasurer, null);

    expect(app(CashPosition::class)->balance())->toBe(5000);
});

it('reduces outstanding principal by the principal repaid only', function () {
    $this->action->handle($this->loan, 5000, now(), $this->treasurer, null);

    // 30000 disbursed, less 4000 principal (the other 1000 of the payment was interest).
    expect(app(LoanLimit::class)->outstandingPrincipal($this->borrower))->toBe(26000);
});

it('removes a closed loan from outstanding principal', function () {
    $this->action->handle($this->loan, 33000, now(), $this->treasurer, null);

    expect(app(LoanLimit::class)->outstandingPrincipal($this->borrower))->toBe(0);
});
