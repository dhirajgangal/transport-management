# Mobile screen inventory — V2.2 (supplement to V2.1)

**Status:** Specification only. No PNG generated. V2.1 kit untouched.
**Machine-readable:** `docs/UI_V2_2_SCREEN_INVENTORY.json` (`app = "mobile"`).
**API detail per screen:** `docs/SCREEN_API_MAPPING_V2_2.md`.

## Verified V2.1 baseline

| Item | Verified count | Path |
|------|---------------:|------|
| Unique screens (`screen-inventory.csv`) | 147 | `TransportPro_Mobile_UI_V2_1/screen-inventory.csv` |
| Screen PNGs (light + dark) | 294 | `TransportPro_Mobile_UI_V2_1/screens/{company,driver,shared}/{light,dark}/` |
| Thumbnails (WebP) | 294 | `TransportPro_Mobile_UI_V2_1/thumbnails/` |
| Module/functional icons (PNG + SVG + WebP) | 204 files (68 × 3) | `TransportPro_Mobile_UI_V2_1/assets/icons/` |
| Design boards | 8 | `TransportPro_Mobile_UI_V2_1/design-boards/` |

## Final count

| | Count |
|---|---:|
| V2.1 screens | 147 |
| V2.2 new screens | 29 |
| V2.2 updated V2.1 screens (same ID, extended spec) | 14 |
| **Final unique mobile screens** | **176** |
| New PNGs generated in this handoff | 0 |

## V2.2 screens

| ID | Kit ID | Change | Roles (O/S/D) | Navigation | V2.1 base / nearest reference |
|----|--------|--------|---------------|-----------|-------------------------------|
| M22-CC-01 | cash-credit-facilities | New | full / read / — | Accounting › Cash Credit | nearest `company/loans` |
| M22-CC-02 | cash-credit-facility-form | New | full / — / — | Cash Credit › Add | nearest `company/loan-form` |
| M22-CC-03 | cash-credit-statement | New | full / read / — | Cash Credit › Account | nearest `company/bank-statement` |
| M22-CC-04 | cash-credit-transaction | New | full / — / — | Statement › Add (Drawdown \| Repayment \| Interest) | nearest `company/emi-payment` |
| M22-DC-01 | compensation-rates | New | full / full / — | Drivers › Compensation rates | nearest `company/masters` |
| M22-DC-02 | driver-compensation-profile | New | full / read / — | Driver detail › Structure | nearest `company/driver-detail` |
| M22-DC-03 | compensation-approval | Updated | full / enter / — | Trip detail › Compensation | `company/compensation-approval` |
| M22-DC-04 | driver-compensation-history | New | full / read / — | Driver detail › History | nearest `company/salary` |
| M22-DC-05 | compensation | Updated | — / — / own | Driver › Active trip › Compensation | `driver/compensation` |
| M22-DC-06 | salary-entry | Updated | full / — / — | Accounting › Driver salary › Entry | `company/salary-entry` |
| M22-DA-01 | advance-settle | Updated | full / preview / — | Trip detail › Advance settlement | `company/advance-settle` |
| M22-DA-02 | advance-reimbursement | New | full / — / — | Settlement › Reimbursement › Pay | nearest `company/pump-payment` |
| M22-DA-03 | advance-summary | Updated | — / — / own | Driver › Active trip › Advance | `driver/advance-summary` |
| M22-VE-01 | expense-entry | Updated | full / enter / — | Expenses › Add › Vehicle daily | `company/expense-entry` |
| M22-VE-02 | vehicle-expense-approval | New | full / — / — | Expenses › Pending approval | nearest `company/expenses` |
| M22-FT-01 | fastag | Updated | full / read / — | Accounting › FASTag | `company/fastag` |
| M22-FT-02 | fastag-account-form | New | full / — / — | FASTag › Add account | nearest `company/fastag` |
| M22-FT-03 | fastag-account-detail | New | full / read / — | FASTag › Account | nearest `company/bank-statement` |
| M22-FT-04 | fastag-vehicle-mapping | New | full / — / — | Account › Vehicles › Add | nearest `company/group-form` |
| M22-FT-05 | fastag-entry | Updated | full / — / — | Account › Add entry (5 modes) | `company/fastag-entry` |
| M22-FT-06 | online-toll-payment | New | full / — / — | FASTag › Online toll payment | nearest `company/pump-payment` |
| M22-FT-07 | fastag-connections | New | full / read / — | FASTag › Bank connections | nearest `company/payment-accounts` |
| M22-FT-08 | fastag-connection-detail | New | full / read / — | Bank connections › Connection | nearest `shared/offline-sync` |
| M22-FT-09 | fastag-statement-upload | New | full / import / — | FASTag › Statements › Upload | nearest `company/excel-import` |
| M22-FT-10 | fastag-statement-mapping | New | full / import / — | Statement › Mapping + preview | nearest `company/import-preview` |
| M22-FT-11 | fastag-statement-validation | New | full / import / — | Statement › Validate | nearest `company/import-preview` |
| M22-FT-12 | fastag-reconciliation | New | full / read / — | FASTag › Reconciliation | nearest `company/unallocated-payments` |
| M22-FT-13 | fastag-aggregate-allocation | New | full / — / — | Reconciliation › Aggregate › Allocate | nearest `company/receipt-allocation` |
| M22-FT-14 | fastag-difference-review | New | full / — / — | Reconciliation › Review | nearest `shared/sync-conflict` |
| M22-FT-15 | fastag-wallet-balance | New | full / read / — | Account › Balance | nearest `company/payment-accounts` |
| M22-FM-01 | trip-completion | Updated | — / — / own | Driver › Active trip › Complete | `driver/trip-completion` |
| M22-FM-02 | trip-verify | Updated | full / full / — | Trip detail › Complete / Verify | `company/trip-verify` |
| M22-FM-03 | trip-fuel-evidence | New | full / full / own | Trip detail › Fuel evidence | nearest `driver/fuel-entry` |
| M22-FM-04 | fuel-tank-movement | New | full / full / — | Vehicle › Fuel movements › Add | nearest `company/fuel-entry` |
| M22-FM-05 | trip-mileage-result | New | full / full / own view | Trip detail › Mileage | nearest `company/round-trip-report` |
| M22-FM-06 | mileage-report | Updated | full / read / — | Reports › Mileage | `company/mileage-report` |
| M22-FM-07 | mileage-period-report | New | full / read / — | Mileage › Monthly \| Yearly | nearest `company/annual-report` |
| M22-FM-08 | driver-mileage-report | New | full / read / — | Driver detail › Mileage | nearest `company/driver-detail` |
| M22-FM-09 | vehicle-mileage-settings | New | full / — / — | Vehicle detail › Mileage settings | nearest `company/vehicle-form` |
| M22-FM-10 | mileage-warnings | New | full / read / — | Vehicle › Warnings | nearest `shared/notifications` |
| M22-FM-11 | fuel-history | Updated | full / full / — | Vehicle › Diesel | `company/fuel-history` |
| M22-SH-01 | offline-sync | Updated | own / own / own | Settings › Sync | `shared/offline-sync` |
| M22-SH-02 | feature-locked | Updated | view | Any gated entry | `company/feature-locked` |

