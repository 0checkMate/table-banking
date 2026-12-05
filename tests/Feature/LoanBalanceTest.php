<?php

declare(strict_types=1);

use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\RepaymentAllocation;
use App\Models\User;
use App\Services\Loans\LoanBalance;
use App\Support\CurrentGroup;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

function loanBalanceLoan(Group $group): Loan
{
    $member = Member::factory()->for($group)->create();

    return Loan::factory()->create(['member_id' => $member->id]);
}

function loanBalanceInstallment(Loan $loan, int $sequence, int $principal, int $interest): LoanInstallment
{
    return LoanInstallment::factory()->create([
        'loan_id' => $loan->id,
        'sequence' => $sequence,
        'principal_due' => $principal,
        'interest_due' => $interest,
    ]);
}

/**
 * @param  list<array{0: LoanInstallment, 1: int, 2: int}>  $parts  [installment, interest, principal]
 */
function loanBalancePayment(Loan $loan, array $parts): void
{
    $amount = array_sum(array_map(fn (array $p): int => $p[1] + $p[2], $parts));

    $entry = LedgerEntry::create([
        'member_id' => $loan->member_id,
        'loan_id' => $loan->id,
        'type' => LedgerEntryType::Repayment,
        'direction' => LedgerDirection::In,
        'amount' => $amount,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => User::factory()->create()->id,
    ]);

    foreach ($parts as [$installment, $interest, $principal]) {
        RepaymentAllocation::create([
            'ledger_entry_id' => $entry->id,
            'loan_installment_id' => $installment->id,
            'interest_paid' => $interest,
            'principal_paid' => $principal,
        ]);
    }
}

it('shows the full schedule as remaining when nothing has been paid', function () {
    $loan = loanBalanceLoan($this->group);
    loanBalanceInstallment($loan, 1, 500, 100);
    loanBalanceInstallment($loan, 2, 500, 100);

    $balance = app(LoanBalance::class)->for($loan);

    expect($balance['installments'])->toHaveCount(2)
        ->and($balance['installments'][0])->toMatchArray([
            'sequence' => 1,
            'principal_due' => 500,
            'principal_paid' => 0,
            'principal_remaining' => 500,
            'interest_due' => 100,
            'interest_paid' => 0,
            'interest_remaining' => 100,
        ])
        ->and($balance['principal_remaining'])->toBe(1000)
        ->and($balance['interest_remaining'])->toBe(200)
        ->and($balance['total_remaining'])->toBe(1200);
});

it('reflects a partial payment on the oldest installment', function () {
    $loan = loanBalanceLoan($this->group);
    $first = loanBalanceInstallment($loan, 1, 500, 100);
    loanBalanceInstallment($loan, 2, 500, 100);

    loanBalancePayment($loan, [[$first, 100, 50]]);

    $balance = app(LoanBalance::class)->for($loan);

    expect($balance['installments'][0])->toMatchArray([
        'interest_paid' => 100,
        'interest_remaining' => 0,
        'principal_paid' => 50,
        'principal_remaining' => 450,
    ])
        ->and($balance['installments'][1]['principal_remaining'])->toBe(500)
        ->and($balance['installments'][1]['interest_remaining'])->toBe(100)
        ->and($balance['total_remaining'])->toBe(1050);
});

it('sums allocations from several payments on one installment', function () {
    $loan = loanBalanceLoan($this->group);
    $first = loanBalanceInstallment($loan, 1, 500, 100);

    loanBalancePayment($loan, [[$first, 60, 0]]);
    loanBalancePayment($loan, [[$first, 40, 100]]);

    $balance = app(LoanBalance::class)->for($loan);

    expect($balance['installments'][0])->toMatchArray([
        'interest_paid' => 100,
        'principal_paid' => 100,
        'interest_remaining' => 0,
        'principal_remaining' => 400,
    ])
        ->and($balance['total_remaining'])->toBe(400);
});

it('reports nothing remaining on a fully repaid loan', function () {
    $loan = loanBalanceLoan($this->group);
    $first = loanBalanceInstallment($loan, 1, 500, 100);
    $second = loanBalanceInstallment($loan, 2, 500, 100);

    loanBalancePayment($loan, [[$first, 100, 500], [$second, 100, 500]]);

    $balance = app(LoanBalance::class)->for($loan);

    expect($balance['principal_remaining'])->toBe(0)
        ->and($balance['interest_remaining'])->toBe(0)
        ->and($balance['total_remaining'])->toBe(0)
        ->and($balance['installments'][1]['principal_remaining'])->toBe(0);
});

it('returns an empty schedule and zero totals for a loan with no installments', function () {
    $loan = loanBalanceLoan($this->group);

    $balance = app(LoanBalance::class)->for($loan);

    expect($balance['installments'])->toBe([])
        ->and($balance['principal_remaining'])->toBe(0)
        ->and($balance['interest_remaining'])->toBe(0)
        ->and($balance['total_remaining'])->toBe(0);
});

it('orders installments by sequence regardless of insertion order', function () {
    $loan = loanBalanceLoan($this->group);
    loanBalanceInstallment($loan, 2, 500, 100);
    loanBalanceInstallment($loan, 1, 500, 100);

    $balance = app(LoanBalance::class)->for($loan);

    expect(array_column($balance['installments'], 'sequence'))->toBe([1, 2]);
});

it('ignores allocations that belong to another loan', function () {
    $loan = loanBalanceLoan($this->group);
    loanBalanceInstallment($loan, 1, 500, 100);

    $other = loanBalanceLoan($this->group);
    $otherInstallment = loanBalanceInstallment($other, 1, 500, 100);
    loanBalancePayment($other, [[$otherInstallment, 100, 500]]);

    $balance = app(LoanBalance::class)->for($loan);

    expect($balance['total_remaining'])->toBe(600)
        ->and($balance['installments'][0]['interest_paid'])->toBe(0);
});
