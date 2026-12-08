# 0022. Phone normalisation and uniqueness

- Status: Accepted
- Date: 2026-12-08

## Context

The phone number is the only contact identifier stored for a member (ADR 0017) and the field the treasurer uses to match M-Pesa payments to people. The same number can be typed as 0712 345 678, +254712345678 or 254712345678. A uniqueness rule is only meaningful if every number is stored in one form. ADR 0017 required that normalisation be enforced before member creation exists.

## Decision

- A phone number is required for every member.
- Numbers are normalised to E.164 before the uniqueness check, with Kenya (KE) as the default region for national-format input.
- Normalisation is performed by the PhoneNumberNormaliser class, which is the single definition. It wraps the propaganistas/laravel-phone package, which is built on libphonenumber. The package is used only through this class.
- The normaliser trims its input, returns null for a blank or invalid number and never throws for bad input.
- Normalisation runs in two places: the Form Requests normalise before validating so the uniqueness rule sees the canonical value, and the AddMember and UpdateMember actions normalise again so no caller can bypass it.
- A phone number cannot be shared between members of one group. The unique index on group and phone is the guard. Exited members still hold their number, so an exited member's number cannot be reused by a new member.
- The unique validation rules constrain the group explicitly, because they query the table directly and bypass the tenant scope (ADR 0001). The edit form ignores the member's own row.
- Foreign numbers are accepted when valid. The default region affects only national-format input.

## Consequences

- The index guarantees one phone number per member within a group, not one entry per person. The same person registered with two numbers is not detected.
- A number stored before normalisation existed is not re-normalised until the member is edited. The creator's own member record has no phone number and is completed through the edit form.
- Two simultaneous requests with the same number rely on the unique index as the backstop. The losing request could surface as a server error instead of the friendly message. This is accepted for the MVP.
- The package ships the lite libphonenumber build: validation and formatting data only, with no geocoding or carrier data. Carrier lookups would need a different build.
