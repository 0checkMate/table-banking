# 0004. Loan terms are snapshotted at creation

- Status: Accepted
- Date: 2026-12-03

## Context

A group may change its default interest method or rate over time. A loan agreed under one set of terms must not change when the group setting does.

## Decision

Each loan stores its own interest method and interest rate (in basis points) when it is created. The loan schedule is calculated from the loan's stored terms and never from the group's current settings. Installments are generated at disbursement.

## Consequences

- Historical loans remain reproducible and auditable.
- Terms are duplicated between the group and each loan, which is intentional.
- Changing a group setting affects only loans created afterwards.