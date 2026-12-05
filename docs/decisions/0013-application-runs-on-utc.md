# 0013. The application runs on UTC for the MVP

- Status: Accepted, as a known limitation
- Date: 2026-12-05

## Context

Members are in Kenya (UTC+3, no daylight saving). The framework default is UTC. Dating transactions by Nairobi time was judged unnecessary for a demonstration, and a change would touch every date-dependent test.

## Decision

- `config('app.timezone')` stays UTC. Dates default to the current time in UTC.
- The limitation is recorded in the README and in this ADR.

## Consequences

- Between 00:00 and 03:00 Nairobi time, "today" is the previous day. Rules such as a payment date not later than today, and any default date, are off by one day in that window.
- Before any real group uses the application, the zone must change to `Africa/Nairobi`. That is a single configuration change (the default in `config/app.php` and `.env.example`) made in its own branch, with the date-dependent tests re-checked.
