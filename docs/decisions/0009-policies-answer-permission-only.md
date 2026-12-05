# 0009. Policies answer permission or ownership only; business rules live in actions

- Status: Accepted
- Date: 2026-12-05

## Context

Authorisation questions ("may this user attempt this?") and business rules ("is this loan eligible?") change for different reasons. Mixing them makes policies hard to test and lets a rule be bypassed by any path that skips the policy.

## Decision

- A policy answers one question: whether the user holds the permission, or owns the record, in the current group. It returns false when there is no current group.
- Rules such as borrower versus voter, the loan limit and the cash position stay in the actions, which are authoritative on every path.
- Viewing the loan list needs no permission, only an active membership in the current group.
- Viewing a loan's repayment history is allowed to holders of `loans.view_repayments` and to the borrower through an ownership rule. Ownership compares user ids, and a member with no linked user never matches.
- Controllers authorise with `Gate::authorize(...)`, or a Form Request's `authorize()`. The base controller carries no `AuthorizesRequests` trait, so `$this->authorize*` is not used.
- Interface hints in views (hidden buttons and links) reuse the same abilities through `@can`. They are conveniences, not controls.

## Consequences

- Each policy is small and can be tested as a matrix of roles.
- Because the actions re-check their own rules, a missing or wrong interface hint cannot cause an unauthorised money movement.
- A policy that reads a relation per row, such as `viewRepayments` reading the borrower, depends on callers loading that relation. The loan list does.
