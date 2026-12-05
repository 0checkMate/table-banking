<?php

declare(strict_types=1);

use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\RepaymentAllocation;
use App\Models\User;
use App\Services\Loans\LoanLimit;
use App\Support\CurrentGroup;

beforeEach(function () {
    $this->group = Group::factory()->create(['loan_limit_multiplier' => 3]);
    app(CurrentGroup::class)->set($this->group);
    $this->member = Member::factory()->for($this->group)->create();
    $this->recorder = User::factory()->create();
    $this->limit = app(LoanLimit::class);
});

function loanLimitEntry(
    Member $member,
    User $recorder,
    LedgerEntryType $type,
    LedgerDirection $direction,
    int $amount,
    ?int $reverses = null,
): LedgerEntry {
    return LedgerEntry::create([
        'member_id' => $member->id,
        'type' => $type,
        'direction' => $direction,
        'amount' => $amount,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $recorder->id,
        'reverses_entry_id' => $reverses,
    ]);
}

function loanLimitContribution(Member $member, User $recorder, int $amount): LedgerEntry
{
    return loanLimitEntry($member, $recorder, LedgerEntryType::Contribution, LedgerDirection::In, $amount);
}

function loanLimitDisbursedLoan(Member $member, int $principal, LoanStatus $status = LoanStatus::Disbursed): Loan
{
    return Loan::factory()->create([
        'member_id' => $member->id,
        'principal' => $principal,
        'status' => $status,
    ]);
}

it('sums only the member\'s own contributions as savings', function () {
    $other = Member::factory()->for($this->group)->create();

    loanLimitContribution($this->member, $this->recorder, 50000);
    loanLimitContribution($this->member, $this->recorder, 30000);
    loanLimitContribution($other, $this->recorder, 99999);

    expect($this->limit->savings($this->member))->toBe(80000);
});

it('nets reversed contributions out of savings', function () {
    loanLimitContribution($this->member, $this->recorder, 50000);
    $mistaken = loanLimitContribution($this->member, $this->recorder, 30000);

    loanLimitEntry(
        $this->member,
        $this->recorder,
        LedgerEntryType::Reversal,
        LedgerDirection::Out,
        30000,
        $mistaken->id,
    );

    expect($this->limit->savings($this->member))->toBe(50000);
});

it('does not count non-contribution inflows as savings', function () {
    loanLimitContribution($this->member, $this->recorder, 50000);
    loanLimitEntry($this->member, $this->recorder, LedgerEntryType::Repayment, LedgerDirection::In, 99999);

    expect($this->limit->savings($this->member))->toBe(50000);
});

it('reports zero savings for a member with no ledger entries', function () {
    expect($this->limit->savings($this->member))->toBe(0);
});

it('counts only disbursed loans as outstanding principal', function () {
    loanLimitDisbursedLoan($this->member, 100000);
    loanLimitDisbursedLoan($this->member, 40000);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(140000);
});

it('excludes loans that are not disbursed from outstanding principal', function (LoanStatus $status) {
    loanLimitDisbursedLoan($this->member, 100000, $status);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(0);
})->with([
    'requested' => LoanStatus::Requested,
    'approved' => LoanStatus::Approved,
    'rejected' => LoanStatus::Rejected,
    'closed' => LoanStatus::Closed,
]);

it('excludes another member\'s loans from outstanding principal', function () {
    $other = Member::factory()->for($this->group)->create();
    loanLimitDisbursedLoan($other, 100000);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(0);
});

it('computes available as the multiplier times savings less outstanding principal', function () {
    loanLimitContribution($this->member, $this->recorder, 100000);
    loanLimitDisbursedLoan($this->member, 100000);

    expect($this->limit->available($this->member))->toBe(200000);
});

it('uses the multiplier configured on the member\'s group', function () {
    $this->group->update(['loan_limit_multiplier' => 2]);
    loanLimitContribution($this->member, $this->recorder, 100000);

    expect($this->limit->available($this->member->fresh()))->toBe(200000);
});

it('never reports a negative available amount', function () {
    loanLimitContribution($this->member, $this->recorder, 10000);
    loanLimitDisbursedLoan($this->member, 100000);

    expect($this->limit->available($this->member))->toBe(0);
});

it('rejects a member outside the current group', function () {
    $foreign = Member::factory()->for(Group::factory()->create())->create();

    $this->limit->available($foreign);
})->throws(DomainException::class);

function loanLimitRepayment(
    Loan $loan,
    User $recorder,
    int $principalPaid,
    int $interestPaid = 0,
    int $sequence = 1,
): RepaymentAllocation {
    $installment = LoanInstallment::factory()->create([
        'loan_id' => $loan->id,
        'sequence' => $sequence,
    ]);

    $entry = LedgerEntry::create([
        'member_id' => $loan->member_id,
        'loan_id' => $loan->id,
        'type' => LedgerEntryType::Repayment,
        'direction' => LedgerDirection::In,
        'amount' => $principalPaid + $interestPaid,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $recorder->id,
    ]);

    return RepaymentAllocation::create([
        'ledger_entry_id' => $entry->id,
        'loan_installment_id' => $installment->id,
        'interest_paid' => $interestPaid,
        'principal_paid' => $principalPaid,
    ]);
}

it('subtracts principal repaid from outstanding principal', function () {
    $loan = loanLimitDisbursedLoan($this->member, 100000);
    loanLimitRepayment($loan, $this->recorder, 40000);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(60000);
});

it('sums principal repaid across several installments', function () {
    $loan = loanLimitDisbursedLoan($this->member, 100000);
    loanLimitRepayment($loan, $this->recorder, 20000, 0, 1);
    loanLimitRepayment($loan, $this->recorder, 25000, 0, 2);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(55000);
});

it('does not reduce outstanding principal by interest paid', function () {
    $loan = loanLimitDisbursedLoan($this->member, 100000);
    loanLimitRepayment($loan, $this->recorder, 0, 5000);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(100000);
});

it('ignores repayments made on another member\'s loan', function () {
    $other = Member::factory()->for($this->group)->create();
    $otherLoan = loanLimitDisbursedLoan($other, 100000);
    loanLimitRepayment($otherLoan, $this->recorder, 100000);

    loanLimitDisbursedLoan($this->member, 70000);

    expect($this->limit->outstandingPrincipal($this->member))->toBe(70000);
});

it('restores available limit as principal is repaid', function () {
    loanLimitContribution($this->member, $this->recorder, 100000);
    $loan = loanLimitDisbursedLoan($this->member, 100000);
    loanLimitRepayment($loan, $this->recorder, 40000);

    // Ceiling 3 x 100000 = 300000, outstanding 60000.
    expect($this->limit->available($this->member))->toBe(240000);
});
