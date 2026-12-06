<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Loans\DecideLoan;
use App\Enums\ApprovalDecision;
use App\Exceptions\LoanDecisionRejected;
use App\Http\Requests\DecideLoanRequest;
use App\Models\Loan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class DecideLoanController extends Controller
{
    public function __invoke(DecideLoanRequest $request, Loan $loan, DecideLoan $decideLoan): RedirectResponse
    {
        $decision = ApprovalDecision::from($request->validated('decision'));

        try {
            $decideLoan->handle($loan, $request->user(), $decision);
        } catch (LoanDecisionRejected $e) {
            throw ValidationException::withMessages(['decision' => $e->getMessage()]);
        }

        return redirect()->route('loans.index')->with('banner', match ($decision) {
            ApprovalDecision::Approved => 'Approval recorded.',
            ApprovalDecision::Rejected => 'Loan request rejected.',
        });
    }
}
