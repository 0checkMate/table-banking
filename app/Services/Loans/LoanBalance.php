<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\RepaymentAllocation;
use Carbon\CarbonInterface;

/**
 * Single definition of what is still owed on a loan: the installment schedule
 * less the repayment allocations. Derived on every call, never stored.
 */
final class LoanBalance
{
    /**
     * @return array{
     *     installments: list<array{
     *         installment_id: int,
     *         sequence: int,
     *         due_on: CarbonInterface,
     *         principal_due: int,
     *         principal_paid: int,
     *         principal_remaining: int,
     *         interest_due: int,
     *         interest_paid: int,
     *         interest_remaining: int,
     *     }>,
     *     principal_remaining: int,
     *     interest_remaining: int,
     *     total_remaining: int,
     * }
     */
    public function for(Loan $loan): array
    {
        $installments = LoanInstallment::query()
            ->where('loan_id', $loan->id)
            ->orderBy('sequence')
            ->get();

        $paid = RepaymentAllocation::query()
            ->whereIn('loan_installment_id', $installments->pluck('id'))
            ->selectRaw('loan_installment_id, SUM(interest_paid) as interest, SUM(principal_paid) as principal')
            ->groupBy('loan_installment_id')
            ->get()
            ->keyBy('loan_installment_id');

        $rows = [];
        $principalRemaining = 0;
        $interestRemaining = 0;

        foreach ($installments as $installment) {
            $row = $paid->get($installment->id);
            $interestPaid = (int) ($row?->interest ?? 0);
            $principalPaid = (int) ($row?->principal ?? 0);

            $rows[] = [
                'installment_id' => $installment->id,
                'sequence' => $installment->sequence,
                'due_on' => $installment->due_on,
                'principal_due' => $installment->principal_due,
                'principal_paid' => $principalPaid,
                'principal_remaining' => $installment->principal_due - $principalPaid,
                'interest_due' => $installment->interest_due,
                'interest_paid' => $interestPaid,
                'interest_remaining' => $installment->interest_due - $interestPaid,
            ];

            $principalRemaining += $installment->principal_due - $principalPaid;
            $interestRemaining += $installment->interest_due - $interestPaid;
        }

        return [
            'installments' => $rows,
            'principal_remaining' => $principalRemaining,
            'interest_remaining' => $interestRemaining,
            'total_remaining' => $principalRemaining + $interestRemaining,
        ];
    }
}
