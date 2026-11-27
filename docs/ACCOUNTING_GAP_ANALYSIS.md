# Accounting & operations gap analysis (Phase 3.1A)

Classification key:

| Code | Meaning |
|------|---------|
| IV | Implemented and verified (Phases 0–3 + tests) |
| PI | Partially implemented |
| M | Missing |
| AE | Requires architecture extension |
| CA | Requires client / accountant approval |
| FE | Future enhancement |

**Phase 4 code status:** **Not started.** No `Domain/Accounting`, no ledger/journal migrations, no payment APIs.

## Module-wise gaps

### 1. Trip / load operations

| Requirement | Class | Affected existing | Proposed | API impact | Auth | Compat risk | Tests | Offline | UI |
|-------------|-------|-------------------|----------|------------|------|-------------|-------|---------|-----|
| Multi-load round trip | AE | `trips` | `trip_loads`, `trip_stops` | Extend trip show/create; load CRUD | Owner/staff write; driver no freight | Medium — backfill | Lifecycle + freight sum | Sync loads + parent | Trip detail multi-load |
| Multi-party freight | AE | `trips.party_id` | load.party_id | Nested loads | Same + FieldVisibility | Medium | Cross-party | Yes | Load form |
| Freight modes (fixed/ton/bag) | M | `material_quantity/unit` | `freight_basis`, rate, server amount | Calc endpoint | Server authority | Low if additive | Calc matrix | Cache rates | Freight UI |
| Shared diesel/expenses | AE | `diesel_entries`, `trip_expenses` | `allocation_scope=trip\|load` | Link rules | Same | High if duplicated | No double expense | Yes | Expense attach |
| Trip contribution | PI | `TripProfitService` | Contribution service + FASTag/cash-exp rules | Replace/extend profit-preview | `reports.profit.read` | Low | Formula parity | N/A | Reports |
| Overlap vs multi-load (B-09) | CA | Lifecycle allows overlaps | Product policy | Warnings optional | — | Policy | Overlap tests | — | Warn UI |

**Reuse:** `TripLifecycleService`, `TripNumberGenerator`, `IdempotencyService`, snapshots, driver scopes.

### 2. Partners / groups / capital

| Requirement | Class | Existing | Proposed |
|-------------|-------|----------|----------|
| Partner master | IV | `partners` | Extend `partner_type` individual/org/joint |
| Profit shares | PI | `vehicle_partners` | Keep; separate from distribution schemes |
| Ownership shares | PI | `share_type=ownership` | Enforce rules after CA (B-08/BR-14) |
| Vehicle groups | M | — | `vehicle_groups`, `vehicle_group_members` (effective-dated) |
| Capital accounts | M | — | `partner_capital_accounts`, `capital_transactions` |
| Identity Z≠AT 4680 | CA | Normalizer | Explicit reconciliation table / import mapping |

**Reuse:** `VehiclePartnershipService` (effective dating pattern).

### 3. Distribution engine

| Requirement | Class | Existing | Proposed |
|-------------|-------|----------|----------|
| Staged schemes | M | — | `distribution_schemes`, `scheme_stages`, `stage_beneficiaries` |
| Snapshot + finalize | M | — | `distribution_runs`, `distribution_lines` immutable |
| Negatives | M | — | Signed DECIMAL; settlement policy CA |
| Group vs vehicle | M | — | `subject_type` vehicle\|group; exclusivity constraint |

Hardcoding vehicle numbers / partner names / % is **forbidden**.

### 4. Ledgers & payments (Phase 4A–B)

| Requirement | Class | Existing | Proposed |
|-------------|-------|----------|----------|
| Double-entry journals | AE | — | `accounts`, `journal_entries`, `journal_lines` |
| Party AR | M | opening on `parties` | Ledger + payments + allocations |
| Pump AP | M | diesel ops | Purchase vs payment posts |
| Cash/bank | M | — | Cash accounts + receipts/payments |
| Period lock | M | — | `accounting_periods` |
| Source uniqueness | M | Idempotency for ops | Unique `(company, source_type, source_id, purpose)` |

**Reuse:** `Money` (must upgrade to BCMath/brick), `AuditLogger`, `AttachmentStorageService`, tenant scopes.

### 5. Capital, loans, FASTag, payroll (Phase 4C/E)

| Area | Class | Notes |
|------|-------|-------|
| Capital | M | 4680 basis 1,547,000 verified; capitalization CA |
| Loans | M | EMI amounts only; P/I CA — do not invent |
| FASTag | M | Separate wallet vs toll expense |
| Driver salary/advances | PI | Driver salary fields; trip advances ≠ salary |

### 6. Excel import (Phase 4G)

| Area | Class | Notes |
|------|-------|-------|
| Import batches | M | Preview + approve; never silent post |
| Formula vs cached | M | Store both; flag mismatches |

## Double-count prevention matrix

| Risk | Guard |
|------|-------|
| Trip freight + load freight | After migration, trip freight = SUM(loads) display-only or null source |
| Diesel purchase + pump payment | Separate journal purposes |
| Salary accrual + salary payment | Separate |
| Driver advance + trip expense | Distinct source types |
| FASTag recharge + toll | Wallet asset vs expense |
| Acquisition cost + opex | Capital vs P&L accounts |
| Loan EMI vs vehicle expense | Liability payment; interest expense only if classified |
| Vehicle P&L + group P&L distribution | Mutual exclusion on distribution subject |

## Backward compatibility

- Keep `/trips` payload fields; add `loads[]` optionally.
- Backfill one `trip_load` per existing trip.
- Do not post accounting for Phase 3 history until import/opening strategy approved.
- OpenAPI bump only when 3.1B ships (proposed 0.5.0).

## Mobile offline implications

- Outbox must support parent trip + child loads with dependency order.
- Idempotency keys per create (already Phase 3).
- Drivers still must not sync/store freight/profit/balances.
- Locked period conflicts remain non–last-write-wins (Phase 5).
