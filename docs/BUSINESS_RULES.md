# TransportPro — Business rules

Only rules grounded in the PDF, master prompts, or explicit decisions are listed as **Accepted**.  
Anything else is **Open** — do not invent implementations.

## Accepted

### Tenancy & access

1. Data is isolated by company (`company_id`).
2. Owner sees full company financials; office staff operational + collections without partner profit distribution; drivers only own assigned vehicle/trips and non-restricted expense fields.
3. Drivers never receive trip freight aggregates, profit, party/pump balances, or other vehicles via API. Optional own-load freight write/echo is allowed (ADR-033).
4. Soft history: entries are not hard-deleted for accounting trails; corrections preserve originals.
5. Every mutating entry is auditable (actor + timestamp).
6. After month lock, changes require owner-authorized unlock/reopen (audited).

### Money & posting

7. Amounts use decimal-safe storage and string JSON serialization.
8. Revenue (freight billed) ≠ cash receipt; fuel purchase ≠ pump payment; driver advance ≠ salary; EMI principal ≠ interest; distributable cash ≠ accounting profit.
9. Posted records are immutable; use reversal/adjustment.
10. Partner **ownership** percentages for a vehicle on an effective date must total **100%** (validated independently of profit-sharing).
10a. Partner **profit-sharing** percentages for a direct distribution configuration must total **100%** independently of ownership and capital.
10b. Ownership %, capital investment, profit-sharing %, and remuneration % are **separate** configurations — never auto-derived from each other (ADR-032 / DR-A03).
11. Opening balances are authorized ledger entries.
11a. Each payment-account transfer is its own business event with its own balanced journal, identified by `client_uuid`. Matching accounts, date and amount do not make two transfers the same one. A repeated `client_uuid` posts nothing further (ADR-055).
11b. An unconfirmed mobile transfer is resolved by its owner before another is entered: resend, status check, or discard (ADR-056).
11c. A discarded transfer is cancelled on the server and can never post. A transfer that has already posted cannot be cancelled; correcting it needs a reversal (ADR-057).

### Fuel & odometer

12. Reject new odometer readings that are chronologically less than the previous accepted reading (unless authorized correction workflow).
13. Diesel amount = litres × rate (rate from pump snapshot at entry time). Exception: a bill entered by its amount keeps that amount exactly, and the litres are worked out from it.
14. Full-tank mileage method (prompt): distance between full-tank readings / fuel added after first through second full tank, including partial fills. Exact edge cases remain partly open (see below).
14a. **Phase 6.3 parent-trip mileage:** calculate once for the entire parent round trip (all loads + empty travel), never per freight load. Odometer distance is authoritative; GPS distance is observational and separate. Methods: `tank_balance`, `full_tank_to_full_tank`, `purchased_fuel_estimate` — **no unapproved company-wide default**. Missing tank evidence → incomplete/unavailable, never fabricate actual KM/L or substitute zero for unknown litres. Transfers/drains are non-driving movements and excluded from consumption. Consumed litres never create expense journals. Weighted reports use Σdistance / Σeligible fuel — not arithmetic mean of trip KM/L; actual vs estimated never silently combined. Client preferred method = **B-MILE-01**; cross-month calendar allocation = **B-MILE-02**.

### Trips

15. Trip lifecycle uses authorized transitions only (see matrix below).
16. Offline/mobile retries use idempotency keys; financial conflicts are not last-write-wins.

#### Trip status transition matrix (Phase 3)

| From | Allowed to |
|------|------------|
| `draft` | `assigned`, `cancelled` |
| `assigned` | `in_progress`, `cancelled` |
| `in_progress` | `completed`, `cancelled` |
| `completed` | `verified`, `cancelled` |
| `verified` | _(terminal)_ |
| `cancelled` | _(terminal)_ |

