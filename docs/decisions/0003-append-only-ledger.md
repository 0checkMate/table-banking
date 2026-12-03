# 0003. Append-only ledger with reversing entries

- Status: Accepted
- Date: 2026-12-03

## Context

Group members must be able to trust that recorded transactions are not silently altered. Accountants and auditors expect a financial record to be correctable without erasing history.

## Decision

- Ledger entries are never updated or deleted. `LedgerEntry` throws a `LogicException` on any update or delete.
- A mistake is corrected by a new reversing entry that references the original through `reverses_entry_id`.
- Balances, savings and outstanding principal are computed from the ledger and not stored as separate totals.
- Each ledger write runs inside a database transaction.

## Consequences

- The full history is preserved and every correction is attributable.
- Balances cost a query, and caching may be needed if volume grows.
- Model-level protection can be bypassed by raw SQL. Database triggers that reject UPDATE and DELETE on `ledger_entries` are recorded in the hardening backlog.