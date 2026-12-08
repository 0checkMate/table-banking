# 0018. Group creation by any authenticated user

- Status: Accepted
- Date: 2026-12-08

## Context

A group needs an administrator before any other person can be added, and the application has no operator back office. Without a creation path through the interface, a newly registered user reaches a dead end: authenticated, but a member of nothing.

## Decision

- Any authenticated user may create a group. The Form Request authorises unconditionally by design, because the user has no group yet and therefore no permission to check.
- The CreateGroup action performs three steps inside one database transaction: it creates the group, creates the creator's active member record (name copied from the user, no phone number, joined today), and assigns the admin role under the new group's team id. A failure at any step rolls back all three.
- Roles are provisioned by the Group created model event. Anything that suppresses model events, such as the WithoutModelEvents seeder trait, leaves a group with no roles. The database seeder therefore must not use that trait, and a test pins this.
- The creation form collects the name only. Schema defaults apply: KES, flat interest at 1000 basis points per month, loan limit multiplier 3, two approvals required.
- After creation the new group becomes the current group in the session and the user is redirected to the dashboard with a confirmation banner. The dashboard offers a Create a group link only to a user with no active membership.

## Consequences

- There is no limit on the number of groups a user may create and no uniqueness rule on group names. No interface link creates a second group. This is acceptable for the MVP and is revisited with the settings slice.
- Currency, interest method, rate and approvals required cannot be changed through the interface until the settings slice exists. That slice must enforce a minimum of 1 on approvals required (the actions already reject a lower value).
- The creator's member record has no phone number, so the member edit form requires one before the record can be saved.
- Provisioning fires only on group creation. A permission added later requires running the groups:provision-roles command on every existing database.
