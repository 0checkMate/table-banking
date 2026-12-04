<?php

declare(strict_types=1);

namespace App\Actions\Loans;

use App\Enums\GroupPermission;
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
use App\Services\Loans\LoanLimit;
use App\Services\Loans\LoanScheduleCalculator;
use App\Support\CurrentGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class DisburseLoan
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly LoanLimit $loanLimit,
        private readonly CashPosition $cashPosition,
        private readonly LoanScheduleCalculator $calculator,
    ) {}

    public function handle(Loan $loan, User $disburser): Loan
    {
        if ($loan->group_id !== $this->currentGroup->id()) {
            throw new LoanDisbursementRejected('This loan does not belong to the current group.');
        }

        return DB::transaction(function () use ($loan, $disburser): Loan {
            // Serialise all disbursements within one group. The cash and limit
            // checks below read group-wide figures, so the row lock on the loan
            // alone cannot stop two different loans from both passing them.
            // Lock order is always group first, then loan, to rule out deadlocks.
            // This must stay the first statement: under REPEATABLE READ the
            // snapshot is taken at the first non-locking read, and it has to be
            // taken after the lock is held so the checks see committed data.
            Group::query()->whereKey($this->currentGroup->id())->lockForUpdate()->firstOrFail();
            // Lock the loan row so two simultaneous disbursements cannot both
            // pass the status check. Single-process tests cannot demonstrate
            // this property; it is guaranteed by the lock.
            $locked = Loan::query()->whereKey($loan->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new LoanDisbursementRejected('This loan could not be found.');
            }

            if ($locked->status !== LoanStatus::Approved) {
                throw new LoanDisbursementRejected('Only an approved loan can be disbursed.');
            }

            $this->assertEligible($locked, $disburser);

            // The limit is re-checked here because other loans may have been
            // disbursed since approval. This loan is still approved, so its own
            // principal is not yet counted as outstanding.
            if ($locked->principal > $this->loanLimit->available($locked->member)) {
                throw new LoanDisbursementRejected('The loan amount exceeds the member\'s available loan limit.');
            }

            if ($locked->principal > $this->cashPosition->balance()) {
                throw new LoanDisbursementRejected('The group does not have enough cash to disburse this loan.');
            }

            $today = CarbonImmutable::today();

            LedgerEntry::create([
                'member_id' => $locked->member_id,
                'loan_id' => $locked->id,
                'type' => LedgerEntryType::Disbursement,
                'direction' => LedgerDirection::Out,
                'amount' => $locked->principal,
                'reference' => null,
                'occurred_on' => $today->toDateString(),
                'recorded_by' => $disburser->id,
            ]);

            $schedule = $this->calculator->calculate(
                $locked->principal,
                $locked->interest_rate_bps,
                $locked->term_months,
                $locked->interest_method,
                $today,
            );

            foreach ($schedule as $installment) {
                LoanInstallment::create([
                    'loan_id' => $locked->id,
                    'sequence' => $installment->number,
                    'due_on' => $installment->dueDate->toDateString(),
                    'principal_due' => $installment->principal,
                    'interest_due' => $installment->interest,
                ]);
            }

            // Status changes in the same transaction as the ledger write, so the
            // loan table and the ledger cannot disagree (decision 29).
            $locked->forceFill([
                'status' => LoanStatus::Disbursed,
                'disbursed_on' => $today->toDateString(),
            ])->save();

            return $locked;
        });
    }

    /**
     * Active member, not the borrower (compared by user id), holding
     * loans.disburse in this group.
     */
    private function assertEligible(Loan $loan, User $disburser): void
    {
        $isActiveMember = Member::query()
            ->where('user_id', $disburser->id)
            ->where('status', MemberStatus::Active->value)
            ->exists();

        if (! $isActiveMember) {
            throw new LoanDisbursementRejected('Only active members of this group can disburse a loan.');
        }

        if ($loan->member->user_id === $disburser->id) {
            throw new LoanDisbursementRejected('You cannot disburse your own loan.');
        }

        // Spatie teams mode resolves roles per team id; set it explicitly so the
        // action is correct from a console command or queued job as well.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->currentGroup->id());
        $disburser->unsetRelation('roles')->unsetRelation('permissions');

        if (! $disburser->hasPermissionTo(GroupPermission::DisburseLoan->value)) {
            throw new LoanDisbursementRejected('You do not have permission to disburse loans.');
        }
    }
}
