<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ApprovalDecision;
use App\Models\Group;
use App\Models\Loan;
use App\Support\CurrentGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class ListLoansController extends Controller
{
    public function __construct(private readonly CurrentGroup $currentGroup) {}

    public function __invoke(Request $request): View
    {
        Gate::authorize('viewAny', Loan::class);

        // Authorisation guarantees a current group, so the id is non-null here.
        $group = Group::query()
            ->select(['id', 'currency', 'approvals_required'])
            ->findOrFail($this->currentGroup->id());

        // Data minimisation: only the columns the loan list is allowed to show are loaded.
        // No reasons, phone numbers, approver identities or repayment data.
        $loans = Loan::query()
            ->select(['id', 'member_id', 'principal', 'term_months', 'status', 'requested_on'])
            ->with('member:id,name,user_id')
            ->withCount([
                'approvals' => fn ($query) => $query->where('decision', ApprovalDecision::Approved->value),
            ])
            ->orderByDesc('id')
            ->get();

        return view('loans.index', [
            'loans' => $loans,
            'currency' => $group->currency,
            'approvalsRequired' => (int) $group->approvals_required,
            'viewerId' => $request->user()->id,
        ]);
    }
}
