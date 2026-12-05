# 0011. Repayments: one ledger entry per payment, allocated by an append-only table

- Status: Accepted
- Date: 2026-12-05

## Context

A member pays one amount, usually with one M-Pesa receipt, that must settle interest and principal across one or more installments. The ledger must stay append-only, one receipt should stay one ledger entry, and the group needs the interest actually received as the basis for future dividends.

## Decision

- Each payment received is one ledger entry (type `repayment`, direction in, with `loan_id`, `member_id` and the M-Pesa code as reference).
- A separate append-only table, `repayment_allocations`, records how each payment was applied: one row per installment touched, with `interest_paid` and `principal_paid`. The model blocks update and delete.
- Allocation order: interest first, then principal, applied to the oldest unpaid installment by sequence, regardless of due date. A payment ahead of schedule therefore settles future installments in sequence.
- Paid amounts are never stored on installments or loans. What remains is derived (ADR 0012).
- Ledger entry type `interest` is not used. Interest is recorded inside the allocation, so one receipt remains one ledger entry.
- An overpayment is rejected: a payment may not exceed the interest plus principal still owed. Refunds and credits are out of scope.
- The loan becomes `closed` in the same transaction when the payment equals the total still owed.
- Recording needs `loans.record_repayment`, held by admin and treasurer. The recorder may not be the borrower, and a duplicate repayment reference is rejected.
- Penalties do not exist in the MVP, so they take no part in the allocation.

## Consequences

- The sum of `interest_paid` is the source for dividends.
- A mistaken repayment cannot yet be corrected through the application. Reversal needs its own design (for example signed or reversing allocation rows), and the balance derivation must stay correct under it. This must be settled before the reversals action is built.
- The duplicate-reference check is applied in the application. The loan lock serialises only one loan, so two simultaneous submissions of one reference on different loans could both pass. Automation of M-Pesa will need a stricter guarantee.
- A repayment submitted without a reference has no idempotency guard.
- A repayment dated before the loan's disbursement date is accepted, and a borrower who has exited can still repay. Both are open points.
