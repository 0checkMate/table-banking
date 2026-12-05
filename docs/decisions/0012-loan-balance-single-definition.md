# 0012. LoanBalance is the single definition of what is still owed

- Status: Accepted
- Date: 2026-12-05

## Context

The repayment rule (reject an overpayment, close a settled loan) and the repayment history page both need to know what remains on each installment. Two implementations would drift, and a page could then show a figure that the recording rule does not enforce.

## Decision

- `LoanBalance` returns, for one loan, each installment's due, paid and remaining amounts for principal and interest, in sequence order, together with the loan totals. Remaining equals due minus the sum of allocations.
- `RecordRepayment` and the repayment history page both call it. No other code derives remaining amounts.
- It reads two queries regardless of the number of installments: the schedule, then one grouped sum over the allocations.
- A loan with no installments returns an empty list and zero totals. The view decides how to present that, and it shows an explanation instead of zeros.
- Tenant isolation comes from the group scope on both models.
- `RecordRepayment` was moved onto it as a pure refactor, with the existing tests passing unedited.

## Consequences

- The recording rule and the displayed balance cannot disagree.
- The service assumes non-negative allocations. Any reversal design must keep it correct (ADR 0011).
- Nothing is cached or stored, so a balance is always current, at the cost of two queries per call.
