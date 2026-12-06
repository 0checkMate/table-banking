<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Loans\DisburseLoan;
use App\Exceptions\LoanDisbursementRejected;
use App\Models\Loan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DisburseLoanController extends Controller
{
    public function __invoke(Request $request, Loan $loan, DisburseLoan $disburseLoan): RedirectResponse
    {
        Gate::authorize('disburseLoan', Loan::class);

        try {
            $disburseLoan->handle($loan, $request->user());
        } catch (LoanDisbursementRejected $e) {
            throw ValidationException::withMessages(['disbursement' => $e->getMessage()]);
        }

        return redirect()->route('loans.index')->with('banner', 'Loan disbursed.');
    }
}
