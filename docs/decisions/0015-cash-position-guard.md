# 0015. Disbursement is guarded by a derived group cash position

- Status: Accepted
- Date: 2026-12-05

## Context

A group can approve loans that exceed the cash it holds, for example when savings are committed to earlier loans. Releasing money the group does not have would be recorded as a successful disbursement and would leave the ledger describing money that never existed.

## Decision

- `CashPosition` computes the group-wide cash balance as ledger inflows minus outflows, by direction. The figure is never stored.
- Disbursement requires the cash position to cover the principal, after the limit check and under the per-group lock (ADR 0010).
- The same class is the source for the future dashboard, so the figure shown and the figure enforced cannot differ.
- HTTP layers call the class and never recompute the balance.

## Consequences

- A loan cannot be disbursed beyond the cash the ledger shows.
- The position is group-wide. It does not distinguish the bank, M-Pesa and cash holdings, because the application records and calculates and does not hold money. Reconciliation against real accounts is a separate, later feature.
- The figure is only as accurate as the entries recorded. An unrecorded payment lowers the position.
