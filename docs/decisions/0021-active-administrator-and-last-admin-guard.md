# 0021. Active administrator definition and last-admin guard

- Status: Accepted
- Date: 2026-12-08

## Context

A group with no administrator cannot assign roles or link logins, and nothing in the application can repair it. The last administrator must therefore never be removed, either by exiting or by demotion. An early implementation identified administrators by the role name admin inside ChangeMemberStatus. That was the single exception to the rule that application code authorises on permissions and never on role names (ADR 0005).

## Decision

- An active administrator is an active member of the group, with a linked user, who holds the roles.assign permission in that group. The role named admin is not consulted.
- The ActiveAdminCount service is the single definition of this rule. Its excluding method returns the number of active administrators other than the given member. It throws when no current group is set, sets the permission team id to the current group for the check and restores the caller's team id afterwards.
- Two paths use it. ChangeMemberStatus refuses an exit when the exiting member's linked user holds roles.assign and no other active administrator exists. AssignRole refuses a role change that removes roles.assign from a member who currently holds it when no other active administrator exists. Both refusals use a message containing the word admin.
- A self-exit or self-demotion is allowed when another active administrator exists.
- Assigning the role a member already holds is not an error, and assigning admin to the last administrator again is allowed.
- The role-name exception in ChangeMemberStatus is retired. No application code checks a role name.
- Both actions lock the group row first and then the member row (ADR 0010).

## Consequences

- The definition follows the permission. If a future role is given roles.assign, it counts as an administrator without a code change.
- The permission lookup uses the check that returns false instead of throwing. A database where roles.assign has not been provisioned counts no administrators, so the demotion guard fails closed. The exit guard checks whether the exiting member holds roles.assign at all, so on such a database it treats the member as a non-administrator and skips the guard. The groups:provision-roles command must be run on every existing database whenever a permission is added.
- Permissions are looked up per candidate user. This is acceptable for groups of tens of members and is revisited if groups grow.
- The lock order is correct by construction but is not pinned by a query-log test.
