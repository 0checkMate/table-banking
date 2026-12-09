<?php

declare(strict_types=1);

namespace App\Services\Members;

use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\Member;
use App\Services\Loans\LoanBalance;
use App\Support\CurrentGroup;
use DomainException;

/**
 * Read-only statement of one member: their ledger entries and their loans.
 *
 * Composes the single definitions of what is owed (LoanBalance) and adds no
 * money rule of its own. recorded_by is deliberately not exposed (ADR 0014).
 */
final class MemberStatement
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly LoanBalance $loanBalance,
    ) {}

    /**
     * @return array{member_name: string, currency: string, entries: list<array<string, mixed>>, loans: list<array<string, mixed>>}
     */
    public function for(Member $member): array
    {
        $groupId = $this->currentGroup->id();

        if ($groupId === null || (int) $member->group_id !== $groupId) {
            throw new DomainException('Member does not belong to the current group.');
        }

        $entries = LedgerEntry::query()
            ->where('member_id', $member->id)
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get(['id', 'type', 'direction', 'amount', 'reference', 'occurred_on'])
            ->map(fn (LedgerEntry $entry): array => [
                'type' => $entry->type,
                'direction' => $entry->direction,
                'amount' => $entry->amount,
                'reference' => $entry->reference,
                'occurred_on' => $entry->occurred_on,
            ])
            ->all();

        $loans = Loan::query()
            ->where('member_id', $member->id)
            ->orderBy('id')
            ->get()
            ->map(fn (Loan $loan): array => [
                'id' => $loan->id,
                'status' => $loan->status,
                'principal' => $loan->principal,
                'term_months' => $loan->term_months,
                'total_remaining' => $this->totalRemaining($loan),
            ])
            ->all();

        return [
            'member_name' => $member->name,
            'currency' => $member->group->currency,
            'entries' => $entries,
            'loans' => $loans,
        ];
    }

    /**
     * Null means "no schedule yet": a number would mislead (decision 82).
     */
    private function totalRemaining(Loan $loan): ?int
    {
        return match ($loan->status->value) {
            'disbursed' => $this->loanBalance->for($loan)['total_remaining'],
            'closed' => 0,
            default => null,
        };
    }
}
