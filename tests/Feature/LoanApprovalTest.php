<?php

use App\Enums\ApprovalDecision;
use App\Models\Group;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    $this->member = Member::factory()->for($this->group)->create();
});

it('records an approver decision against a loan', function () {
    $loan = Loan::factory()->create(['member_id' => $this->member->id]);
    $approver = User::factory()->create();

    $approval = LoanApproval::factory()->create([
        'loan_id' => $loan->id,
        'approver_user_id' => $approver->id,
        'decision' => ApprovalDecision::Approved,
    ]);

    expect($approval->loan->is($loan))->toBeTrue()
        ->and($approval->approver->is($approver))->toBeTrue()
        ->and($approval->decision)->toBe(ApprovalDecision::Approved)
        ->and($approval->group_id)->toBe($this->group->id);
});

it('rejects a second vote by the same approver on the same loan', function () {
    $loan = Loan::factory()->create(['member_id' => $this->member->id]);
    $approver = User::factory()->create();

    LoanApproval::factory()->create([
        'loan_id' => $loan->id,
        'approver_user_id' => $approver->id,
    ]);

    LoanApproval::factory()->create([
        'loan_id' => $loan->id,
        'approver_user_id' => $approver->id,
    ]);
})->throws(QueryException::class, 'loan_approvals_loan_id_approver_user_id_unique');

it('allows different approvers to vote on the same loan', function () {
    $loan = Loan::factory()->create(['member_id' => $this->member->id]);

    LoanApproval::factory()->count(2)->create(['loan_id' => $loan->id]);

    expect(LoanApproval::count())->toBe(2);
});
