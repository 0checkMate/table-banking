# 0020. Login linking by registered email

- Status: Accepted
- Date: 2026-12-08

## Context

Many chama members never log in; the treasurer records their payments. A person who does need access registers through the standard authentication flow, and an administrator must then connect that account to the member record. The industry standard for this is an emailed, expiring, signed invitation that the invitee accepts, as in Laravel Jetstream team invitations, GitHub organisations and Slack. It requires mail infrastructure, a token store and an acceptance flow, roughly two slices of work.

## Decision

- Version 1 uses direct linking (Option A). The administrator enters the registered email address and the LinkMemberLogin action sets the member's user. No mail is sent.
- Linking is an access grant: an active membership gives the user read access to the group, including the loan list. It therefore requires roles.assign (ADR 0019), not members.manage.
- Linking assigns no role. The linked user holds no role until one is assigned.
- The email is trimmed and compared case-insensitively.
- Every refusal that would reveal whether an address is registered returns one generic message, "No account could be linked with that email address." This covers a typo, a blank value that reaches the action, an unregistered address, and a user who already holds a member record in this group (exited members included). Specific messages remain only where nothing about accounts is revealed: the member is already linked, the member is exited, or the member belongs to another group.
- The Form Request has no email-format rule, so a malformed address reaches the action and receives the same generic message. A missing or blank field fails the required rule with a field error, which reveals nothing about accounts.
- A user who is a member of another group is accepted.
- The action locks the group row first and then the member row (ADR 0010).

## Consequences

- Enumeration is reduced, not eliminated: a successful link still confirms to the administrator that the account exists. The administrator sees no list of registered users.
- The linked person gives no consent, and there is no expiry or revocation. There is no unlink action in the MVP, so a wrongly linked account cannot be detached through the application.
- Two simultaneous links to the same user rely on the unique index on group and user. The losing request could surface as a server error instead of the friendly message. This is accepted for the MVP.
- The first post-MVP replacement is the emailed, signed-link invitation with acceptance, with the role chosen at invitation. In Laravel the tools are signed temporary routes, a Mailable, the log mail driver in development and mail faking in tests.
