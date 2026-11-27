# TransportPro — Requirements

Source documents:

1. `Transport_software_requirement.pdf` — Gujarati transport proposal (v1.0), based on vehicle **GJ-14-AT-9510** September-2025 Excel sheet.
2. `01_Laravel_API_Super_Admin_Cursor_Prompt.md` — commercial SaaS architecture & phases.
3. `02_React_Native_Mobile_Cursor_Prompt.md` — mobile consumer of the same API.
4. Design kits: `TransportPro_UI_Kit`, `TransportPro_Super_Admin_UI_Kit` (approved screenshots).

## Current manual process (from PDF)

Each vehicle-month is tracked in a separate Excel sheet containing:

| Area | Content |
|------|---------|
| Trip accounting | Dates, origin/destination, freight, advance (salak), trip expenses, diesel, other expenses, party to collect from, cash/online/pending, trip P&amp;L |
| Diesel purchases | Pump credit fills: date, litres, rate, amount, balance &amp; deposits |
| Receivables | Running party balances, manually totaled after each trip |
| Partner distribution | Net monthly profit split by ownership percentages |

### September-2025 sample figures (GJ-14-AT-9510)

| Item | Amount (₹) |
|------|------------|
| Total freight (ભાડું) | 1,01,500 |
| Diesel expense | 38,700 |
| Other expenses (loan EMI, salary, etc.) | 42,091 |
| Stated net profit (ચોખ્ખો નફો) | 9,959 |

Partner split on stated profit: **50% / 15% / 15% / 20%**. Diesel at ₹82/litre on pump credit.

**Arithmetic discrepancy (do not invent a fix):**

`101500 - 38700 - 42091 = 20709`, but stated profit is `9959` → unexplained difference **`10750`**. Recorded for accountant confirmation; software must not hardcode an adjustment.

## Pain points to solve

1. No odometer → cannot compute diesel average (km/L).
2. Per vehicle-month files → hard multi-month / fleet comparisons.
3. Manual party balances → error-prone, slow answers.
4. Mixed “other expenses” → trip cost vs monthly net profit blurred.
5. Single-PC Excel risk; no concurrent/offline driver entry.

## Product scope (target system)

### Roles (tenant)

| Role | Capabilities (high level) |
|------|---------------------------|
| Owner (માલિક) | Full masters, all reports, partner distribution, month lock |
| Office staff | Trip/diesel entry, collections, bills — **no profit distribution** |
| Driver | Own vehicle trip/diesel/expense/compensation entry; optional own-load freight input (ADR-033); **no** profit, party/pump balances, other vehicles, or freight aggregates |

Driver handwritten “Driver Login Details” requirements: see `docs/DRIVER_APPLICATION_REQUIREMENTS.md` (compensation types; defaults ₹900 / ₹1400; no 7-day max — ADR-037; repeated expenses; home-to-truck travel fare; greasing ગ્રીસ ફોડાય).

### Platform roles

Super Admin / platform operators manage SaaS companies, plans, billing, support — not unrestricted tenant books by default.

### Core modules

Vehicles, drivers, parties, pumps (multi-pump credit accounts + rate history), partners (per-vehicle ownership %), trips, diesel (odometer, full-tank, receipt photo), trip expenses, office/fixed expenses, party ledger, pump ledger, salary/advances, maintenance/tyres, month close, PDF/Excel monthly sheet matching current format, offline sync, document expiry alerts (30 days), optional GPS (consent-based, later).

### Daily workflow (PDF §4)

1. Office creates trip → appears on driver app.
2. Driver logs diesel (pump, litres, odometer, bill photo); rate from pump; amount calculated; reject decreasing odometer.
3. Driver logs route expenses (toll, parking, hamali).
4. On complete: trip P&amp;L auto; party receivable auto; payments reduce balance.
5. Month end: aggregate freight − diesel − trip expenses − salary − EMI → profit → partner split → lock month.

### Reports

Diesel average, cost/km, trip profit, party aging, pump payables, partner statements, document alerts, vehicle comparison.

### Non-functional

- Cloud data + daily backup intent.
- Offline entry with later sync.
- Soft-delete / immutable history with audit who/when.
- Month lock without owner approval for changes.
- Multi-vehicle from day one; multilingual (proposal: Gujarati + English; SaaS adds Hindi).
- Login: mobile + password (proposal); SaaS adds email/MFA for platform.

## SaaS expansions (beyond original single-fleet PDF)

- Multi-company tenancy, subscriptions/plans/limits.
- Super Admin portal (aggregated KPIs, onboarding, billing, tickets).
- Native mobile (not only PWA) per prompt 02.
- Versioned REST API `/api/v1` as contract for web + mobile.

## Workbook-expanded requirements (Phase 3.1A)

Sources: five customer Excel workbooks under `references/accounting/` (confidential, gitignored). Evidence: `EXCEL_FORMULA_MAPPING.md`, `EXCEL_REQUIREMENTS_ANALYSIS.md`.

Confirmed needs beyond original single-load / single-scheme PDF summary:

1. Multi-load round trips with multiple freights/parties/materials and shared costs (confirmed: one parent round trip for chained movements such as Amreli→Ankleshwar→Ahmedabad→Deesa→Amreli; Excel shows each freight row separately; shared expenses once — ADR-034).
2. Configurable freight bases (fixed / per-ton / per-bag) with server-side calculation.
3. Trip contribution measure distinct from accounting profit and cash flow.
4. FASTag as distinct cost on some vehicles; separate from wallet recharge conceptually.
5. Vehicle groups with combined monthly distribution.
6. Staged partner distribution (remuneration then residual) and historical direct % schemes.
7. Signed negative distributions preserved.
8. Separate capital / investment records (e.g. 4680 basis 1,547,000 with 50/50 capital accounts).
9. Loan EMI logs without assuming principal/interest splits.
10. Auditable Excel import with explicit approval (no silent production import).
11. Identity reconciliation (master `GJ 14 Z 4680` vs `GJ-14-AT-4680` workbook).

Open decisions: `ACCOUNTING_DECISION_REGISTER.md`. Architecture: `ACCOUNTING_ARCHITECTURE.md`.

## Explicit out of scope for Phase 0 / 3.1A coding

- Implementing auth/business endpoints beyond approved phases.
- Super Admin or mobile business UI screens before API gates.
- Payment gateway production integration.
- Inventing resolution of the ₹10,750 profit discrepancy.
- Phase 3.1A does **not** ship migrations, journals, or Excel production imports.

## Design-kit caveats

- Screenshots are concept references; some Gujarati labels/figures are wrong.
- Driver earnings/profit UI in mockups is **not** authorized for production without role-matrix approval.
- Dark mode coverage is partial; implement full theme system later.
- Super Admin mock “cross-company operational editing” is **not** default product behavior — aggregates + audited support only.
