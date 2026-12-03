<?php

declare(strict_types=1);

namespace App\Actions\Loans;

use App\Enums\GroupPermission;
use App\Enums\MemberStatus;
use App\Exceptions\LoanRequestRejected;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Services\Loans\LoanLimit;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

final class RequestLoan
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly LoanLimit $loanLimit,
    ) {}

    public function handle(Member $borrower, int $principal, int $termMonths, User $requestedBy): Loan
    {
        if ($principal <= 0) {
            throw new LoanRequestRejected('The loan amount must be greater than zero.');
        }

        if ($termMonths <= 0) {
            throw new LoanRequestRejected('The loan term must be at least one month.');
        }

        if ($borrower->group_id !== $this->currentGroup->id()) {
            throw new LoanRequestRejected('The borrower does not belong to the current group.');
        }

        if ($borrower->status !== MemberStatus::Active) {
            throw new LoanRequestRejected('Only active members can request a loan.');
        }

        return DB::transaction(function () use ($borrower, $principal, $termMonths, $requestedBy): Loan {
            // Read fresh: Eloquent does not read column defaults back (decision 30).
            $group = Group::query()->findOrFail($this->currentGroup->id());

            $required = (int) $group->approvals_required;

            if ($required < 1) {
                throw new LoanRequestRejected('This group\'s approval setting is invalid. Contact a group administrator.');
            }

            $eligible = $this->eligibleApprovers($borrower, $group);

            if ($eligible < $required) {
                throw new LoanRequestRejected(sprintf(
                    'This group needs %d eligible approvers other than the borrower, but only %d are available.',
                    $required,
                    $eligible,
                ));
            }

            if ($principal > $this->loanLimit->available($borrower)) {
                throw new LoanRequestRejected('The requested amount exceeds the member\'s available loan limit.');
            }

            return Loan::create([
                'member_id' => $borrower->id,
                'principal' => $principal,
                'interest_method' => $group->interest_method,
                'interest_rate_bps' => $group->interest_rate_bps,
                'term_months' => $termMonths,
                'requested_on' => now()->toDateString(),
                'requested_by' => $requestedBy->id,
            ]);
        });
    }

    /**
     * Distinct users who are active members, hold loans.approve in this group,
     * and are not the borrower. Compared by user id, so a person holding two
     * member records cannot approve their own loan.
     */
    private function eligibleApprovers(Member $borrower, Group $group): int
    {
        // Spatie teams mode resolves roles per team id. SetCurrentGroup sets the
        // same value on HTTP requests; setting it here keeps the action correct
        // when it is called from a console command or a queued job.
        app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);

        return Member::query()
            ->where('status', MemberStatus::Active->value)
            ->whereNotNull('user_id')
            ->when(
                $borrower->user_id !== null,
                fn ($query) => $query->where('user_id', '!=', $borrower->user_id),
            )
            ->with('user')
            ->get()
            ->filter(fn (Member $member): bool => $member->user !== null
                && $member->user->hasPermissionTo(GroupPermission::ApproveLoan->value))
            ->pluck('user_id')
            ->unique()
            ->count();
    }
}
