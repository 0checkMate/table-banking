# 0023. Member exit rule

- Status: Accepted
- Date: 2026-12-08

## Context

Members are never deleted (ADR 0003 and the restrict-delete rule), so leaving a group is recorded as a status change to exited. An exit must not leave financial records without a responsible person. A loan in progress has a borrower, an approval record and, once disbursed, a repayment schedule.

## Decision

- An exit is refused while the member has a loan in requested, approved or disbursed status. Closed and rejected loans do not block it. The refusal message contains the word loan.
- The last active administrator may never exit (ADR 0021). Otherwise a member may exit themselves.
- Votes already cast on loan requests stand. A vote is not invalidated if the voter later exits or loses the approval permission.
- Reactivation has no extra guard. Phone uniqueness already counts exited members, so a reactivated member cannot collide with another.
- Exiting is a status change only. The member record, the ledger entries and the loan history remain.
- An exited member is excluded from the contribution and loan-request forms and from the set of eligible approvers, through the active-member checks that those paths already apply.
- An exited member with a linked login loses access to the group at once, because the current group is resolved from active memberships only (ADR 0001). The role assignment remains in place and takes effect again on reactivation.
- The action locks the group row first and then the member row (ADR 0010) and refuses a status change to the status the member already has.

## Consequences

- An administrator cannot remove a defaulting borrower until the loan is settled. Penalties and write-offs are post-MVP and would be the way to resolve such a case.
- Through the application, no loan is left without an active borrower. Direct database changes can still produce one, so the repayment, approval and disbursement actions do not re-check that the borrower is active.
- The member list shows an Exit button on the viewer's own row. A sole administrator's attempt is refused by the guard.
