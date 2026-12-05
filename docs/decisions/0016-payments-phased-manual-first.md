# 0016. Payments are introduced in phases, manual entry first

- Status: Accepted
- Date: 2026-12-05

## Context

The application is a ledger, not a bank or wallet. Real money stays in the group's own accounts. Integrating with M-Pesa carries regulatory, security and operational weight that would dominate an MVP while adding nothing to the record-keeping core.

## Decision

- Phase 1 (MVP): an officer records each payment manually, with the M-Pesa transaction code as the reference.
- Phase 2: reconciliation by importing an M-Pesa statement.
- Phase 3: Daraja C2B and STK Push for incoming payments.
- Phase 4: B2C for outgoing payments, last because it moves money out of the group.
- Each phase reuses the same recording actions, so automation changes how entries arrive and not the rules that govern them.

## Consequences

- The MVP can be demonstrated and tested without external credentials or a sandbox.
- Reference uniqueness is checked in the application only. Automation requires a stricter, race-proof guarantee (ADR 0011).
- Manual entry carries typing error, and reversals are not yet designed (ADR 0011).