## Deduplication log

Requested items that were **merged** or **reused** instead of becoming separate screens:

| Requested item | Decision | Result |
|----------------|----------|--------|
| Monthly salary + ₹900 daily allowance | Merged | DC-02 structure (type `salaried_driver`) + DC-06 salary entry; allowance line additive (ADR-040) |
| ₹1400 daily-rate wages | Merged | DC-01 rates + DC-02 structure (type `daily_rate_driver`); no separate wage screen |
| Inclusive trip days | Reused | DC-03 / DC-05 (quote `day_count_method = inclusive_calendar_days`) |
| Advance settlement + reimbursement | Split by permission only | DA-01 (preview/post) + DA-02 (pay); V2.1 `advance-issue` reused unchanged |
| Daily vehicle expense entry | Reused | Mode inside V2.1 `expense-entry` (VE-01) |
| Individual and shared wallets | Merged | `wallet_scope` field + chip on FT-01/FT-02 (no separate wallet screens) |
| Manual individual / trip-wise / daily toll + recharge + refund + reversal (6) | Merged | One updated `fastag-entry` with mode selector (FT-05); reversal blocked |
| Statement preview | Merged | Preview is part of FT-10 mapping (`/preview` endpoint) |
| Individual and aggregate reconciliation | Merged | Tabs in FT-12; aggregate allocation action FT-13 |
| Difference review and approval | Merged | One screen FT-14 with separate Review and Approve actions |
| Trip completion with odometer + fuel evidence | Reused | V2.1 `driver/trip-completion` and `company/trip-verify` updated |
| Tank / full-tank / estimate methods | Merged | Method picker component used in FM-01, FM-03, FM-05 (no per-method screens) |
| Trip-wise mileage report | Merged | Trip list inside FM-06 + per-trip FM-05 |
| Monthly and yearly reports + trend | Merged | One FM-07 with Monthly/Yearly tabs and trend chart |
| Driver own mileage view | Reused | FM-05 driver variant (no separate driver screen) |
| Expected mileage + settings | Merged | FM-09 |

**16** merge/reuse decisions above; no requested concept received more than one screen.

## Unchanged V2.1 screens verified as sufficient

`company/advance-issue` (POST `/trips/{trip}/advances`, offline `trip_advance.create`), `company/fuel-entry`, `driver/fuel-entry` (diesel, offline `diesel.create`), `company/loans`, `company/emi-payment`, `company/round-trip-report` (gains `fuel_mileage` block v1.1 — data-only change, no layout change required).

## Missing design assets

No V2.2 kit folder exists. Every **new** screen has no PNG. Expected paths (not present):

`TransportPro_Mobile_UI_V2_2/screens/company/{light,dark}/` — cash-credit-facilities, cash-credit-facility-form, cash-credit-statement, cash-credit-transaction, compensation-rates, driver-compensation-profile, driver-compensation-history, advance-reimbursement, vehicle-expense-approval, fastag-account-form, fastag-account-detail, fastag-vehicle-mapping, online-toll-payment, fastag-connections, fastag-connection-detail, fastag-statement-upload, fastag-statement-mapping, fastag-statement-validation, fastag-reconciliation, fastag-aggregate-allocation, fastag-difference-review, fastag-wallet-balance, fuel-tank-movement, mileage-period-report, driver-mileage-report, vehicle-mileage-settings, mileage-warnings

`TransportPro_Mobile_UI_V2_2/screens/{company,driver}/{light,dark}/` — trip-fuel-evidence, trip-mileage-result

That is 29 screens × 2 themes = **58 PNGs missing**, plus **4** for the driver variants of trip-fuel-evidence and trip-mileage-result = **62**. **Updated** screens keep their V2.1 PNG as the base; the V2.2 deltas are text specifications only.
