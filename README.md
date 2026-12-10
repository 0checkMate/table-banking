# Table Banking Ledger

A multi-group record-keeping system for table banking groups (chamas): members, contributions, loans with interest, repayments and member statements.

It is a **ledger, not a bank or wallet**. Real money stays in the group's own accounts (bank, M-Pesa, cash). The application records and calculates.

![Dashboard as admin](docs/screenshots/dashboard-admin.png)

## Status

A working MVP. Dividends, penalties and M-Pesa automation are deliberately out of scope (see [Post-MVP](#post-mvp)).

## Stack

| Layer | Choice |
| --- | --- |
| Framework | Laravel 13 (developed on PHP 8.5, declared floor PHP ^8.3) |
| Database | MySQL (local development and CI); TiDB Serverless (hosted demo) |
| Frontend | Blade, Tailwind, Alpine.js (Laravel Breeze) |
| Authentication | Laravel Breeze |
| Authorisation | spatie/laravel-permission in teams mode (one team per group) |
| Phone numbers | propaganistas/laravel-phone (E.164, default region KE) |
| Tests | Pest, 779 tests |
| Formatting | Laravel Pint |

## What it does

- **Groups.** Any registered user can create a group and becomes its admin. A user may belong to several groups and switch between them.
- **Members.** Add, edit, exit and reactivate members. Phone numbers are normalised to E.164 and unique per group. Members are never deleted.
- **Logins and roles.** An admin links a registered account to a member by email and assigns one role per member.
- **Contributions.** Recorded from the M-Pesa message or cash receipt, with the transaction code as the reference.
- **Loans.** A member requests a loan for themselves. Approval needs a quorum of distinct approvers (default 2, borrower excluded). A treasurer disburses. Repayments apply interest first, then principal, to the oldest unpaid instalment.
- **Loan limit.** Three times savings, less outstanding principal.
- **Dashboard.** Each member sees their own savings, available limit and balances. Group-wide figures are shown only to roles that hold the permission.
- **Statements.** A read-only page per member: ledger entries in date order, then loans with the amount still owed.

![Loan list](docs/screenshots/loans.png)
![Loan detail](docs/screenshots/loan-detail.png)
![Member statement](docs/screenshots/statement.png)

## Roles and permissions

Authorisation is always checked against permissions, never role names. Roles are bundles of permissions, provisioned per group.

| Permission | Admin | Treasurer | Secretary | Member |
| --- | :-: | :-: | :-: | :-: |
| Request a loan | yes | yes | yes | yes |
| Approve or reject a loan | yes | yes | yes | |
| Disburse a loan | | yes | | |
| Record a contribution | yes | yes | | |
| Record a repayment | yes | yes | | |
| View repayment history | yes | yes | | |
| View group cash position | yes | yes | | |
| View any member's statement | yes | yes | | |
| Manage members | yes | | yes | |
| Assign roles and link logins | yes | | | |

Separation of duties is built in: the borrower cannot approve, disburse or record repayments on their own loan, and the secretary, who can approve loans, cannot grant roles.

## Design principles

- **Money is stored as integer minor units, rates as basis points.** There are no floats anywhere.
- **The ledger is append-only.** Corrections are reversing entries. Update and delete are blocked at the model level.
- **Every tenant table carries `group_id`.** A global scope fails closed: with no current group, queries return nothing.
- **One definition per rule.** Loan limit, cash position, loan balance and the active-administrator count each live in a single service that every caller uses.
- **Writes that move money run in a transaction.** Disbursement locks the group row, then the loan row, so the loan table and the ledger cannot disagree.
- **Data minimisation** (Kenya Data Protection Act). No national ID numbers are stored. The loan list shows no balances or repayment history. Phone numbers are visible only to member managers.

The reasoning for the main decisions is recorded as Architecture Decision Records in [`docs/decisions`](docs/decisions) (0001 to 0024).

## Local setup

Requirements: PHP 8.3 or newer, Composer, Node.js and npm, MySQL.

```bash
git clone https://github.com/0checkMate/table-banking.git
cd table-banking
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create two MySQL databases, `table_banking` and `table_banking_test`, and a user with access to both. Set `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env`. Never commit `.env`.

```bash
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

After upgrading an existing installation, run `php artisan groups:provision-roles` so that every group receives any newly added permission. Until then the new permission is simply absent and the guard fails closed.

### Tests

```bash
./vendor/bin/pest
./vendor/bin/pint --test
```

The test suite uses `table_banking_test` and never touches the development database.

Continuous integration (GitHub Actions) runs Pint, `composer audit` and the Pest suite against MySQL on PHP 8.3 and 8.5.

## Hosted demo

The application is deployed as a Docker image on Render, backed by TiDB Serverless (MySQL-compatible), at **https://table-banking-vjvc.onrender.com**.

- **First load is slow.** The free tier sleeps after 15 minutes of inactivity, so the first request can take about a minute to wake the service.
- **New registrations cannot verify their email.** Mail is not configured on the hosted demo, so a newly registered account cannot pass email verification. Use the demo accounts below, which are already verified.
- **Proxy trust.** The container trusts forwarded headers from any proxy (`trustProxies(at: '*')`), which is correct only because Render's proxy is the sole entry point. If the image is run on a directly exposed port, restrict this first. Making it environment-driven is on the hardening list.

## Demo data

`migrate:fresh --seed` creates one synthetic group, "Demo Chama", with five accounts and a spread of loan states (requested, approved, disbursed and closed):

| Account | Role |
| --- | --- |
| admin@demo.test | Admin |
| treasurer@demo.test | Treasurer |
| secretary@demo.test | Secretary |
| member@demo.test | Member |
| member2@demo.test | Member |

The demo password is not published. Ask the maintainer for it. All demo data is synthetic. The seeder refuses to run in production, so the hosted demo was seeded once from a development machine.

To try the full workflow from nothing: register, create a group, add members, link their logins, then request, approve, disburse and repay a loan.

## Known limitations

- **Timezone is UTC.** Between 00:00 and 03:00 Nairobi time, "today" is the previous day (ADR 0013). The fix is a single configuration change, held back until a real group needs it.
- **Demo disbursements are dated today,** so overdue loans cannot be demonstrated. Penalties do not exist yet.
- **The treasurer has no navigation link to member statements.** The permission and the page exist, but the members list needs a different permission. A statements index is the planned fix.
- **A repayment cannot yet be reversed** through the interface. The reversal design is not complete.
- **There is no "unlink login" action,** and linking has no consent or expiry step (ADR 0020). Emailed invitations are the planned replacement.
- **Lists are not paginated.** This suits groups of tens of members.
- **Hosted-demo database.** The hosted demo runs on TiDB Serverless rather than MySQL. The automated suite runs against MySQL only; the loan workflow was walked through by hand on TiDB.
- **Concurrency.** Correctness is designed in (row locks, unique indexes) and tested where deterministic. Load testing is deferred.

## Post-MVP

1. Dividends (the interest paid per repayment is already stored as their source)
2. Penalties and write-offs
3. Repayment reversals
4. Emailed, signed invitations to join a group
5. Statements index for the treasurer, with filters and export
6. M-Pesa statement import, then Daraja C2B and STK Push
7. Group settings screen (currency, interest, approvals required)
8. Audit log and static analysis (Larastan)

## Licence

MIT.
