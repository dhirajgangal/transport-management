# Driver compensation rules (Phase 4E + 4G)

Preserves ADR-037 / ADR-040:

- Salaried daily allowance default seed ₹900 — **in addition to** monthly salary (client YES).
- Daily-rate wages default seed ₹1400.
- Inclusive trip calendar days (company TZ): departure and return both count; same-day = 1; no seven-day cap.
- Amount = eligible days × rate (BCMath). Historical rate snapshots immutable.
- Recognize monthly salary once per salary period; prevent duplicate allowance via trip expense / compensation / salary / advance settlement uniqueness.

## Journal posting (B-DRV-03)

| Step | Journal |
|------|---------|
| Accrue unpaid daily compensation | Dr 5110 (allowance) or 5120 (daily wages), Cr 2110 |
| Pay | Dr 2110, Cr Cash/Bank |

Source uniqueness on `driver_compensation_entry` + purpose prevents double accrual. Payment never re-expenses.

`InclusiveTripDayCounter` + quote/store date-range fields compute eligible days when dates are supplied.
