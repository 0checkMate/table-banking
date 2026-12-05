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
use App\Support\CurrentGroup;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

/**
 * Builds a loan with one installment and one repayment ledger entry in the
 * current group. Amount 18334 equals interest 1667 plus principal 16667.
 *
 * @return array{loan: Loan, installment: LoanInstallment, entry: LedgerEntry}
 */
function repaymentAllocationContext(Group $group): array
{
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);
    $loan = Loan::factory()->create(['member_id' => $member->id]);
    $installment = LoanInstallment::factory()->create(['loan_id' => $loan->id]);

    $entry = LedgerEntry::create([
        'member_id' => $member->id,
        'loan_id' => $loan->id,
        'type' => LedgerEntryType::Repayment,
        'direction' => LedgerDirection::In,
        'amount' => 18334,
        'reference' => 'QWE123XYZ9',
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $user->id,
    ]);

    return ['loan' => $loan, 'installment' => $installment, 'entry' => $entry];
}

function repaymentAllocationFor(array $context, array $overrides = []): RepaymentAllocation
{
    return RepaymentAllocation::create(array_merge([
        'ledger_entry_id' => $context['entry']->id,
        'loan_installment_id' => $context['installment']->id,
        'interest_paid' => 1667,
        'principal_paid' => 16667,
    ], $overrides));
}

it('stores an allocation with integer amounts in the current group', function () {
    $allocation = repaymentAllocationFor(repaymentAllocationContext($this->group))->fresh();

    expect($allocation->interest_paid)->toBe(1667)
        ->and($allocation->principal_paid)->toBe(16667)
        ->and($allocation->group_id)->toBe($this->group->id);
});

it('resolves its ledger entry and installment', function () {
    $context = repaymentAllocationContext($this->group);
    $allocation = repaymentAllocationFor($context);

    expect($allocation->ledgerEntry->is($context['entry']))->toBeTrue()
        ->and($allocation->installment->is($context['installment']))->toBeTrue();
});

it('rejects a second allocation of the same entry to the same installment', function () {
    $context = repaymentAllocationContext($this->group);
    repaymentAllocationFor($context);

    expect(fn () => repaymentAllocationFor($context))
        ->toThrow(UniqueConstraintViolationException::class, 'repayment_allocations_entry_installment_unique');
});

it('allows one entry to be allocated across several installments', function () {
    $context = repaymentAllocationContext($this->group);
    $second = LoanInstallment::factory()->create(['loan_id' => $context['loan']->id, 'sequence' => 2]);

    repaymentAllocationFor($context);
    repaymentAllocationFor($context, ['loan_installment_id' => $second->id]);

    expect(RepaymentAllocation::count())->toBe(2);
});

it('restricts deleting an installment that has allocations', function () {
    $context = repaymentAllocationContext($this->group);
    repaymentAllocationFor($context);

    expect(fn () => DB::table('loan_installments')->where('id', $context['installment']->id)->delete())
        ->toThrow(QueryException::class, 'repayment_allocations_loan_installment_id_foreign');
});

it('restricts deleting a ledger entry that has allocations', function () {
    $context = repaymentAllocationContext($this->group);
    repaymentAllocationFor($context);

    expect(fn () => DB::table('ledger_entries')->where('id', $context['entry']->id)->delete())
        ->toThrow(QueryException::class, 'repayment_allocations_ledger_entry_id_foreign');
});

it('cannot be updated', function () {
    $allocation = repaymentAllocationFor(repaymentAllocationContext($this->group));

    expect(fn () => $allocation->update(['principal_paid' => 1]))
        ->toThrow(LogicException::class, 'append-only');
});

it('cannot be deleted', function () {
    $allocation = repaymentAllocationFor(repaymentAllocationContext($this->group));

    expect(fn () => $allocation->delete())
        ->toThrow(LogicException::class, 'append-only');
});

it('is invisible outside its group', function () {
    repaymentAllocationFor(repaymentAllocationContext($this->group));

    app(CurrentGroup::class)->set(Group::factory()->create());
    expect(RepaymentAllocation::count())->toBe(0);

    app(CurrentGroup::class)->set($this->group);
    expect(RepaymentAllocation::count())->toBe(1);
});

it('cannot be created without a current group', function () {
    $context = repaymentAllocationContext($this->group);
    app(CurrentGroup::class)->forget();

    expect(fn () => repaymentAllocationFor($context))->toThrow(LogicException::class);
});
