<?php

declare(strict_types=1);

namespace App\Actions\Loans;

use App\Enums\ApprovalDecision;
use App\Enums\GroupPermission;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\LoanDecisionRejected;
use App\Models\Group;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\Member;
use App\Models\User;
use App\Services\Loans\LoanLimit;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class DecideLoan
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly LoanLimit $loanLimit,
    ) {}

    public function handle(Loan $loan, User $approver, ApprovalDecision $decision): Loan
    {
        if ($loan->group_id !== $this->currentGroup->id()) {
            throw new LoanDecisionRejected('This loan does not belong to the current group.');
        }

        return DB::transaction(function () use ($loan, $approver, $decision): Loan {
            // Lock the loan row for the whole vote so two simultaneous votes
            // cannot both conclude that they completed the quorum. Single-process
            // tests cannot demonstrate this property; it is guaranteed by the lock.
            $locked = Loan::query()->whereKey($loan->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new LoanDecisionRejected('This loan could not be found.');
            }

            if ($locked->status !== LoanStatus::Requested) {
                throw new LoanDecisionRejected('This loan is no longer awaiting a decision.');
            }

            // Read fresh: Eloquent does not read column defaults back (decision 30).
            $group = Group::query()->findOrFail($this->currentGroup->id());
            $required = (int) $group->approvals_required;

            if ($required < 1) {
                throw new LoanDecisionRejected('This group\'s approval setting is invalid. Contact a group administrator.');
            }

            $this->assertEligible($locked, $approver, $group);

            if (LoanApproval::query()
                ->where('loan_id', $locked->id)
                ->where('approver_user_id', $approver->id)
                ->exists()) {
                throw new LoanDecisionRejected('You have already voted on this loan.');
            }

            // The limit is re-checked on every approve vote because it can fall
            // between votes. A rejection is always allowed.
            if ($decision === ApprovalDecision::Approved
                && $locked->principal > $this->loanLimit->available($locked->member)) {
                throw new LoanDecisionRejected('The loan amount exceeds the member\'s available loan limit.');
            }

            LoanApproval::create([
                'loan_id' => $locked->id,
                'approver_user_id' => $approver->id,
                'decision' => $decision,
                'decided_at' => now(),
            ]);

            if ($decision === ApprovalDecision::Rejected) {
                $locked->forceFill(['status' => LoanStatus::Rejected])->save();

                return $locked;
            }

            $approvals = LoanApproval::query()
                ->where('loan_id', $locked->id)
                ->where('decision', ApprovalDecision::Approved)
                ->count();

            if ($approvals >= $required) {
                $locked->forceFill([
                    'status' => LoanStatus::Approved,
                    'approved_at' => now(),
                ])->save();
            }

            return $locked;
        });
    }

    /**
     * Eligibility is evaluated at vote time, not request time, because
     * membership and roles change. The borrower comparison uses user id,
     * so a person holding two member records cannot vote on their own loan.
     */
    private function assertEligible(Loan $loan, User $approver, Group $group): void
    {
        $isActiveMember = Member::query()
            ->where('user_id', $approver->id)
            ->where('status', MemberStatus::Active->value)
            ->exists();

        if (! $isActiveMember) {
            throw new LoanDecisionRejected('Only active members of this group can vote on a loan.');
        }

        if ($loan->member->user_id === $approver->id) {
            throw new LoanDecisionRejected('You cannot vote on your own loan.');
        }

        // Spatie teams mode resolves roles per team id; set it explicitly so the
        // action is correct from a console command or queued job as well.
        app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
        $approver->unsetRelation('roles')->unsetRelation('permissions');

        if (! $approver->hasPermissionTo(GroupPermission::ApproveLoan->value)) {
            throw new LoanDecisionRejected('You do not have permission to decide loan requests.');
        }
    }
}
