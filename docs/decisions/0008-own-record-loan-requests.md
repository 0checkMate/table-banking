# 0008. Loan requests are made only for the requester's own member record

- Status: Accepted
- Date: 2026-12-05

## Context

Letting a user choose the borrower on a loan request would let an officer, or a tampered form, create loans in another member's name. Version 1 has no permission or workflow for acting on someone's behalf.

## Decision

- A member may request a loan only for their own member record.
- The request form has no member field. The controller resolves the borrower as the requesting user's active member in the current group and answers 403 when there is none.
- A client-supplied `member_id` is ignored, and a test pins this.
- Every role holds `loans.request`, so officers may borrow on the same terms as members.

## Consequences

- A request cannot be filed in another member's name.
- Officers requesting for members who cannot use the system would need a new permission and a separate feature. This is deferred beyond the MVP.
- The borrower is always a member with a linked user, which the segregation-of-duties checks in ADR 0007 rely on.
