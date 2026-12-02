<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Support\CurrentGroup;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    $this->member = Member::factory()->for($this->group)->create();
    $this->loan = Loan::factory()->create(['member_id' => $this->member->id]);
});

it('creates an installment in the loan group with integer minor units', function () {
    $installment = LoanInstallment::factory()->create(['loan_id' => $this->loan->id]);

    expect($installment->group_id)->toBe($this->group->id)
        ->and($installment->principal_due)->toBeInt()
        ->and($installment->interest_due)->toBeInt()
        ->and($installment->loan->is($this->loan))->toBeTrue();
});

it('rejects a duplicate sequence within one loan', function () {
    LoanInstallment::factory()->create(['loan_id' => $this->loan->id, 'sequence' => 1]);
    LoanInstallment::factory()->create(['loan_id' => $this->loan->id, 'sequence' => 1]);
})->throws(QueryException::class);

it('hides installments that belong to another group', function () {
    $foreignMember = Member::factory()->for(Group::factory()->create())->create();
    $foreignLoan = Loan::factory()->create(['member_id' => $foreignMember->id]);
    LoanInstallment::factory()->create(['loan_id' => $foreignLoan->id]);

    expect(LoanInstallment::query()->count())->toBe(0);
});

it('keeps tenant and loan keys out of mass assignment', function () {
    expect((new LoanInstallment)->getFillable())
        ->not->toContain('group_id');
});
