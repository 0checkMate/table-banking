# 0010. Disbursement is atomic and serialised per group

- Status: Accepted
- Date: 2026-12-05

## Context

Disbursement moves money out of the group. Its limit and cash checks read group-wide figures, so two different loans could each pass the checks against the same headroom or the same cash. A lock on the loan row alone does not prevent this. The loan table and the ledger must also never disagree about whether money left.

## Decision

- Disbursement runs inside one database transaction. The loan becomes `disbursed` only in the same transaction that appends the outgoing ledger entry.
- The first statement in the transaction locks the group row (`lockForUpdate`). The loan row is locked second. Lock order is always group first, then loan, and any future path that takes both follows it.
- The group lock must precede every ordinary read. Under REPEATABLE READ the snapshot is fixed at the first non-locking read, so a lock taken later would not see rows committed by a concurrent disbursement.
- Checks run in a fixed order: status is approved; the disburser is an active member, not the borrower, and holds `loans.disburse`; the limit is re-checked; the group cash position covers the principal.
- The installments are generated at disbursement, not at request time, from the loan's own snapshot of method and rate (ADR 0004).
- Repayment recording takes only the loan lock, because a repayment raises cash and headroom and cannot invalidate another loan's check.

## Consequences

- Two loans in one group cannot be disbursed against the same headroom or cash. Disbursements in different groups do not block each other.
- The test suite pins the position of the group lock in the query log. It proves that the lock is present and first, not that a race is closed, because single-process tests cannot reproduce a race.
- Request-time and approval-time limit checks are not locked and are advisory. Disbursement is authoritative (ADR 0006).
- The disbursement of an approved loan whose borrower has since exited is not blocked. This is recorded as a hardening item.
