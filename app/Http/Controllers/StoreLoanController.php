<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Loans\RequestLoan;
use App\Enums\MemberStatus;
use App\Exceptions\LoanRequestRejected;
use App\Http\Requests\StoreLoanRequest;
use App\Models\Member;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class StoreLoanController extends Controller
{
    public function __invoke(StoreLoanRequest $request, RequestLoan $requestLoan): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $borrower = Member::query()
            ->where('user_id', $user->id)
            ->where('status', MemberStatus::Active->value)
            ->first();

        abort_if($borrower === null, 403);

        try {
            $requestLoan->handle(
                $borrower,
                Money::fromDecimalString($validated['principal'])->minorUnits,
                (int) $validated['term_months'],
                $user,
            );
        } catch (LoanRequestRejected $e) {
            throw ValidationException::withMessages(['loan' => $e->getMessage()]);
        }

        return redirect()->route('loans.index')->with('banner', 'Loan request submitted.');
    }
}
