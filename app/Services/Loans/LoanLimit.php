<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\Member;
use App\Support\CurrentGroup;
use DomainException;

/**
 * Single definition of the loan limit (decision 26), shared by loan
 * request and loan approval so the two cannot drift apart.
 * Every figure is derived from the ledger and loans; none is stored.
 */
final class LoanLimit
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    /** Contributions in, net of reversing entries that point at them. */
    public function savings(Member $member): int
    {
        $this->guard($member);

        $contributed = (int) LedgerEntry::query()
            ->where('member_id', $member->id)
            ->where('type', LedgerEntryType::Contribution)
            ->where('direction', LedgerDirection::In)
            ->sum('amount');

        $reversed = (int) LedgerEntry::query()
            ->where('member_id', $member->id)
            ->where('type', LedgerEntryType::Reversal)
            ->whereIn('reverses_entry_id', LedgerEntry::query()
                ->select('id')
                ->where('member_id', $member->id)
                ->where('type', LedgerEntryType::Contribution))
            ->sum('amount');

        return $contributed - $reversed;
    }

    /**
     * Disbursed principal not yet repaid. Repayments do not exist yet, so
     * this is disbursed principal only; the repayments branch must extend it.
     */
    public function outstandingPrincipal(Member $member): int
    {
        $this->guard($member);

        return (int) Loan::query()
            ->where('member_id', $member->id)
            ->where('status', LoanStatus::Disbursed)
            ->sum('principal');
    }

    /** (multiplier x savings) minus outstanding principal, never below zero. */
    public function available(Member $member): int
    {
        $this->guard($member);

        $ceiling = $member->group->loan_limit_multiplier * $this->savings($member);

        return max(0, $ceiling - $this->outstandingPrincipal($member));
    }

    private function guard(Member $member): void
    {
        if ($member->group_id !== $this->currentGroup->id()) {
            throw new DomainException('Member does not belong to the current group.');
        }
    }
}
