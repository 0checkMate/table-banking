# 0005. Authorisation on permissions, never on role names

- Status: Accepted, with one point pending confirmation (see Consequences)
- Date: 2026-12-03

## Context

Groups differ in how they divide duties, and a treasurer in one group may hold responsibilities that a secretary holds in another. Checking role names throughout the code scatters policy across the application and makes it hard to review.

## Decision

- Authorisation checks name a permission (for example `contributions.record`, `loans.approve`). Application code and Blade views never test a role name.
- The `GroupPermission` and `GroupRole` enums define the permission set and the role mapping. `GroupRole::permissions()` uses an exhaustive `match` with no default arm, so adding a role or permission without mapping it fails loudly.
- Roles are provisioned per group. Permissions are global, and only roles carry the group identifier (spatie/laravel-permission in teams mode).
- Policies fail closed: with no current group, authorisation is denied.
- Controllers call `Gate::authorize(...)`.
- Segregation of duties: recording contributions is limited to admin and treasurer; loans may be requested by every role, approved by admin, treasurer and secretary, and disbursed by the treasurer only. Approval and disbursement by the borrower are blocked in the loan workflow.

## Consequences

- The permission matrix is reviewable in one file.
- Permissions added later require re-provisioning of existing groups, which needs a command before production.
- The restriction of contribution recording to admin and treasurer was applied as a default and has not yet been confirmed by the product owner.