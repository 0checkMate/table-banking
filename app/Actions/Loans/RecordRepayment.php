<?php

declare(strict_types=1);

namespace App\Actions\Loans;

use App\Enums\GroupPermission;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\RepaymentRejected;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\Member;
use App\Models\RepaymentAllocation;
use App\Models\User;
use App\Services\Loans\LoanBalance;
use App\Support\CurrentGroup;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class RecordRepayment
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly LoanBalance $loanBalance,
    ) {}

    /**
     * Records one incoming ledger entry for the payment received and allocates
     * it to installments, oldest first, interest before principal (see the
     * repayment allocation decision). Closes the loan when nothing remains owed.
     */
    public function handle(
        Loan $loan,
        int $amount,
        CarbonInterface $occurredOn,
        User $recorder,
        ?string $reference,
    ): LedgerEntry {
        if ($amount <= 0) {
            throw new RepaymentRejected('The repayment amount must be positive.');
        }

        if ($loan->group_id !== $this->currentGroup->id()) {
            throw new RepaymentRejected('This loan does not belong to the current group.');
        }

        return DB::transaction(function () use ($loan, $amount, $occurredOn, $recorder, $reference): LedgerEntry {
            // Serialises concurrent repayments on the same loan, so two payments
            // cannot both allocate against the same unpaid balance.
            $locked = Loan::query()->whereKey($loan->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new RepaymentRejected('This loan could not be found.');
            }

            if ($locked->status !== LoanStatus::Disbursed) {
                throw new RepaymentRejected('Only a disbursed loan can receive repayments.');
            }

            $this->assertEligible($locked, $recorder);

            if ($reference !== null && $reference !== ''
                && LedgerEntry::query()
                    ->where('type', LedgerEntryType::Repayment)
                    ->where('reference', $reference)
                    ->exists()) {
                throw new RepaymentRejected('This reference has already been used for a repayment.');
            }

            $balance = $this->loanBalance->for($locked);
            $totalOwed = $balance['total_remaining'];

            if ($amount > $totalOwed) {
                throw new RepaymentRejected('The payment exceeds the amount still owed on this loan.');
            }

            $entry = LedgerEntry::create([
                'member_id' => $locked->member_id,
                'loan_id' => $locked->id,
                'type' => LedgerEntryType::Repayment,
                'direction' => LedgerDirection::In,
                'amount' => $amount,
                'reference' => $reference === '' ? null : $reference,
                'occurred_on' => $occurredOn->toDateString(),
                'recorded_by' => $recorder->id,
            ]);

            $unallocated = $amount;

            foreach ($balance['installments'] as $row) {
                if ($unallocated === 0) {
                    break;
                }

                $interest = min($unallocated, $row['interest_remaining']);
                $unallocated -= $interest;

                $principal = min($unallocated, $row['principal_remaining']);
                $unallocated -= $principal;

                if ($interest + $principal > 0) {
                    RepaymentAllocation::create([
                        'ledger_entry_id' => $entry->id,
                        'loan_installment_id' => $row['installment_id'],
                        'interest_paid' => $interest,
                        'principal_paid' => $principal,
                    ]);
                }
            }

            if ($amount === $totalOwed) {
                $locked->forceFill(['status' => LoanStatus::Closed])->save();
            }

            return $entry;
        });
    }

    /**
     * Active member, not the borrower (compared by user id), holding
     * loans.record_repayment in this group.
     */
    private function assertEligible(Loan $loan, User $recorder): void
    {
        $isActiveMember = Member::query()
            ->where('user_id', $recorder->id)
            ->where('status', MemberStatus::Active->value)
            ->exists();

        if (! $isActiveMember) {
            throw new RepaymentRejected('Only active members of this group can record a repayment.');
        }

        if ($loan->member->user_id === $recorder->id) {
            throw new RepaymentRejected('You cannot record a repayment on your own loan.');
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->currentGroup->id());
        $recorder->unsetRelation('roles')->unsetRelation('permissions');

        if (! $recorder->hasPermissionTo(GroupPermission::RecordRepayment->value)) {
            throw new RepaymentRejected('You do not have permission to record repayments.');
        }
    }
}
