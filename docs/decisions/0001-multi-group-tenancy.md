# 0001. Multi-group tenancy with a fail-closed global scope

- Status: Accepted
- Date: 2026-12-03

## Context

The system records the finances of table banking groups (chamas). A single deployment must serve many groups, and a member of one group must never see or change another group's records. Retrofitting tenancy into a finished schema is costly and error-prone, so the choice is made before the first financial table exists.

## Decision

Every tenant table carries a `group_id` column. Tenant models use the `BelongsToGroup` trait, which applies `GroupScope` and assigns `group_id` from the current group on creation.

- The scope fails closed. With no current group set, queries return no rows.
- Reading across groups requires an explicit `withoutGlobalScope(GroupScope::class)`, which is visible in code review.
- Creating a tenant model with no current group throws a `LogicException`.
- `group_id` is never mass-assignable.
- Raw queries bypass Eloquent scopes, so Form Requests that use `Rule::exists` on a tenant table must constrain `group_id` explicitly.
- Factories for child records take `group_id` from the parent, so tests cannot build data the application would never create.

## Consequences

- A missing or wrong current group produces an empty result, not a data leak. The failure is visible and safe.
- Every tenant query carries an additional predicate, and every tenant table needs `group_id` in its indexes.
- Foreign keys do not enforce that related rows share a group. This is covered by application checks and is recorded in the hardening backlog, with an architecture test planned.