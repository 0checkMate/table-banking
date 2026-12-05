# 0006. Loan limit has a single definition, checked three times

- Status: Accepted
- Date: 2026-12-05

## Context

A member's borrowing capacity depends on savings and on what is already owed. If the rule were written separately in the request, approval and disbursement code, the copies would drift, and money would leave the group on a rule that differs from the one the member was shown.

## Decision

- Available limit = (`loan_limit_multiplier` x savings) minus outstanding principal, floored at zero.
- Savings are contributions received, net of reversing entries that point at contributions.
- Outstanding principal is the principal of the member's disbursed loans minus the principal repaid against those same loans, floored at zero. Closed loans are excluded on both sides. Interest paid never reduces outstanding principal.
- Every figure is computed from the ledger, loans and repayment allocations. None is stored.
- The rule lives in one class, `LoanLimit`, which the request, approval and disbursement code all call. HTTP layers never reimplement it.
- The limit is checked at request time, on every approving vote, and at disbursement. Only the disbursement check is authoritative.

## Consequences

- A change to the rule is made in one place and reviewed in one place.
- Request-time and approval-time checks are not locked and are advisory. Disbursement re-checks under the per-group lock (see ADR 0010), so two loans cannot both pass on the same headroom.
- Because nothing is stored, a corrected ledger corrects the limit without a repair step.
- Computing from the ledger costs queries on each check. This is acceptable at the size of a chama.
