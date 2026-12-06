<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Loans\RecordRepayment;
use App\Exceptions\RepaymentRejected;
use App\Http\Requests\StoreRepaymentRequest;
use App\Models\Loan;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class StoreRepaymentController extends Controller
{
    public function __invoke(StoreRepaymentRequest $request, Loan $loan, RecordRepayment $recordRepayment): RedirectResponse
    {
        $reference = $request->validated('reference');

        try {
            $recordRepayment->handle(
                $loan,
                Money::fromDecimalString($request->validated('amount'))->minorUnits,
                Carbon::createFromFormat('Y-m-d', $request->validated('occurred_on'))->startOfDay(),
                $request->user(),
                is_string($reference) ? $reference : null,
            );
        } catch (RepaymentRejected $e) {
            throw ValidationException::withMessages(['repayment' => $e->getMessage()]);
        }

        return redirect()->route('loans.show', $loan)->with('banner', 'Repayment recorded.');
    }
}
