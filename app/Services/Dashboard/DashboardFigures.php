<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Services\Ledger\CashPosition;
use App\Services\Loans\LoanBalance;
use App\Services\Loans\LoanLimit;
use App\Support\CurrentGroup;

/**
 * Figures shown on the dashboard (decision 80). Every number comes from an
 * existing single definition; nothing is reimplemented or stored. Group-wide
 * figures are gated by ability, never by role name.
 */
final class DashboardFigures
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly LoanLimit $loanLimit,
        private readonly CashPosition $cashPosition,
        private readonly LoanBalance $loanBalance,
    ) {}

    /**
     * @return array{
     *     currency: string,
     *     member_id: int,
     *     savings: int,
     *     available_limit: int,
     *     loans: list<array{id: int, principal: int, term_months: int, total_remaining: int}>,
     *     cash_position: int|null,
     *     awaiting_decision: int|null,
     *     awaiting_disbursement: int|null,
     * }|null
     */
    public function for(User $user): ?array
    {
        if ($this->currentGroup->id() === null) {
            return null;
        }

        $member = Member::query()
            ->where('user_id', $user->id)
            ->where('status', MemberStatus::Active)
            ->first();

        if ($member === null) {
            return null;
        }

        $loans = [];

        foreach (Loan::query()
            ->where('member_id', $member->id)
            ->where('status', LoanStatus::Disbursed)
            ->orderBy('id')
            ->get(['id', 'principal', 'term_months']) as $loan) {
            $loans[] = [
                'id' => $loan->id,
                'principal' => $loan->principal,
                'term_months' => $loan->term_months,
                'total_remaining' => $this->loanBalance->for($loan)['total_remaining'],
            ];
        }

        return [
            'currency' => $member->group->currency,
            'member_id' => $member->id,
            'savings' => $this->loanLimit->savings($member),
            'available_limit' => $this->loanLimit->available($member),
            'loans' => $loans,
            'cash_position' => $user->can('viewCashPosition', LedgerEntry::class)
                ? $this->cashPosition->balance()
                : null,
            'awaiting_decision' => $user->can('decideLoan', Loan::class)
                ? $this->countByStatus(LoanStatus::Requested)
                : null,
            'awaiting_disbursement' => $user->can('disburseLoan', Loan::class)
                ? $this->countByStatus(LoanStatus::Approved)
                : null,
        ];
    }

    private function countByStatus(LoanStatus $status): int
    {
        return Loan::query()->where('status', $status)->count();
    }
}
