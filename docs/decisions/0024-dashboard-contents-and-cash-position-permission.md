# 0024. Dashboard contents and the cash position permission

- Status: Accepted
- Date: 2026-12-09

## Context

The dashboard is the first page a member sees. It must show useful figures without exposing another member's finances, and it must not become a second implementation of rules the application already defines. The group cash position is a group-wide liquidity figure, and no existing permission described who should see it: `loans.disburse` excludes the admin, and `loans.view_repayments` would tie two unrelated rules together.

## Decision

- Every figure is derived from an existing single definition: `LoanLimit` for savings and the available limit, `LoanBalance` for the amount still owed, and `CashPosition` for the group cash position. The dashboard reimplements none of them and stores nothing.
- Every active member sees their own savings total, their own available loan limit, and their own disbursed loans with the amount still owed on each. A member never sees another member's savings, limit or balances (ADR 0014).
- The group cash position is shown only to holders of the permission `ledger.view_cash_position`, which is held by admin and treasurer. The permission is added to the `GroupPermission` enum and answered by `LedgerEntryPolicy::viewCashPosition`, which returns false when no current group is set and otherwise checks the permission.
- The count of loans awaiting a decision (status requested) is shown only to users who pass the `decideLoan` ability: admin, treasurer and secretary.
- The count of loans awaiting disbursement (status approved) is shown only to users who pass the `disburseLoan` ability: the treasurer only.
- The counts carry no borrower names and no amounts.
- Every gated figure is gated by an ability, never by a role name (ADR 0005). `DashboardFigures::for(User)` returns each gated figure as null when the ability is absent, so a hidden figure never reaches the view, and the view shows a figure only when it is not null.
- `DashboardFigures::for(User)` returns null when no current group is set or when the user has no active member in the current group. The page then shows no figures. A user with no group sees the "Create a group" block (ADR 0018).
- `DashboardController` is invokable, keeps the route name `dashboard` and the `auth` and `verified` middleware, and passes the figures to the view.

## Consequences

- A member can see their own position at a glance and cannot learn anyone else's.
- Whether a person may see the cash position is one permission and can change without touching the loan permissions.
- Existing databases need `php artisan groups:provision-roles` after this change. Until it runs, the permission rows do not exist and admin and treasurer do not see the cash position.
- `LoanBalance` runs two queries for each disbursed loan of the viewer. A member holds a handful of disbursed loans, so the cost is accepted.
- An exited member loses the dashboard figures at once, because the figures require an active membership (ADR 0023).
- The dashboard shows no per-member breakdown for officers. A member statement is a separate feature.
