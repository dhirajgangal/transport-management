# UI component inventory — V2.2

Reusable components required by the V2.2 screens. Mobile = React Native (prompt 02); Web = React Super Admin (Phase 7–8). Components already implied by V2.1 are listed under "Existing" and must be reused, not duplicated.

## Existing V2.1 components (reuse)

App shell / bottom navigation (mobile), sidebar + topbar (web), card, list row, data table (web), form field set (text, number, date, select, switch), primary/secondary/destructive buttons, bottom sheet, dialog/confirm, toast, chips, segmented control, tabs, skeleton loaders, Lottie page loader, empty/error/success/access-denied/period-locked/offline states, photo capture + preview, file picker, charts (line/bar), theme switcher, language switcher.

## New shared components

| Component | Platforms | Used by | Behaviour |
|-----------|-----------|---------|-----------|
| `MoneyValue` | M, W | all financial screens | Accepts API string or `null`; INR locale formatting; `null` → "—" + "Unknown" label; never parses to float for arithmetic |
| `QuantityValue` | M, W | mileage, diesel | Litres (3 dp), KM (1 dp), KM/L (2–3 dp as returned); `null` → Unknown |
| `UnknownValue` | M, W | all | Standard placeholder with accessible label "Unknown" |
| `MeasurementKindChip` | M, W | FM-05/06/07/08 | Variants **Actual** (solid, success-tinted) / **Estimated** (outlined, dashed border, info icon) |
| `CalculationStatusChip` | M, W | FM-01/02/05 | complete / incomplete / unavailable / estimated / invalid — text + icon |
| `MileageMethodPicker` | M | FM-01, FM-03, FM-05 | Three options; **no preselected value**; helper text per method; "Not sure" leaves `null` |
| `TankReadingInput` | M | FM-01, FM-03 | Optional litres field; empty sends `null`; optional meter photo; tank capacity hint from settings |
| `FullTankBoundaryPicker` | M | FM-03 | Lists vehicle diesel entries with full-tank flag; explains opening refill exclusion |
| `DistanceComparison` | M, W | FM-05, FM-06 | Two labelled rows: Odometer (authoritative) / GPS (observational); GPS hidden without `gps.tracking` |
| `BalancePair` | M, W | FT-01, FT-15 | Calculated vs Provider-verified, each with source label; difference only if both known |
| `WalletScopeChip` | M | FT-01/02 | Individual / Shared |
| `ProviderAvailabilityBadge` | M, W | FT-07, SA22-01/04 | Planned / Synthetic test / Live / Manual — synthetic never styled like live |
| `FeatureAvailabilityBadge` | M, W | SH-02, SA22-03/04 | available / implemented / planned + derived Synthetic |
| `ModeSelector` | M | CC-04, FT-05 | Segmented control that swaps field groups and endpoint |
| `WorkflowStepper` | M | DC-03, DA-01/02, VE-01/02, FT-09→11, FT-14 | Shows Entered → Approved/Accrued → Posted → Paid; each step a separate action |
| `PermissionGatedAction` | M, W | all | Hides or disables action by server permission; never relies on client role names alone |
| `EntitlementGate` | M, W | all gated entries | Reads `/subscription/entitlements`; routes to `feature-locked` variant (not-in-plan vs planned) |
| `OfflineQueueBadge` | M | allowlisted forms, SH-01 | "Saved on device — pending sync" with op UUID; tap to open queue |
| `OnlineOnlyNotice` | M | non-allowlisted forms | Disables submit offline with explanation |
| `IdempotentSubmit` | M, W | all writes | Generates `client_uuid` / `idempotency_key` once per form open; double-tap guard |
| `StatementColumnMapper` | M (web later) | FT-10 | Source column ↔ target field mapping table with profile selector |
| `ImportIssueList` | M, W | FT-10/11 | Row-level issues grouped by severity |
| `ReconciliationMatchRow` | M | FT-12/13/14 | Manual vs staged amounts, difference, `expense_already_recognized` flag |
| `JournalToggleGuard` | M | FT-14 | `create_journal` default off; disabled when expense already recognised |
| `InclusiveDaysExplainer` | M | DC-03/05 | "Departure → Return (inclusive) = N days" from quote response |
| `PeriodBasisBanner` | M, W | FM-07 | "Completed-trip period summary — not calendar consumption" |
| `TrendChart` (extension) | M, W | FM-07 | Actual solid / estimated dashed; never combined series |
| `PlatformBlockedPanel` | W | SA22-01/02/06/07/09/10 | Explains missing API / pending decision; no mock data in production |
| `RedactedAuditRow` | W | SA22-08 | Audit metadata only; no financial payloads |

## Rules

- One implementation per component per platform; feature screens compose them.
- Every component supports light/dark tokens, RTL-safe spacing (future-proof), text scaling, screen readers, and `en/hi/gu` labels via i18n keys.
- No component computes financial totals; display server values only.
