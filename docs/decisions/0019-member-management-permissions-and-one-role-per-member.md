# 0019. Member management permissions and one role per member

- Status: Accepted
- Date: 2026-12-08

## Context

The loan approval quorum (ADR 0007) is only as strong as the set of people who can approve. The secretary holds loans.approve. Whoever can add members and grant roles therefore controls the quorum: a person with both powers could create a fictitious member, make an accomplice treasurer and supply approvals.

## Decision

- Two permissions are used. members.manage covers adding, editing, exiting and reactivating members and is held by the admin and the secretary. roles.assign covers linking a login and assigning a role and is held by the admin only.
- Authorisation uses permissions, never role names (ADR 0005). MemberPolicy answers manageMembers and assignRoles in the same shape as the other policies (ADR 0009).
- Each member holds exactly one role per group, assigned with a role sync under the group's team id. The quorum depends on knowing exactly what each person can do, the last-admin guard (ADR 0021) becomes a single comparison, and the member list and role form show one value.
- A role can be assigned only to a member with a linked login. Members are never deleted (ADR 0003 and the restrict-delete rule); they are exited.
- The member list shows names, phone numbers and statuses only to holders of members.manage. The Login and Role columns and the role controls appear only to holders of roles.assign. No email address is ever rendered (ADR 0014).

## Consequences

- One person who is both treasurer and secretary cannot be modelled. A multi-role model needs its own ADR.
- The secretary can add a member record but can neither link a login nor assign a role, so a record added by the secretary cannot vote. Removing the permission from the secretary is a one-line change in the role-to-permission map.
- The admin holds members.manage as well, so the admin can do everything the secretary can on members.
- Member changes record no actor. Audit logging is post-MVP.
- Groups provisioned before roles.assign existed need the groups:provision-roles command to receive it.
