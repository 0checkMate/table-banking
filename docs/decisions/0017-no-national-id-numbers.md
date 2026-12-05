# 0017. National ID numbers are not collected in version 1

- Status: Accepted
- Date: 2026-12-05

## Context

The Kenya Data Protection Act requires that personal data be limited to what is necessary. National ID numbers are high-risk identifiers, and the ledger functions without them.

## Decision

- Version 1 stores no national ID numbers.
- Members are identified by name and phone number. The phone number is stored in E.164 form and is unique within a group.
- Demonstration and test data is synthetic, generated with Faker. Real member data is never used.
- Phone numbers are not shown on the loan list or the loan detail view (ADR 0014).

## Consequences

- Members cannot be matched against national records. If a regulator, lender or partner requires it, the field needs a new migration, a purpose statement and access controls.
- The per-group phone uniqueness depends on a single stored form. Normalisation to E.164 must be enforced in the member-management Form Request before member creation exists.
