# 0014. Loan visibility follows data minimisation

- Status: Accepted
- Date: 2026-12-05

## Context

Repayment behaviour and balances are personal financial data. The Kenya Data Protection Act sets a data minimisation principle, which this design follows by exposing to each person only what the task needs. A loan list visible to every member is useful for transparency, but it must not become a channel for private data.

## Decision

- Every member with an active membership in the current group may view the loan list. It shows borrower name, principal, term, status, request date and approval progress as a count. It never shows reasons for borrowing, repayment history, balances, approver identities or votes, or phone numbers.
- The list controller selects explicit columns and counts approvals through a constrained count, so unlisted fields never reach the view. The borrower's user id is loaded only for the own-loan comparison and is never rendered.
- Repayment history and balances live on a separate detail view behind `loans.view_repayments`, held by admin and treasurer. The borrower may view their own loan through an ownership rule in the policy. The secretary and other members may not.
- The list may carry only a link to the detail view, shown per loan to users who pass the same ability. It carries no balance.
- Route-model binding applies the group scope before authorisation, so a loan in another group answers 404 and its existence is not disclosed.
- Controls on the list (vote, disburse, repay, view) are interface hints reusing the policy abilities. The actions remain authoritative (ADR 0009).

## Consequences

- Members see that loans exist and their size and status, but not how anyone is repaying.
- Vote buttons still show to an approver who has already voted. The action rejects a second vote, and hiding the button needs the viewer's votes loaded.
- The list is not paginated. Pagination is added when the number of loans justifies it.
- A borrower's own balances will also appear on the member statement, when that feature is built.
