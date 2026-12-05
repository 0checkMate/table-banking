# 0007. Loan approval by a maker-checker quorum

- Status: Accepted
- Date: 2026-12-05

## Context

A single person able to request, approve and release a loan is a fraud and error risk in a group handling shared savings. Groups also differ in size, so a fixed number of approvers does not suit all of them.

## Decision

- Any active member holding `loans.approve` may vote. `groups.approvals_required` (default 2) distinct approvals are needed.
- The borrower may not approve or reject their own loan. Comparison is by user id.
- Each approver has one vote per loan, enforced by a unique index on (`loan_id`, `approver_user_id`), with a friendly check in the action ahead of it.
- A single rejection ends the request.
- A group with fewer eligible people than `approvals_required` can never approve a loan, so the request step fails with a clear message instead of leaving a loan that can never be decided.
- Approver eligibility (active membership, permission, not the borrower) is checked when the vote is cast.
- A value of `approvals_required` below 1 is a configuration error and is rejected by the actions.

## Consequences

- No single person can move a loan from request to approval.
- A vote is not invalidated if the approver later loses `loans.approve` or leaves the group. This is accepted for the MVP.
- Approved loans have no expiry. A loan approved long ago can still be disbursed if the limit and cash allow.
- Eligible approvers are loaded and their permissions checked in PHP, which suits tens of members. It should be revisited only if profiling shows a need.
- The future settings form must enforce a minimum of 1 for `approvals_required`.