- Assign requires active vehicle + active driver + open `driver_vehicle_assignments` row.
- **Active operational trip** = status `in_progress` only. A vehicle may have only one `in_progress` trip (ADR-029). Multiple `draft`/`assigned` trips are allowed. `completed`/`verified`/`cancelled` do not block a new start. No owner override unless separately approved. Concurrent starts use transactional locking; conflict code `trip_overlap_conflict`.
- Multi-load child rows and multiple stops belong to one parent trip and are **not** overlapping parent trips (ADR-028).
- **Confirmed client round trip (ADR-034):** e.g. Amreli→Ankleshwar→Ahmedabad→Deesa→Amreli = **one** parent trip with **four** freight entries (loads). Do not create a parent trip per freight movement. Completing one load does not complete the parent. Return-to-exact-origin is **not** required unless separately confirmed.
- Each load may carry origin, destination, party, material, optional weight, freight basis/rate/amount, payment reference, loading/unloading dates, notes. Empty travel (`is_empty_travel`) earns **no** freight.
- Shared diesel, driver expenses, advances, and compensation are **trip-scoped once**. Optional expense→load reference is for traceability only — never divide shared costs equally across loads; never duplicate diesel/compensation per load.
- Driver compensation (ADR-037): `eligible days × applicable daily rate` with seed defaults ₹900 (salaried allowance) / ₹1400 (daily-rate wages). No seven-day cap. Day-counting inclusivity still open — do not invent. Keep monthly salary, allowance, wages, expenses, advances, settlements, reimbursements separate.
- `ticket_fare` = driver home-to-truck travel fare (GU ટિકિટ ભાડું); not toll; not freight. Greasing GU label **ગ્રીસ ફોડાય**; actual amount; repeats OK; once on parent trip.
- Cancel requires reason; diesel/expenses are retained.
- Corrections after start/complete require `correction_reason`.
- Trip profit / contribution preview = `Σ applicable load freight − trip diesel − actual trip expenses` (owner `reports.profit.read` only). If any non-empty load freight is missing, expose `known_freight_subtotal` and `profitability_complete=false`. **Driver advances (સિલક) are not expenses** and must not reduce profit (ADR-031). No partner distribution until Phase 4D.
- **સિલક / driver advance:** track issued advance, additional advance, actual expenses, utilization, unused return, reimbursement payable, outstanding unsettled, and settlement history separately. Journal posting is Phase 4 only.
- **Vehicle identity:** `GJ-14-Z-4680` and `GJ-14-AT-4680` are different vehicles (ADR-030); never merge by suffix.
- **Phase 3.1A confirmed (workbook):** a round trip may contain multiple load freights; shared diesel/cash/other costs apply once to the round; trip contribution is a distinct monthly measure; distribution schemes may be direct % or staged (remuneration then residual); negative allocations are preserved mathematically.

### SaaS

17. Plan limits enforced server-side.
18. Platform billing is separate from tenant operational invoices.
19. GPS is optional, consent-based; never fabricate location/ETA.
20. Platform contracted MRR (ADR-052) uses the newest subscription's price snapshot. Only status `active` with a known interval counts. Yearly snapshots divide by 12 in decimal arithmetic. Currencies are not converted. Provider `test` is not collected revenue. A missing subscription is not an active or zero-price subscription.

21. Complimentary access (ADR-074) is per company, granted only by a platform super admin with a reason. It has no price, billing cycle, invoice or renewal and is excluded from MRR. Lifetime access never expires; temporary access ends at the end of its last day in the company timezone. Planned features are never granted. Replacing, revoking or converting it deletes no subscription, invoice, payment or business record.

- Payment accounts (ADR-068): cash type uses a Cash or Petty Cash ledger, bank type uses a Bank ledger. Existing mappings are left as they are.

### Client-confirmed 5 December 2026 (ADR-070; not yet implemented)

- Freight is recognised after goods delivery. Posting stays blocked until approved for implementation.
- Party credit days are calculated from the trip start date.
- A cross-month trip belongs to the trip-start month for business reporting.
- Excess salary advances remain recoverable; the office controls recovery manually.

## Documented discrepancy (not a rule)

September-2025 sheet:

- Freight 101500 − diesel 38700 − other 42091 = **20709**
- Stated profit **9959**
- Unexplained difference **10750**

**Do not hardcode an adjustment.** Confirm with accountant before final acceptance (`docs/BLOCKERS.md` B-01).

## Open — needs business decision

