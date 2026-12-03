# 0002. Money as integer minor units, rates as basis points

- Status: Accepted
- Date: 2026-12-03

## Context

Floating-point numbers cannot represent most decimal fractions exactly, so arithmetic on them accumulates rounding error. A ledger that is off by a cent in a member's savings is a defect in a financial system, not a rounding curiosity.

## Decision

- Money is stored as an integer count of minor units (cents). Rates are stored as integer basis points (1000 = 10.00%). No floating-point type is used for money or rates.
- A ledger amount is always a positive integer. The `direction` column (in or out) carries the sign.
- Amounts entered by users are parsed from strings by `Money::fromDecimalString`, which accepts at most two decimal places and never converts through a float.
- Loan principal is split equally across installments with the remainder in the last installment. Interest is rounded half up to the nearest minor unit.

## Consequences

- Sums and comparisons are exact, and the database can aggregate amounts without conversion.
- Every display and input boundary must convert explicitly between minor units and decimal strings.
- Rounding rules are fixed and testable, but they are a business choice that a group's own bylaws may contradict.
- A money library such as moneyphp/money will be reconsidered when dividends require proportional allocation.