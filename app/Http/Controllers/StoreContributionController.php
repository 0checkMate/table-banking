<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Ledger\RecordContribution;
use App\Exceptions\DuplicateReferenceException;
use App\Http\Requests\StoreContributionRequest;
use App\Models\Member;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class StoreContributionController extends Controller
{
    public function __invoke(StoreContributionRequest $request, RecordContribution $recordContribution): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $recordContribution->handle(
                Member::findOrFail($validated['member_id']),
                Money::fromDecimalString($validated['amount'])->minorUnits,
                $request->date('occurred_on'),
                $request->user(),
                $validated['reference'] ?? null,
            );
        } catch (DuplicateReferenceException $e) {
            throw ValidationException::withMessages(['reference' => $e->getMessage()]);
        }

        return redirect()->route('contributions.create')->with('banner', 'Contribution recorded.');
    }
}
