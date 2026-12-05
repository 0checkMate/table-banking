<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\Loans\LoanBalance;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

final class ShowLoanController extends Controller
{
    public function __invoke(Loan $loan, LoanBalance $loanBalance): View
    {
        Gate::authorize('viewRepayments', $loan);

        $loan->load(['member:id,group_id,name,user_id', 'member.group:id,currency']);

        // Explicit values only (decisions 48 and 59): no phone number, no
        // approver identities, no reasons for borrowing reach the view.
        return view('loans.show', [
            'borrowerName' => $loan->member->name,
            'currency' => $loan->member->group->currency,
            'principal' => $loan->principal,
            'termMonths' => $loan->term_months,
            'status' => $loan->status,
            'balance' => $loanBalance->for($loan),
        ]);
    }
}