| ID | Topic | Question |
|----|-------|----------|
| BR-01 | Profit formula | What exactly explains ₹10,750? Missing expense category? Prior balance? Manual override? |
| BR-02 | Expense classification | Exact split of EMI, salary, insurance between trip cost vs monthly P&amp;L |
| BR-03 | Fuel allocation | How to allocate diesel across trips / cross-month trips / losses |
| BR-04 | Taxes | GST/other tax treatment on freight and expenses |
| BR-05 | Salary rules | Monthly vs trip-based; deductions (advance recovery is manual, ADR-070) |
| BR-06 | Rental vehicles | Payment rules to vehicle owners vs partners |
| BR-07 | Rounding | Partner distribution rounding (who gets remainder paisa) |
| BR-08 | Negative profit | Distribution / carry-forward behavior |
| BR-09 | Share changes mid-month | Pro-rata vs month-end snapshot only |
| BR-10 | Invoice vs trip | When party invoice is used without double-counting freight |
| BR-11 | ~~Resolved~~ Driver “earnings” UI | ADR-071: current driver visibility unchanged; no earnings calculation or wider financial visibility |
| BR-12 | Login identifiers | Mobile-only vs email+mobile for tenants |
| BR-13 | Excel/PDF template | Supply original monthly sheet for pixel/format parity |
| BR-14 | ~~Resolved~~ Ownership vs profit % | ADR-032 — separate configs; both ownership and direct profit validate to 100% independently |
| BR-15 | Partner losses | How are losses distributed / settled vs profits? (Amounts stay signed; settlement open) |
| BR-16 | Rented vehicles + partners | Can rented vehicles have partner profit shares? Interaction with rental owner? |
| BR-17 | ~~Classification resolved~~ સિલક | Advance (ADR-031); historical settlement evidence + journals still open |
| BR-18 | Revenue / cross-month | Recognition date; which month gets contribution |
| BR-19 | Remuneration statutory | Expense vs appropriation vs drawing |
| BR-20 | ~~Resolved~~ Identity 4680 | ADR-030 — different vehicles |
| BR-21 | Capitalization | Workbook investment basis vs asset cost |
| BR-22 | Group vs vehicle distribute | Exclusivity rules |
| BR-23 | Incomplete months | Finalization criteria |
| BR-24 | Automatic payment allocation | FIFO / explicit / proportional? |
| BR-25 | Shared group expense allocation | How fleet sheet costs map to vehicles? |
| BR-26 | Loan P/I when schedule missing | Unclassified EMI vs require schedules |

## Implementation stance until resolved

- Model data capture richly (categories, links, snapshots).
- Keep report formulas in dedicated domain services with feature flags / configurable definitions.
- Block final acceptance of Phase 4F/4G until BR-01 and material DR-A items are confirmed.
- Full decision register: `docs/ACCOUNTING_DECISION_REGISTER.md`.

### Subscription features (ADR-075)

A feature that is not in the company's plan blocks new records and restricted operations at the API. Nothing is deleted. Existing records stay readable and can be finished and settled. Reports need `reports`; export files need `exports`. Planned features are never opened by a switch. Offline entries refused for this reason stay on the device and can be sent again once the feature is back.

### Driver operational record access

Driver operational records require an active profile linked to the authenticated user in the active company. An expense is visible to a driver when that driver created it and remains assigned to its parent trip. Diesel reads require attribution to the driver and a vehicle assignment covering the fill timestamp. A trip-linked fill also requires a matching trip driver and vehicle. Historical diesel is read-only. Driver expense writes require a current trip and vehicle assignment. Driver diesel writes require an open assignment covering the fill and the time of the write. Edits also require that assignment to cover the original fill. A later assignment cannot reopen access to edit a fill from a prior assignment.


### Business date

"Today", month start/end and default as-of dates are read in the active company's timezone (`companies.timezone`, default `Asia/Kolkata`) through `App\Support\BusinessDate`. Timestamps are stored in UTC. A date the user supplies is never shifted. Approved accounting-period rules and posted records are unchanged. Trip numbers keep their UTC month prefix.

## Diesel and completed-trip corrections (8 December 2026)

- Diesel takes the pump rate of the entry date. Editing keeps the stored rate unless the pump or rate changes.
- Each diesel entry stores the rate on its bill. A rate different from the pump rate needs no reason (final UAT round, ADR-079); the entry is marked `rate_overridden`. Reasons are still required to correct a verified or posted entry. The mobile app no longer offers to save a bill rate to the pump; the pump rate history is changed only from the pump's rate panel.
- Posted diesel is corrected by reversal and a new posting, by owner-level users with a reason; the pump payable follows. Verified records are not rewritten. See ADR-077 and BLOCKERS.
- A fuel pump needs no diesel rate. Each diesel bill keeps its own rate and amount. With no pump rate for the date, the last rate paid at that pump on or before that date is suggested; it never becomes pump rate history and never changes earlier entries. Only `masters.manage` may save a bill rate to the pump; an unverified driver bill is not suggested (UAT-013).
- Diesel can be entered by litres or by bill amount. By litres, the amount is litres × rate. By bill amount, the typed rupees are stored exactly (₹5,001 stays ₹5,001.00) and litres are worked out to 3 decimals (54.065 L at ₹92.50); editing a note, or sending the same litres and rate back, keeps the amount. Changing litres or rate returns to litres × rate. Owner instruction, 8 December 2026 (UAT-018 brief), replacing the earlier same-day decision to keep litres × rate. Entries already saved are not changed.
- One person, one login: a driver's app login uses the driver's mobile number and a 4-digit PIN, set on the driver form or the details card (ADR-080). Changing the number moves the login and ends its sessions; a number used in another company or by another user is refused.

## Trip vehicle and driver (recorded 8 December 2026, behaviour unchanged)

A trip takes a vehicle and driver only when that driver is currently linked to that vehicle. The app may create the link from the trip form only when the user confirms it; the server never links them by itself.
